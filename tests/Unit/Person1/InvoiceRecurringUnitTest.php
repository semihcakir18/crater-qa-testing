<?php

use Carbon\Carbon;
use Crater\Http\Requests\InvoicesRequest;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\Customer;
use Crater\Models\Invoice;
use Crater\Models\InvoiceItem;
use Crater\Models\RecurringInvoice;
use Crater\Models\TaxType;
use Crater\Models\User;
use Crater\Services\SerialNumberFormatter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->admin = User::find(1);
    $this->company = $this->admin->companies()->first();
    $this->usd = Currency::where('code', 'USD')->first();
    $this->try = Currency::where('code', 'TRY')->first();

    CompanySetting::setSettings([
        'currency' => (string) $this->usd->id,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
    ], $this->company->id);

    Sanctum::actingAs($this->admin, ['*']);
    request()->headers->set('company', (string) $this->company->id);
    BouncerFacade::scope()->to($this->company->id);
});

/**
 * Helper: Build a bound InvoicesRequest instance just like Laravel's HTTP pipeline.
 */
function makeInvoiceRequest(array $payload, int $companyId, User $user): InvoicesRequest
{
    $req = InvoicesRequest::create('/api/v1/invoices', 'POST', $payload);
    $req->headers->set('company', (string) $companyId);
    $req->setUserResolver(fn () => $user);
    $req->setContainer(app());
    $req->setRedirector(app('redirect'));

    return $req;
}

/**
 * TC-INV-001: Kalem toplam tutari hesaplama dogrulugu
 * On Kosul: Fatura kalemi nesnesi
 * Girdi: Miktar: 5, Birim Fiyat: 150.00 (15000 cents)
 * Beklenen: Kalem toplami 750.00 (75000 cents) hesaplanmalidir.
 */
test('TC-INV-001: fatura kalemi toplam tutari (5 * 150.00 = 75000 cents) sunucu tarafinda hesaplanmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $invoice = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'recurring_invoice_id' => null,
        'exchange_rate' => 1,
    ]);

    // Pass quantity=5 and price=15000 (150.00) with uncalculated/tampered total=0
    // Backend Invoice::createItems / InvoiceItem must compute total = quantity * price = 75000
    Invoice::createItems($invoice, [
        [
            'name' => 'Yazilim Kalite Danismanligi',
            'description' => 'Unit test line item',
            'quantity' => 5,
            'price' => 15000, // 150.00
            'discount_type' => 'fixed',
            'discount_val' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => 0, // client did not calculate / tampered total
        ],
    ]);

    $item = $invoice->items()->first();

    expect($item)->not->toBeNull();
    expect((int) $item->total)
        ->toBe(75000, 'Invoice::createItems() / InvoiceItem has NO server-side line total calculation (quantity * price); it blindly persists client-supplied total (0 instead of 75000).');
});

/**
 * TC-INV-002: Yuzdesel indirim (Percentage Discount) hesabi
 * On Kosul: Ara toplam: 1000 TL (100000 cents)
 * Girdi: Indirim orani: %15
 * Beklenen: Indirim tutari 150 TL (15000 cents), indirimli tutar 850 TL (85000 cents) olmalidir.
 */
test('TC-INV-002: yuzdesel indirim (%15) 1000 TL ara toplamdan 150 TL duserek 850 TL hesaplamalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-UNIT-002',
        'template_name' => 'invoice1',
        'discount_type' => 'percentage',
        'discount' => 15,
        'discount_val' => 0, // uncalculated by client
        'sub_total' => 100000,
        'tax' => 0,
        'total' => 100000, // uncalculated by client
        'items' => [
            [
                'name' => 'Hizmet',
                'quantity' => 1,
                'price' => 100000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 100000,
            ],
        ],
    ];

    $req = makeInvoiceRequest($payload, $this->company->id, $this->admin);
    $invoice = Invoice::createInvoice($req);

    expect((int) $invoice->discount_val)
        ->toBe(15000, 'Invoice::createInvoice() / InvoicesRequest does NOT calculate percentage discount_val (15% of 100000 = 15000) server-side.');
    expect((int) $invoice->total)
        ->toBe(85000, 'Invoice::createInvoice() does NOT subtract percentage discount from total server-side (expected 85000).');
});

/**
 * TC-INV-003: Sabit tutarli indirim (Fixed Amount Discount)
 * On Kosul: Ara toplam: 500 TL (50000 cents)
 * Girdi: Sabit indirim: 100 TL (10000 cents)
 * Beklenen: Genel toplamdan tam 100 TL dusulmelidir (40000 cents).
 */
