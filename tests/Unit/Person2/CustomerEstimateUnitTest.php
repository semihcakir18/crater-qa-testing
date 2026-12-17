<?php

use Crater\Http\Controllers\V1\Admin\Customer\CustomersController;
use Crater\Http\Controllers\V1\Admin\Customer\CustomerStatsController;
use Crater\Http\Requests\CustomerRequest;
use Crater\Http\Requests\EstimatesRequest;
use Crater\Http\Resources\CustomerResource;
use Crater\Models\Address;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\CustomField;
use Crater\Models\Customer;
use Crater\Models\Estimate;
use Crater\Models\Invoice;
use Crater\Models\Payment;
use Crater\Models\TaxType;
use Crater\Models\User;
use Crater\Services\SerialNumberFormatter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->admin = User::find(1);
    $this->company = $this->admin->companies()->first();
    $this->usd = Currency::where('code', 'USD')->first();

    CompanySetting::setSettings([
        'currency' => $this->usd->id,
        'fiscal_year' => '1-12',
    ], $this->company->id);

    Sanctum::actingAs($this->admin, ['*']);
    request()->headers->set('company', (string) $this->company->id);
    BouncerFacade::scope()->to($this->company->id);

    $this->makeFormRequest = function (string $class, string $uri, string $method, array $payload) {
        $req = $class::create($uri, $method, $payload);
        $req->headers->set('company', (string) $this->company->id);
        $req->setUserResolver(fn () => $this->admin);
        $req->setContainer(app());
        $req->setRedirector(app('redirect'));

        return $req;
    };

    $this->estimatePayload = function (array $overrides = []) {
        $customer = Customer::factory()->create([
            'company_id' => $this->company->id,
            'currency_id' => $this->usd->id,
        ]);

        return array_merge([
            'estimate_date' => now()->format('Y-m-d'),
            'expiry_date' => now()->addDays(30)->format('Y-m-d'),
            'customer_id' => $customer->id,
            'currency_id' => $this->usd->id,
            'estimate_number' => 'EST-UNIT-'.uniqid(),
            'exchange_rate' => 1,
            'discount' => 0,
            'discount_type' => 'fixed',
            'discount_val' => 0,
            'sub_total' => 10000,
            'total' => 10000,
            'tax' => 0,
            'template_name' => 'estimate1',
            'items' => [
                ['name' => 'Danismanlik', 'quantity' => 1, 'price' => 10000, 'discount_val' => 0, 'discount' => 0, 'discount_type' => 'fixed', 'tax' => 0, 'total' => 10000],
            ],
        ], $overrides);
    };
});

/**
 * TC-CUS-001: Musteri tam adi / ticari unvan formatlama
 * On Kosul: Musteri modeli
 * Girdi: name: "Ahmet Yılmaz" (Turkce cok baytli karakter icerir)
 * Beklenen: Goruntulenen isim (API kaynagi, PDF/e-posta {CONTACT_DISPLAY_NAME} yer tutucusu) bozulmadan dogru parse edilmelidir.
 */
test('TC-CUS-001: musteri adi "Ahmet Yılmaz" API kaynaginda ve PDF yer tutucusunda bozulmadan goruntulenmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'name' => 'Ahmet Yılmaz',
        'company_name' => 'Yılmaz Yazılım A.Ş.',
        'contact_name' => 'Ahmet Yılmaz',
    ]);

    $resource = (new CustomerResource($customer->fresh()))->toArray(request());
    expect($resource['name'])->toBe('Ahmet Yılmaz');
    expect($resource['company_name'])->toBe('Yılmaz Yazılım A.Ş.');
    expect(mb_strlen($resource['name']))->toBe(12);

    $estimate = Estimate::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
    ]);
    $fields = $estimate->getFieldsArray();

    expect(html_entity_decode($fields['{CONTACT_DISPLAY_NAME}']))->toBe('Ahmet Yılmaz');
    expect(html_entity_decode($fields['{PRIMARY_CONTACT_NAME}']))->toBe('Ahmet Yılmaz');

    $found = Customer::whereCompany()->whereDisplayName('Yılmaz')->pluck('id')->all();
    expect($found)->toContain($customer->id);
});

/**
 * TC-CUS-002: Musteri kumulatif acik hesap bakiye hesabi
 * On Kosul: Musterinin 3 faturasi var
 * Girdi: 500 TL (Odenmis), 300 TL (Acik), 200 TL (Acik)
 * Beklenen: Musteri toplam acik bakiyesi 500 TL (50000 cents) hesaplanmalidir.
 */
