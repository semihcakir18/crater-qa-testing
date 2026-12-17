<?php

use Crater\Mail\SendEstimateMail;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\Customer;
use Crater\Models\Estimate;
use Crater\Models\Invoice;
use Crater\Models\Payment;
use Crater\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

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

    $this->withHeaders([
        'company' => (string) $this->company->id,
    ]);

    Sanctum::actingAs($this->admin, ['*']);

    $this->makeCustomer = function (array $attrs = []) {
        return Customer::factory()->create(array_merge([
            'company_id' => $this->company->id,
            'currency_id' => $this->usd->id,
        ], $attrs));
    };

    $this->makeInvoice = function (Customer $customer, int $total, array $attrs = []) {
        return Invoice::factory()->create(array_merge([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'currency_id' => $this->usd->id,
            'invoice_date' => now()->format('Y-m-d'),
            'sub_total' => $total, 'total' => $total, 'due_amount' => $total,
            'base_total' => $total, 'base_due_amount' => $total, 'exchange_rate' => 1,
            'status' => Invoice::STATUS_SENT,
            'paid_status' => Invoice::STATUS_UNPAID,
        ], $attrs));
    };
});

/**
 * TC-CUS-013: POST /api/v1/customers - Musteri olusturma
 * On Kosul: Yetkili kullanici
 * Girdi: Isim, e-posta, adres payload
 * Beklenen: HTTP 200 (veya 201 Created), customers tablosuna basariyla eklenmeli.
 */
test('TC-CUS-013: POST /api/v1/customers gecerli payload ile musteriyi ve adreslerini olusturmalidir', function () {
    $payload = [
        'name' => 'Ahmet Yılmaz',
        'email' => 'ahmet.yilmaz@sirket.com.tr',
        'phone' => '+905551234567',
        'currency_id' => $this->usd->id,
        'billing' => [
            'name' => 'Ahmet Yılmaz',
            'address_street_1' => 'Bağdat Cad. No:42',
            'city' => 'İstanbul',
            'state' => 'Kadıköy',
            'country_id' => 1,
            'zip' => '34710',
        ],
    ];

    $response = postJson('/api/v1/customers', $payload);

    expect($response->status())->toBeIn([200, 201]);
    $id = $response->json('data.id');
    expect($id)->not->toBeNull();

    $this->assertDatabaseHas('customers', [
        'id' => $id,
        'name' => 'Ahmet Yılmaz',
        'email' => 'ahmet.yilmaz@sirket.com.tr',
        'company_id' => $this->company->id,
    ]);
    $this->assertDatabaseHas('addresses', [
        'customer_id' => $id,
        'type' => 'billing',
        'city' => 'İstanbul',
    ]);
});

/**
 * TC-CUS-014: POST /api/v1/customers - Tekrarlanan e-posta engeli
 * On Kosul: Sistemde kayitli e-posta
 * Girdi: Ayni e-posta ile yeni kayit
 * Beklenen: HTTP 422 ("The email has already been taken").
 */