test('TC-INV-003: sabit tutarli indirim (100 TL) 500 TL ara toplamdan tam 100 TL duserek 400 TL uretmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-UNIT-003',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 100,
        'discount_val' => 10000,
        'sub_total' => 50000,
        'tax' => 0,
        'total' => 50000, // uncalculated by client
        'items' => [
            [
                'name' => 'Hizmet',
                'quantity' => 1,
                'price' => 50000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 50000,
            ],
        ],
    ];

    $req = makeInvoiceRequest($payload, $this->company->id, $this->admin);
    $invoice = Invoice::createInvoice($req);

    expect((int) $invoice->total)
        ->toBe(40000, 'Invoice::createInvoice() does NOT compute fixed discount subtraction server-side (50000 - 10000 = 40000); it persists client-supplied total.');
});

/**
 * TC-INV-004: Tekil vergi (Simple Tax) hesaplama
 * On Kosul: Matrah: 1000 TL (100000 cents)
 * Girdi: KDV orani: %18
 * Beklenen: Vergi tutari 180 TL (18000 cents) olarak hesaplanmalidir.
 */
test('TC-INV-004: tekil vergi (%18 KDV) 1000 TL matrah uzerinden 180 TL (18000 cents) hesaplanmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $kdv = TaxType::create([
        'name' => 'KDV',
        'percent' => 18,
        'compound_tax' => 0,
        'company_id' => $this->company->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-UNIT-004',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 100000,
        'tax' => 0, // uncalculated by client
        'total' => 100000,
        'items' => [
            [
                'name' => 'Hizmet',
                'quantity' => 1,
                'price' => 100000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 100000,
            ],
        ],
        'taxes' => [
            [
                'tax_type_id' => $kdv->id,
                'name' => 'KDV',
                'percent' => 18,
                'compound_tax' => 0,
                'amount' => 0, // uncalculated by client
            ],
        ],
    ];

    $req = makeInvoiceRequest($payload, $this->company->id, $this->admin);
    $invoice = Invoice::createInvoice($req);

    expect((int) $invoice->taxes()->first()->amount)
        ->toBe(18000, 'Invoice::createTaxes() does NOT calculate simple tax (100000 * 18% = 18000) server-side.');
    expect((int) $invoice->tax)->toBe(18000);
});

/**
 * TC-INV-005: Bilesik vergi (Compound Tax) hesaplama
 * On Kosul: Matrah: 1000 TL (100000 cents), Vergi 1: %10
 * Girdi: Vergi 2: %5 (Bilesik)
 * Beklenen: Vergi 2, (1000 + 100) * 0.05 = 55 TL (5500 cents) hesaplanmalidir.
 */
test('TC-INV-005: bilesik vergi (%5) 1000 TL matrah ve %10 tekil vergi sonrasi 55 TL (5500 cents) hesaplanmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $tax1 = TaxType::create([
        'name' => 'Vergi 1',
        'percent' => 10,
        'compound_tax' => 0,
        'company_id' => $this->company->id,
    ]);

    $tax2 = TaxType::create([
        'name' => 'Vergi 2 Bilesik',
        'percent' => 5,
        'compound_tax' => 1,
        'company_id' => $this->company->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-UNIT-005',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 100000,
        'tax' => 10000,
        'total' => 110000,
        'items' => [
            [
                'name' => 'Hizmet',
                'quantity' => 1,
                'price' => 100000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 100000,
            ],
        ],
        'taxes' => [
            [
                'tax_type_id' => $tax1->id,
                'name' => 'Vergi 1',
                'percent' => 10,
                'compound_tax' => 0,
                'amount' => 10000,
            ],
            [
                'tax_type_id' => $tax2->id,
                'name' => 'Vergi 2 Bilesik',
                'percent' => 5,
                'compound_tax' => 1,
                'amount' => 0, // uncalculated by client
            ],
        ],
    ];

    $req = makeInvoiceRequest($payload, $this->company->id, $this->admin);
    $invoice = Invoice::createInvoice($req);

    $compoundRow = $invoice->taxes()->where('tax_type_id', $tax2->id)->first();

    expect((int) $compoundRow->amount)
        ->toBe(5500, 'Crater PHP backend has NO compound_tax formula ((100000 + 10000) * 0.05 = 5500); compound_tax is only computed in Vue frontend.');
});

/**
 * TC-INV-006: Kurus yuvarlama ve integer saklama butunlugu
 * On Kosul: 3 basamakli float sonuc
 * Girdi: Tutar: 10.555 TL (1055.5 cents)
 * Beklenen: Veritabaninda cents bazinda 1056 olarak saklanmalidir.
 */