test('TC-CUS-002: musterinin kumulatif acik bakiyesi (0 + 300 + 200) 50000 cents hesaplanmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
        'name' => 'Bakiye Test Musterisi',
    ]);

    $invoices = [
        ['total' => 50000, 'due' => 0, 'paid' => Invoice::STATUS_PAID],
        ['total' => 30000, 'due' => 30000, 'paid' => Invoice::STATUS_UNPAID],
        ['total' => 20000, 'due' => 20000, 'paid' => Invoice::STATUS_UNPAID],
    ];

    foreach ($invoices as $row) {
        Invoice::factory()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'currency_id' => $this->usd->id,
            'sub_total' => $row['total'],
            'total' => $row['total'],
            'due_amount' => $row['due'],
            'base_total' => $row['total'],
            'base_due_amount' => $row['due'],
            'exchange_rate' => 1,
            'paid_status' => $row['paid'],
        ]);
    }

    $req = Request::create('/api/v1/customers', 'GET', ['customer_id' => $customer->id, 'display_name' => 'Bakiye Test']);
    $req->headers->set('company', (string) $this->company->id);
    app()->instance('request', $req);

    $response = app(CustomersController::class)->index($req)->toResponse($req);
    $data = collect($response->getData(true)['data']);
    $row = $data->firstWhere('id', $customer->id);

    expect($row)->not->toBeNull();
    expect((int) $row['due_amount'])->toBe(50000);
    expect((int) $row['base_due_amount'])->toBe(50000);
});

/**
 * TC-CUS-003: Fatura adresi ile teslimat adresi klonlama
 * On Kosul: Musteri kayit nesnesi
 * Girdi: Fatura adresi dolu, "Ayni olsun" aktif (Crater: "Copy from Billing" -> customer.js copyAddress() -> {...billing, type:'shipping'})
 * Beklenen: Teslimat adresine fatura adresiyle ayni veriler atanmalidir (ayri SHIPPING kaydi olarak).
 */
test('TC-CUS-003: fatura adresi teslimat adresine klonlandiginda tum adres alanlari birebir ayni ve ayri kayit olmalidir', function () {
    $billing = [
        'name' => 'Ahmet Yılmaz',
        'address_street_1' => 'Bağdat Cad. No:42',
        'address_street_2' => 'Daire 7',
        'city' => 'İstanbul',
        'state' => 'Kadıköy',
        'country_id' => 1,
        'zip' => '34710',
        'phone' => '+902161234567',
    ];

    $payload = [
        'name' => 'Adres Klon Musterisi',
        'email' => 'adres.klon@sirket.com.tr',
        'currency_id' => $this->usd->id,
        'billing' => $billing,
        'shipping' => array_merge($billing, ['type' => 'shipping']),
    ];

    $req = ($this->makeFormRequest)(CustomerRequest::class, '/api/v1/customers', 'POST', $payload);
    $req->validateResolved();
    app()->instance('request', $req);

    $customer = Customer::createCustomer($req);

    $billingAddr = $customer->billingAddress;
    $shippingAddr = $customer->shippingAddress;

    expect($billingAddr)->not->toBeNull();
    expect($shippingAddr)->not->toBeNull();
    expect($shippingAddr->id)->not->toBe($billingAddr->id);
    expect($billingAddr->type)->toBe(Address::BILLING_TYPE);
    expect($shippingAddr->type)->toBe(Address::SHIPPING_TYPE);

    foreach (array_keys($billing) as $field) {
        expect((string) $shippingAddr->$field)->toBe((string) $billingAddr->$field);
    }
});

/**
 * TC-CUS-004: Teklif (Estimate) toplam ve vergi formul testi
 * On Kosul: Teklif kalemi nesneleri
 * Girdi: 2 Kalem (2 x 100.00 + 1 x 300.00 = 500.00), %18 KDV, 50 TL sabit indirim
 * Beklenen: Toplam = (500 - 50) + (450 * %18 = 81) = 531.00 TL (53100 cents) dogru formulle hesaplanmalidir.
 *           Sunucu, istemciden gelen tutarli/tutarsiz toplamdan bagimsiz olarak formulu uygulamali (veya tutarsiz toplami reddetmelidir).
 */