test('TC-CUS-014: ayni sirkette tekrarlanan e-posta ile musteri kaydi HTTP 422 "email has already been taken" donmelidir', function () {
    ($this->makeCustomer)(['email' => 'tekrar@sirket.com.tr']);

    $response = postJson('/api/v1/customers', [
        'name' => 'Ikinci Kayit',
        'email' => 'tekrar@sirket.com.tr',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['email']);
    expect($response->json('errors.email.0'))->toContain('already been taken');
    expect(Customer::where('email', 'tekrar@sirket.com.tr')->count())->toBe(1);
});

/**
 * TC-CUS-015: GET /api/v1/customers - Filtreleme ve arama
 * On Kosul: Coklu musteri kaydi
 * Girdi: ?search=Ahmet
 * Beklenen: Yalnizca eslesen musteriler donmelidir.
 */
test('TC-CUS-015: GET /api/v1/customers?search=Ahmet yalnizca eslesen musterileri donmelidir', function () {
    $ahmet1 = ($this->makeCustomer)(['name' => 'Ahmet Yılmaz', 'email' => 'ahmet1@sirket.com.tr', 'phone' => '111']);
    $ahmet2 = ($this->makeCustomer)(['name' => 'Ahmet Kaya', 'email' => 'akaya@sirket.com.tr', 'phone' => '222']);
    $mehmet = ($this->makeCustomer)(['name' => 'Mehmet Demir', 'email' => 'mdemir@sirket.com.tr', 'phone' => '333']);
    $ayse = ($this->makeCustomer)(['name' => 'Ayşe Çelik', 'email' => 'acelik@sirket.com.tr', 'phone' => '444']);

    $response = getJson('/api/v1/customers?search=Ahmet&limit=all');

    $response->assertOk();
    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toContain($ahmet1->id);
    expect($ids)->toContain($ahmet2->id);
    expect($ids)->not->toContain($mehmet->id);
    expect($ids)->not->toContain($ayse->id);
    expect(count($ids))->toBe(2);
});

/**
 * TC-CUS-016: GET /api/v1/customers/{id}/stats - Ozet metrikler
 * On Kosul: Musteri: 1000 TL faturalanmis, 400 TL odenmis (600 TL bakiye)
 * Girdi: Ilgili ID ile istek
 * Beklenen: HTTP 200, faturalanan, odenen ve bakiye degerlerini iceren JSON donmeli.
 */
test('TC-CUS-016: GET /api/v1/customers/{id}/stats faturalanan, odenen ve bakiye metriklerini donmelidir', function () {
    $customer = ($this->makeCustomer)();
    $invoice = ($this->makeInvoice)($customer, 100000);
    $invoice->subtractInvoicePayment(40000);

    Payment::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'invoice_id' => $invoice->id,
        'payment_date' => now()->format('Y-m-d'),
        'amount' => 40000, 'base_amount' => 40000, 'exchange_rate' => 1,
        'currency_id' => $this->usd->id,
    ]);

    $response = getJson("/api/v1/customers/{$customer->id}/stats");

    $response->assertOk();
    $chart = $response->json('meta.chartData');

    expect((int) $chart['salesTotal'])->toBe(100000);       // faturalanan
    expect((int) $chart['totalReceipts'])->toBe(40000);     // odenen

    $balanceCandidates = [
        $chart['totalDue'] ?? null,
        $chart['dueAmount'] ?? null,
        $chart['balance'] ?? null,
        $response->json('data.due_amount'),
        $response->json('data.base_due_amount'),
    ];
    $balance = collect($balanceCandidates)->first(fn ($v) => $v !== null);

    expect($balance)->not->toBeNull(
        'Stats yaniti bakiye (kalan borc) metrigi icermiyor: chartData yalnizca salesTotal/totalReceipts/totalExpenses/netProfit donuyor ve data.due_amount null (CustomerStatsController.php:123-140 Customer::find() ile toplam borcu yuklemiyor).'
    );
    expect((int) $balance)->toBe(60000);
});

/**
 * TC-CUS-017: PUT /api/v1/customers/{id} - Musteri guncelleme
 * On Kosul: Kayitli musteri ID
 * Girdi: Adres ve telefon guncellemesi
 * Beklenen: HTTP 200, veritabanindaki veriler guncellenmelidir.
 */
test('TC-CUS-017: PUT /api/v1/customers/{id} adres ve telefon guncellemesini DB ye yazmalidir', function () {
    $customer = ($this->makeCustomer)(['name' => 'Guncellenecek Musteri', 'email' => 'guncel@sirket.com.tr', 'phone' => '+900000000000']);
    $customer->addresses()->create(['type' => 'billing', 'city' => 'Ankara', 'address_street_1' => 'Eski Sokak 1']);

    $response = putJson("/api/v1/customers/{$customer->id}", [
        'name' => 'Guncellenecek Musteri',
        'email' => 'guncel@sirket.com.tr',
        'phone' => '+905559876543',
        'currency_id' => $this->usd->id,
        'billing' => [
            'name' => 'Guncel Fatura',
            'address_street_1' => 'Yeni Bulvar 99',
            'city' => 'İzmir',
            'country_id' => 1,
        ],
    ]);

    $response->assertOk();
    expect($response->json('data.phone'))->toBe('+905559876543');

    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'phone' => '+905559876543']);
    $this->assertDatabaseHas('addresses', ['customer_id' => $customer->id, 'type' => 'billing', 'city' => 'İzmir', 'address_street_1' => 'Yeni Bulvar 99']);
    $this->assertDatabaseMissing('addresses', ['customer_id' => $customer->id, 'city' => 'Ankara']);
});