test('TC-INV-006: 10.555 TL (1055.5 cents) tutar kurus yuvarlama ile veritabaninda 1056 integer olarak saklanmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    // 10.555 TL expressed in cents is 1055.5.
    // Also check exchange-rate float multiplication: 1000 * 1.0555 = 1055.5
    $invoice = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'recurring_invoice_id' => null,
        'sub_total' => 1055.5,
        'total' => 1055.5,
        'due_amount' => 1055.5,
        'base_total' => 1000 * 1.0555,
        'exchange_rate' => 1.0555,
    ]);

    $invoice->refresh();

    expect($invoice->total)
        ->toBe(1056, 'Invoice::$casts["total"] => "integer" truncates 1055.5 to 1055 via PHP (int) cast instead of half-up rounding to 1056.');
});

/**
 * TC-INV-007: Genel toplam butunluk denklemi dogrulamasi
 * On Kosul: Fatura modeli
 * Girdi: Subtotal (100000), Discount (10000), Taxes (18000), tutarsiz Total (50000)
 * Beklenen: Total = Subtotal - Discount + Tax (108000) esitligi saglanmalidir.
 */
test('TC-INV-007: fatura genel toplam butunluk denklemi (Total = Subtotal - Discount + Tax) backend tarafinda korunmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-UNIT-007',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 100,
        'discount_val' => 10000,
        'sub_total' => 100000,
        'tax' => 18000,
        'total' => 50000, // deliberately breaks Total = 100000 - 10000 + 18000 = 108000
        'items' => [
            [
                'name' => 'Hizmet',
                'quantity' => 1,
                'price' => 100000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 100000,
            ],
        ],
    ];

    $req = makeInvoiceRequest($payload, $this->company->id, $this->admin);
    $validationFailed = Validator::make($payload, $req->rules())->fails();

    $invoice = Invoice::createInvoice($req);

    $expectedTotal = $invoice->sub_total - $invoice->discount_val + $invoice->tax;

    expect($validationFailed || ((int) $invoice->total === (int) $expectedTotal))
        ->toBeTrue("InvoicesRequest passed validation AND Invoice::createInvoice() persisted inconsistent total={$invoice->total} when Subtotal({$invoice->sub_total}) - Discount({$invoice->discount_val}) + Tax({$invoice->tax}) = {$expectedTotal}.");
});

/**
 * TC-INV-008: Seri numarasi formatlayici (SerialNumberFormatter)
 * On Kosul: Sablon: INV-{YYYY}-{NUMBER} (Crater syntax: {{SERIES:INV}}{{DELIMITER:-}}{{DATE_FORMAT:Y}}{{DELIMITER:-}}{{SEQUENCE:5}})
 * Girdi: Yil: 2026, Sayi: 42 (onceki sequence 41), Pad: 5
 * Beklenen: Cikti: INV-2026-00042 uretilmelidir.
 */
test('TC-INV-008: SerialNumberFormatter 2026 yili ve 42 sirasi icin INV-2026-00042 uretmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    CompanySetting::setSettings([
        'invoice_number_format' => '{{SERIES:INV}}{{DELIMITER:-}}{{DATE_FORMAT:Y}}{{DELIMITER:-}}{{SEQUENCE:5}}',
    ], $this->company->id);

    Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-2026-00041',
        'sequence_number' => 41,
    ]);

    $nextNumber = (new SerialNumberFormatter())
        ->setModel(new Invoice())
        ->setCompany($this->company->id)
        ->setCustomer($customer->id)
        ->getNextNumber();

    $expectedYear = date('Y');
    expect($nextNumber)->toBe("INV-{$expectedYear}-00042");
});

/**
 * TC-INV-009: Vade tarihi (due_date) kontrol fonksiyonu
 * On Kosul: Fatura tarihi: 15.10.2026
 * Girdi: Vade: 10.10.2026
 * Beklenen: Tarih gecmiste oldugundan validasyon hatasi vermelidir.
 */
test('TC-INV-009: vade tarihi fatura tarihinden once (10.10.2026 < 15.10.2026) oldugunda validasyon hatasi vermelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-10', // earlier than invoice_date!
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-DUE-009',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 10000,
        'tax' => 0,
        'total' => 10000,
        'items' => [
            [
                'name' => 'Hizmet',
                'quantity' => 1,
                'price' => 10000,
                'total' => 10000,
            ],
        ],
    ];

    $req = makeInvoiceRequest($payload, $this->company->id, $this->admin);
    $validator = Validator::make($payload, $req->rules());

    expect($validator->fails())
        ->toBeTrue('InvoicesRequest::rules() only specifies due_date => ["nullable"] with NO after_or_equal:invoice_date rule; due_date 2026-10-10 < invoice_date 2026-10-15 passed validation.');
});