test('TC-CUS-004: teklif toplami (500 - 50 indirim + %18 KDV) = 53100 cents sunucu tarafinda formulle hesaplanmalidir', function () {
    $kdv = TaxType::create([
        'name' => 'KDV',
        'percent' => 18,
        'compound_tax' => 0,
        'company_id' => $this->company->id,
        'type' => 'GENERAL',
    ]);

    $items = [
        ['name' => 'Kalem A', 'quantity' => 2, 'price' => 10000, 'discount_val' => 0, 'discount' => 0, 'discount_type' => 'fixed', 'tax' => 0, 'total' => 20000],
        ['name' => 'Kalem B', 'quantity' => 1, 'price' => 30000, 'discount_val' => 0, 'discount' => 0, 'discount_type' => 'fixed', 'tax' => 0, 'total' => 30000],
    ];
    $taxes = [
        ['tax_type_id' => $kdv->id, 'name' => 'KDV', 'percent' => 18, 'compound_tax' => 0, 'amount' => 8100],
    ];

    // 1) Istemcinin dogru hesapladigi degerler: formul DB'de korunmali
    $correct = ($this->estimatePayload)([
        'estimate_number' => 'EST-FORMULA-OK',
        'discount_type' => 'fixed', 'discount' => 50, 'discount_val' => 5000,
        'sub_total' => 50000, 'tax' => 8100, 'total' => 53100,
        'items' => $items, 'taxes' => $taxes,
    ]);
    $req = ($this->makeFormRequest)(EstimatesRequest::class, '/api/v1/estimates', 'POST', $correct);
    $req->validateResolved();
    app()->instance('request', $req);
    $estimateOk = Estimate::createEstimate($req)->fresh();

    $itemsSum = (int) $estimateOk->items()->sum('total');
    expect($itemsSum)->toBe(50000);
    expect((int) $estimateOk->total)->toBe((int) $estimateOk->sub_total - (int) $estimateOk->discount_val + (int) $estimateOk->tax);
    expect((int) $estimateOk->total)->toBe(53100);

    // 2) Ayni kalem/vergi/indirim ile tutarsiz istemci toplami: sunucu formulu uygulamali veya reddetmeli
    $tampered = array_merge($correct, [
        'estimate_number' => 'EST-FORMULA-TAMPER',
        'sub_total' => 100, 'tax' => 0, 'total' => 100,
    ]);
    $req2 = ($this->makeFormRequest)(EstimatesRequest::class, '/api/v1/estimates', 'POST', $tampered);
    $validator = Validator::make($tampered, $req2->rules());

    if ($validator->fails()) {
        expect($validator->fails())->toBeTrue();
        return;
    }

    $req2->validateResolved();
    app()->instance('request', $req2);
    $estimateTampered = Estimate::createEstimate($req2)->fresh();

    expect((int) $estimateTampered->total)->toBe(
        53100,
        "Crater sunucusu teklif toplamini hesaplamiyor: kalemler 50000 + %18 KDV - 5000 indirim = 53100 olmasi gerekirken istemcinin gonderdigi total={$estimateTampered->total} (sub_total={$estimateTampered->sub_total}, tax={$estimateTampered->tax}) dogrudan DB'ye yazildi (app/Http/Requests/EstimatesRequest.php:53-61, app/Models/Estimate.php:208-216)."
    );
});

/**
 * TC-CUS-005: Teklif gecerlilik tarihi (expiry_date) kontrolu
 * On Kosul: Teklif tarihi: Bugun
 * Girdi: Son gecerlilik: Dun
 * Beklenen: Validasyon reddi vermelidir (Gecmis tarih olamaz).
 */
test('TC-CUS-005: expiry_date teklif tarihinden once (dun) oldugunda EstimatesRequest validasyonu reddetmelidir', function () {
    $payload = ($this->estimatePayload)([
        'estimate_date' => now()->format('Y-m-d'),
        'expiry_date' => now()->subDay()->format('Y-m-d'),
    ]);

    $req = ($this->makeFormRequest)(EstimatesRequest::class, '/api/v1/estimates', 'POST', $payload);
    $validator = Validator::make($payload, $req->rules());

    expect($validator->fails())->toBeTrue(
        'EstimatesRequest::rules() expiry_date icin yalnizca ["nullable"] tanimliyor; after_or_equal:estimate_date kurali olmadigindan dunku son gecerlilik tarihi kabul ediliyor.'
    );
    expect($validator->errors()->has('expiry_date'))->toBeTrue();
});