/**
 * TC-CUS-018: DELETE /api/v1/customers/{id} - Iliskili musteri silme
 * On Kosul: Aktif faturasi olan musteri
 * Girdi: Musteri silme istegi (REST rotasi + UI'nin kullandigi POST /api/v1/customers/delete)
 * Beklenen: Kontrollu bir is kurali hatasi (4xx) firlatilmali VEYA silme sonrasi faturalar korunmalidir.
 */
test('TC-CUS-018: aktif faturasi olan musteri silinirken kontrollu hata donmeli veya faturalar korunmalidir', function () {
    $customer = ($this->makeCustomer)(['name' => 'Faturali Musteri']);
    $invoice = ($this->makeInvoice)($customer, 120000);

    // 1) Gereksinimdeki REST rotasi: Route::resource('customers') DELETE /customers/{id} kaydediyor
    $restResponse = deleteJson("/api/v1/customers/{$customer->id}");
    $restStatus = $restResponse->status();

    // 2) Crater arayuzunun gercekte kullandigi toplu silme ucu
    $bulkResponse = postJson('/api/v1/customers/delete', ['ids' => [$customer->id]]);
    $bulkStatus = $bulkResponse->status();

    $invoicePreserved = Invoice::where('id', $invoice->id)->exists();

    $restControlled = $restStatus >= 400 && $restStatus < 500;
    $bulkSafe = ($bulkStatus >= 400 && $bulkStatus < 500) || $invoicePreserved;

    expect($restControlled)->toBeTrue(
        "DELETE /api/v1/customers/{id} kontrollu 4xx yerine HTTP {$restStatus} dondu (CustomersController destroy() metodu yok -> BadMethodCallException)."
    );
    expect($bulkSafe)->toBeTrue(
        "POST /api/v1/customers/delete HTTP {$bulkStatus} ile musteriyi sildi ve aktif fatura #{$invoice->id} kalici olarak silindi (Customer::deleteCustomers() app/Models/Customer.php:141-147, SoftDeletes yok)."
    );
});

/**
 * TC-CUS-019: POST /api/v1/estimates - Yeni teklif olusturma
 * On Kosul: Yetkili kullanici
 * Girdi: Teklif detaylari ve kalemler
 * Beklenen: HTTP 200 (veya 201 Created), estimates ve estimate_items tablolarina kayit.
 */
test('TC-CUS-019: POST /api/v1/estimates teklifi ve kalemlerini DB ye kaydetmelidir', function () {
    $customer = ($this->makeCustomer)();

    $response = postJson('/api/v1/estimates', [
        'estimate_date' => now()->format('Y-m-d'),
        'expiry_date' => now()->addDays(30)->format('Y-m-d'),
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'estimate_number' => 'EST-API-019',
        'exchange_rate' => 1,
        'discount' => 0, 'discount_type' => 'fixed', 'discount_val' => 0,
        'sub_total' => 75000, 'tax' => 0, 'total' => 75000,
        'template_name' => 'estimate1',
        'notes' => 'API ile olusturulan teklif',
        'items' => [
            ['name' => 'Analiz', 'quantity' => 1, 'price' => 25000, 'discount_val' => 0, 'discount' => 0, 'discount_type' => 'fixed', 'tax' => 0, 'total' => 25000],
            ['name' => 'Gelistirme', 'quantity' => 2, 'price' => 25000, 'discount_val' => 0, 'discount' => 0, 'discount_type' => 'fixed', 'tax' => 0, 'total' => 50000],
        ],
    ]);

    expect($response->status())->toBeIn([200, 201]);
    $id = $response->json('data.id');

    $this->assertDatabaseHas('estimates', [
        'id' => $id,
        'estimate_number' => 'EST-API-019',
        'customer_id' => $customer->id,
        'status' => Estimate::STATUS_DRAFT,
        'total' => 75000,
    ]);
    expect(Estimate::find($id)->items()->count())->toBe(2);
});

/**
 * TC-CUS-020: POST /api/v1/estimates/{id}/convert-to-invoice
 * On Kosul: Onaylanmis (ACCEPTED) teklif
 * Girdi: Faturaya donustur istegi
 * Beklenen: HTTP 200, yeni fatura olusmali ve ID'si donmelidir.
 */