/**
 * TC-INV-010: Tekrarlayan fatura next_date hesaplama (Aylik)
 * On Kosul: Baslangic: 01.01.2026, Ay: Monthly (0 0 1 * *)
 * Girdi: Cron tetikleme simulasyonu
 * Beklenen: Bir sonraki tarih 01.02.2026 olarak hesaplanmalidir.
 */
test('TC-INV-010: RecurringInvoice::getNextInvoiceDate aylik (0 0 1 * *) frekans icin 2026-01-01 sonrasi 2026-02-01 hesaplamalidir', function () {
    $nextDate = RecurringInvoice::getNextInvoiceDate('0 0 1 * *', '2026-01-01 00:00:00');

    expect(Carbon::parse($nextDate)->format('Y-m-d'))->toBe('2026-02-01');
});

/**
 * TC-INV-011: Tekrarlayan fatura limit kontrolu (Count bazli)
 * On Kosul: Limit: 5 fatura
 * Girdi: 5. fatura uretildi -> 6. uretim denemesi
 * Beklenen: 6. uretim engellenmeli ve durum COMPLETED olmalidir.
 */
test('TC-INV-011: tekrarlayan fatura COUNT limiti (5) doldugunda 6. uretim engellenmeli ve durum COMPLETED olmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $recurring = RecurringInvoice::create([
        'starts_at' => Carbon::yesterday()->format('Y-m-d H:i:s'),
        'next_invoice_at' => Carbon::today()->format('Y-m-d H:i:s'),
        'send_automatically' => false,
        'status' => RecurringInvoice::ACTIVE,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
        'sub_total' => 10000,
        'total' => 10000,
        'tax' => 0,
        'due_amount' => 10000,
        'discount' => 0,
        'discount_val' => 0,
        'discount_type' => 'fixed',
        'template_name' => 'invoice1',
        'customer_id' => $customer->id,
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
        'creator_id' => $this->admin->id,
        'frequency' => '0 0 1 * *',
        'limit_by' => RecurringInvoice::COUNT,
        'limit_count' => 5,
        'exchange_rate' => 1,
    ]);

    $recurring->items()->create([
        'name' => 'Aylik Abonelik',
        'company_id' => $this->company->id,
        'quantity' => 1,
        'price' => 10000,
        'discount_type' => 'fixed',
        'discount_val' => 0,
        'discount' => 0,
        'tax' => 0,
        'total' => 10000,
        'exchange_rate' => 1,
        'base_price' => 10000,
        'base_discount_val' => 0,
        'base_tax' => 0,
        'base_total' => 10000,
    ]);

    // Generate 5 invoices up to limit
    for ($i = 1; $i <= 5; $i++) {
        $recurring->generateInvoice();
    }

    expect(Invoice::where('recurring_invoice_id', $recurring->id)->count())->toBe(5);

    // 6th attempt must be blocked and mark recurring invoice as COMPLETED
    $recurring->generateInvoice();
    $recurring->refresh();

    expect(Invoice::where('recurring_invoice_id', $recurring->id)->count())->toBe(5);
    expect($recurring->status)->toBe(RecurringInvoice::COMPLETED);
});

/**
 * TC-INV-012: Doviz kuru (Exchange Rate) donusum fonksiyonu
 * On Kosul: Sirket para birimi TRY, Fatura tutari: 100 USD (10000 cents)
 * Girdi: Kur: 34.50 TRY
 * Beklenen: Sistem para birimi karsiligi 3450.00 TRY (345000 cents) hesaplanmalidir.
 */
test('TC-INV-012: doviz kuru donusumu 100 USD * 34.50 TRY = 3450.00 TRY (345000 cents) hesaplamalidir', function () {
    CompanySetting::setSettings([
        'currency' => (string) $this->try->id,
    ], $this->company->id);

    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'exchange_rate' => 34.50,
        'invoice_number' => 'INV-FX-012',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 10000, // 100.00 USD
        'tax' => 0,
        'total' => 10000,
        'items' => [
            [
                'name' => 'USD Hizmet',
                'quantity' => 1,
                'price' => 10000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 10000,
            ],
        ],
    ];

    $req = makeInvoiceRequest($payload, $this->company->id, $this->admin);
    $req->validateResolved();
    $computed = $req->getInvoicePayload();

    expect((float) $computed['exchange_rate'])->toBe(34.5);
    expect((int) round($computed['base_total']))->toBe(345000);
    expect((int) round($computed['base_sub_total']))->toBe(345000);
    expect((int) round($computed['base_due_amount']))->toBe(345000);
});