/**
 * TC-CUS-006: Teklif seri numarasi formatlayici (EST-000001)
 * On Kosul: Seri numarasi motoru, sistemde hic teklif yok
 * Girdi: Prefix: "EST", Sayi: 1
 * Beklenen: Format tam olarak EST-000001 olmalidir.
 */
test('TC-CUS-006: SerialNumberFormatter ilk teklif icin tam olarak EST-000001 uretmelidir', function () {
    CompanySetting::setSettings([
        'estimate_number_format' => '{{SERIES:EST}}{{DELIMITER:-}}{{SEQUENCE:6}}',
    ], $this->company->id);

    expect(Estimate::where('company_id', $this->company->id)->count())->toBe(0);

    $next = (new SerialNumberFormatter())
        ->setModel(new Estimate())
        ->setCompany($this->company->id)
        ->getNextNumber();

    expect($next)->toBe('EST-000001');
});

/**
 * TC-CUS-007: Musteri e-posta RFC 5322 format kontrolu
 * Girdi: ahmet.yilmaz@sirket.com.tr
 * Beklenen: Gecerli e-posta onaylanmalidir.
 */
test('TC-CUS-007: gecerli RFC 5322 e-posta (ahmet.yilmaz@sirket.com.tr) CustomerRequest tarafindan onaylanmalidir', function () {
    $payload = [
        'name' => 'Ahmet Yılmaz',
        'email' => 'ahmet.yilmaz@sirket.com.tr',
    ];

    $req = ($this->makeFormRequest)(CustomerRequest::class, '/api/v1/customers', 'POST', $payload);
    $validator = Validator::make($payload, $req->rules());

    expect($validator->passes())->toBeTrue();
    expect($validator->errors()->has('email'))->toBeFalse();
});

/**
 * TC-CUS-008: Musteri telefon numarasi temizleme fonksiyonu
 * On Kosul: Girdi: +90 (555) 123-4567
 * Girdi: Telefon formatlayici cagrilir (Customer::createCustomer)
 * Beklenen: Temiz veri +905551234567 olarak saklanmalidir.
 */
test('TC-CUS-008: telefon "+90 (555) 123-4567" musteri kaydinda +905551234567 olarak temizlenip saklanmalidir', function () {
    $payload = [
        'name' => 'Telefon Test Musterisi',
        'email' => 'telefon.test@sirket.com.tr',
        'phone' => '+90 (555) 123-4567',
        'currency_id' => $this->usd->id,
    ];

    $req = ($this->makeFormRequest)(CustomerRequest::class, '/api/v1/customers', 'POST', $payload);
    $req->validateResolved();
    app()->instance('request', $req);

    $customer = Customer::createCustomer($req);

    expect($customer->phone)->toBe(
        '+905551234567',
        "Crater telefon numarasini temizlemiyor: CustomerRequest::rules() 'phone' => ['nullable'] ve getCustomerPayload() degeri oldugu gibi kaydediyor (saklanan: '{$customer->phone}')."
    );
});

/**
 * TC-CUS-009: Teklif durumunun ACCEPTED olarak isaretlenmesi
 * On Kosul: Teklif modeli (SENT)
 * Girdi: status = STATUS_ACCEPTED (Crater'in AcceptEstimateController / ChangeEstimateStatusController yolu: update(['status']))
 * Beklenen: Durum ACCEPTED olmali ve accepted_at tarihi dolmalidir.
 */
test('TC-CUS-009: teklif ACCEPTED isaretlendiginde durum ACCEPTED olmali ve accepted_at zaman damgasi dolmalidir', function () {
    $estimate = Estimate::factory()->sent()->create([
        'company_id' => $this->company->id,
    ]);

    $estimate->update(['status' => Estimate::STATUS_ACCEPTED]);
    $estimate->refresh();

    expect($estimate->status)->toBe(Estimate::STATUS_ACCEPTED);

    $hasAcceptedAt = Schema::hasColumn('estimates', 'accepted_at');
    expect($hasAcceptedAt)->toBeTrue(
        "estimates tablosunda accepted_at sutunu yok (database/migrations/2017_05_05_055609_create_estimates_table.php); kabul zamani hicbir yerde saklanmiyor."
    );
    expect($estimate->accepted_at)->not->toBeNull();
});