test('TC-CUS-020: ACCEPTED teklif convert-to-invoice ile yeni faturaya donusmeli ve fatura ID si donmelidir', function () {
    $customer = ($this->makeCustomer)();
    $estimate = Estimate::factory()->accepted()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'exchange_rate' => 1,
        'sub_total' => 40000, 'total' => 40000, 'tax' => 0,
        'discount_val' => 0, 'discount' => 0,
    ]);
    $estimate->items()->create([
        'name' => 'Donusum Kalemi', 'quantity' => 2, 'price' => 20000, 'total' => 40000,
        'discount_type' => 'fixed', 'discount_val' => 0, 'discount' => 0, 'tax' => 0,
        'company_id' => $this->company->id,
    ]);

    $invoiceCountBefore = Invoice::count();

    $response = postJson("/api/v1/estimates/{$estimate->id}/convert-to-invoice");

    $response->assertStatus(200);
    $invoiceId = $response->json('data.id');
    expect($invoiceId)->not->toBeNull();
    expect(Invoice::count())->toBe($invoiceCountBefore + 1);

    $invoice = Invoice::find($invoiceId);
    expect($invoice->customer_id)->toBe($customer->id);
    expect((int) $invoice->total)->toBe(40000);
    expect($invoice->items()->count())->toBe(1);
});

/**
 * TC-CUS-021: POST /api/v1/estimates/{id}/send - Teklif postalama
 * On Kosul: Kayitli (DRAFT) teklif
 * Girdi: Gonder istegi (subject, body, from, to)
 * Beklenen: E-posta bildirim kuyruguna eklenmelidir (SendEstimateMail queued).
 */
test('TC-CUS-021: POST /api/v1/estimates/{id}/send SendEstimateMail i e-posta kuyruguna eklemelidir', function () {
    Mail::fake();

    $customer = ($this->makeCustomer)(['email' => 'teklif.alici@sirket.com.tr']);
    $estimate = Estimate::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'status' => Estimate::STATUS_DRAFT,
    ]);

    $response = postJson("/api/v1/estimates/{$estimate->id}/send", [
        'subject' => 'Yeni Teklifiniz',
        'body' => 'Teklifiniz ekte yer almaktadir.',
        'from' => 'admin@craterapp.com',
        'to' => 'teklif.alici@sirket.com.tr',
    ]);

    $response->assertOk();
    $response->assertJson(['success' => true]);
    expect($estimate->fresh()->status)->toBe(Estimate::STATUS_SENT);

    $sentSync = Mail::sent(SendEstimateMail::class)->count();
    $queued = Mail::queued(SendEstimateMail::class)->count();

    expect($queued)->toBe(
        1,
        "SendEstimateMail kuyruga alinmadi (queued={$queued}); Estimate::send() Mail::to()->send() ile senkron gonderiyor (sent={$sentSync}) ve SendEstimateMail ShouldQueue uygulamiyor (app/Models/Estimate.php:366, app/Mail/SendEstimateMail.php:12)."
    );
});

/**
 * TC-CUS-022: POST /api/v1/customer/login - Musteri portali login
 * On Kosul: Musteri portal kullanicisi (enable_portal = true, sifre: secret123)
 * Girdi: Gecerli e-posta ve sifre
 * Beklenen: HTTP 200 ve Sanctum musteri erisim token'i donmelidir.
 */
test('TC-CUS-022: POST /api/v1/customer/login gecerli portal bilgileriyle HTTP 200 ve Sanctum token donmelidir', function () {
    $customer = ($this->makeCustomer)([
        'email' => 'portal.musteri@sirket.com.tr',
        'password' => 'secret123',
        'enable_portal' => true,
    ]);
    $credentials = ['email' => 'portal.musteri@sirket.com.tr', 'password' => 'secret123'];

    // 1) Gereksinimde tanimli uc nokta
    $specResponse = postJson('/api/v1/customer/login', $credentials);
    $specStatus = $specResponse->status();

    // 2) Crater'in gercek rotasi (routes/web.php:44) - oturum (session) tabanli
    $actualResponse = postJson("/{$this->company->slug}/customer/login", $credentials);
    $actualStatus = $actualResponse->status();
    $actualBody = json_encode($actualResponse->json());

    expect($specStatus)->toBe(
        200,
        "Gereksinimdeki POST /api/v1/customer/login ucu HTTP {$specStatus} dondu. Crater'in gercek rotasi POST /{company:slug}/customer/login (HTTP {$actualStatus}, govde {$actualBody}) olup token degil yalnizca oturum cerezi uretir."
    );

    $token = $specResponse->json('token') ?? $specResponse->json('access_token') ?? $specResponse->json('data.token');
    expect($token)->not->toBeNull();
});