/**
 * TC-CUS-010: Teklif durumunun REJECTED olarak isaretlenmesi
 * On Kosul: Teklif modeli (SENT)
 * Girdi: status = STATUS_REJECTED
 * Beklenen: Durum REJECTED olarak guncellenmelidir.
 */
test('TC-CUS-010: teklif REJECTED isaretlendiginde durum REJECTED olarak kalici guncellenmelidir', function () {
    $estimate = Estimate::factory()->sent()->create([
        'company_id' => $this->company->id,
    ]);

    $estimate->update(['status' => Estimate::STATUS_REJECTED]);

    expect(Estimate::find($estimate->id)->status)->toBe(Estimate::STATUS_REJECTED);
    expect(Estimate::where('status', Estimate::STATUS_REJECTED)->pluck('id')->all())->toContain($estimate->id);
});

/**
 * TC-CUS-011: Musteri istatistik metrikleri fonksiyonu
 * On Kosul: Musterinin bu mali yilda 3 faturasi (500 + 300 + 200 = 1000 TL) ve 2 odemesi (400 + 100 = 500 TL) var
 * Girdi: CustomerStatsController (fatura ve odeme gecmisi)
 * Beklenen: Toplam faturalanan 100000 cents, toplam odenen 50000 cents donmelidir.
 */
test('TC-CUS-011: musteri istatistik fonksiyonu toplam faturalanan 100000 ve toplam odenen 50000 cents donmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);
    $other = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $today = now()->format('Y-m-d');

    foreach ([50000, 30000, 20000] as $total) {
        Invoice::factory()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'invoice_date' => $today,
            'sub_total' => $total, 'total' => $total, 'due_amount' => $total,
            'base_total' => $total, 'base_due_amount' => $total, 'exchange_rate' => 1,
        ]);
    }
    Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $other->id,
        'invoice_date' => $today,
        'sub_total' => 777700, 'total' => 777700, 'due_amount' => 777700,
        'base_total' => 777700, 'base_due_amount' => 777700, 'exchange_rate' => 1,
    ]);

    foreach ([40000, 10000] as $amount) {
        Payment::factory()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'payment_date' => $today,
            'amount' => $amount, 'base_amount' => $amount, 'exchange_rate' => 1,
            'currency_id' => $this->usd->id,
        ]);
    }

    $req = Request::create("/api/v1/customers/{$customer->id}/stats", 'GET');
    $req->headers->set('company', (string) $this->company->id);
    app()->instance('request', $req);

    $response = app(CustomerStatsController::class)($req, $customer)->toResponse($req);
    $chart = $response->getData(true)['meta']['chartData'];

    expect((int) $chart['salesTotal'])->toBe(100000);
    expect((int) $chart['totalReceipts'])->toBe(50000);
    expect(array_sum(array_map('intval', $chart['invoiceTotals'])))->toBe(100000);
    expect(array_sum(array_map('intval', $chart['receiptTotals'])))->toBe(50000);
});

/**
 * TC-CUS-012: Musteri ozel alan (Custom Fields) key-value eslesmesi
 * On Kosul: Musteri ve "Vergi Dairesi" ozel alani (model_type = Customer)
 * Girdi: Vergi Dairesi: Kadıköy
 * Beklenen: Ozel alan iliskisi hatasiz iliskilendirilmeli ve slug uzerinden deger okunabilmelidir.
 */
test('TC-CUS-012: musteri ozel alani "Vergi Dairesi: Kadıköy" key-value olarak hatasiz iliskilendirilmelidir', function () {
    $field = CustomField::create([
        'name' => 'Vergi Dairesi',
        'label' => 'Vergi Dairesi',
        'model_type' => 'Customer',
        'type' => 'Text',
        'slug' => clean_slug('Customer', 'Vergi Dairesi'),
        'is_required' => false,
        'order' => 1,
        'company_id' => $this->company->id,
    ]);

    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $customer->addCustomFields([['id' => $field->id, 'value' => 'Kadıköy']]);

    $customer->refresh();
    $value = $customer->fields()->with('customField')->first();

    expect($value)->not->toBeNull();
    expect($value->custom_field_id)->toBe($field->id);
    expect($value->customField->label)->toBe('Vergi Dairesi');
    expect($value->defaultAnswer)->toBe('Kadıköy');
    expect($customer->getCustomFieldValueBySlug($field->slug))->toBe('Kadıköy');
});
