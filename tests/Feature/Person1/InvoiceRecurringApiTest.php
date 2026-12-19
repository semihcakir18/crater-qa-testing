<?php

use Crater\Mail\SendInvoiceMail;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\Customer;
use Crater\Models\Invoice;
use Crater\Models\RecurringInvoice;
use Crater\Models\TaxType;
use Crater\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->admin = User::find(1);
    $this->company = $this->admin->companies()->first();
    $this->usd = Currency::where('code', 'USD')->first();

    CompanySetting::setSettings([
        'currency' => (string) $this->usd->id,
        'save_pdf_to_disk' => 'NO',
        'invoice_email_attachment' => 'NO',
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
    ], $this->company->id);

    $this->withHeaders([
        'company' => (string) $this->company->id,
    ]);

    Sanctum::actingAs($this->admin, ['*']);
});

/**
 * TC-INV-013: POST /api/v1/invoices - Basarili fatura kaydi
 * On Kosul: Yetkili Admin kullanicisi
 * Girdi: Gecerli musteri, kalemler ve vergiler
 * Beklenen: HTTP 200, invoices ve invoice_items tablolarina kayit.
 */
test('TC-INV-013: POST /api/v1/invoices gecerli veriyle HTTP 200 donmeli ve invoices ile invoice_items tablolarina yazmalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $taxType = TaxType::create([
        'name' => 'KDV 18',
        'percent' => 18,
        'compound_tax' => 0,
        'company_id' => $this->company->id,
    ]);

    $payload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-API-013',
        'template_name' => 'invoice1',
        'discount_type' => 'percentage',
        'discount' => 10,
        'discount_val' => 10000,
        'sub_total' => 100000,
        'tax' => 16200,
        'total' => 106200,
        'items' => [
            [
                'name' => 'Yazilim Kalite Danismanligi',
                'description' => 'Kapsamli test paketi',
                'quantity' => 2,
                'price' => 50000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 100000,
            ],
        ],
        'taxes' => [
            [
                'tax_type_id' => $taxType->id,
                'name' => 'KDV 18',
                'percent' => 18,
                'compound_tax' => 0,
                'amount' => 16200,
            ],
        ],
    ];

    $response = postJson('/api/v1/invoices', $payload);

    $response->assertStatus(200);
    $invoiceId = $response->json('data.id');
    expect($invoiceId)->not->toBeNull();

    $this->assertDatabaseHas('invoices', [
        'id' => $invoiceId,
        'invoice_number' => 'INV-API-013',
        'customer_id' => $customer->id,
        'sub_total' => 100000,
        'discount_val' => 10000,
        'tax' => 16200,
        'total' => 106200,
    ]);

    $this->assertDatabaseHas('invoice_items', [
        'invoice_id' => $invoiceId,
        'name' => 'Yazilim Kalite Danismanligi',
        'quantity' => 2,
        'price' => 50000,
        'total' => 100000,
    ]);

    $this->assertDatabaseHas('taxes', [
        'invoice_id' => $invoiceId,
        'tax_type_id' => $taxType->id,
        'amount' => 16200,
    ]);
});

/**
 * TC-INV-014: POST /api/v1/invoices - Zorunlu alan validasyonu
 * On Kosul: Eksik payload
 * Girdi: customer_id ve items gonderilmez
 * Beklenen: HTTP 422 Unprocessable Entity ve alan hata mesajlari.
 */
test('TC-INV-014: POST /api/v1/invoices customer_id ve items olmadan HTTP 422 ve alan hatalari donmelidir', function () {
    $response = postJson('/api/v1/invoices', [
        'invoice_date' => '2026-10-15',
        'invoice_number' => 'INV-API-014',
        'template_name' => 'invoice1',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 0,
        'tax' => 0,
        'total' => 0,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['customer_id', 'items']);
});

/**
 * TC-INV-015: GET /api/v1/invoices - Sayfalama ve limit
 * On Kosul: Sistemde 50 fatura
 * Girdi: ?page=2&limit=15
 * Beklenen: HTTP 200, tam 15 kayit ve meta sayfalama verisi donmeli.
 */
test('TC-INV-015: GET /api/v1/invoices?page=2&limit=15 50 fatura icinden tam 15 kayit ve meta bilgisi donmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    for ($i = 1; $i <= 50; $i++) {
        Invoice::factory()->create([
            'company_id' => $this->company->id,
            'customer_id' => $customer->id,
            'currency_id' => $this->usd->id,
            'recurring_invoice_id' => null,
            'invoice_number' => sprintf('INV-PG-%03d', $i),
            'sequence_number' => $i,
            'customer_sequence_number' => $i,
        ]);
    }

    $response = getJson('/api/v1/invoices?page=2&limit=15');

    $response->assertStatus(200);
    expect($response->json('data'))->toHaveCount(15);
    expect((int) $response->json('meta.current_page'))->toBe(2);
    expect((int) $response->json('meta.per_page'))->toBe(15);
    expect((int) $response->json('meta.total'))->toBe(50);
    expect((int) $response->json('meta.last_page'))->toBe(4);
});

/**
 * TC-INV-016: GET /api/v1/invoices?status=PAID - Durum filtresi
 * On Kosul: Cesitli durumlarda faturalar
 * Girdi: status=PAID parametresi
 * Beklenen: Yalnizca odenmis faturalar listelenmeli.
 */
test('TC-INV-016: GET /api/v1/invoices?status=PAID yalnizca odenmis (PAID) faturalari listelemelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $paid1 = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-PAID-001',
        'status' => Invoice::STATUS_COMPLETED,
        'paid_status' => Invoice::STATUS_PAID,
        'due_amount' => 0,
    ]);

    $paid2 = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-PAID-002',
        'status' => Invoice::STATUS_COMPLETED,
        'paid_status' => Invoice::STATUS_PAID,
        'due_amount' => 0,
    ]);

    $unpaid = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-UNPAID-001',
        'status' => Invoice::STATUS_SENT,
        'paid_status' => Invoice::STATUS_UNPAID,
    ]);

    $partial = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-PARTIAL-001',
        'status' => Invoice::STATUS_SENT,
        'paid_status' => Invoice::STATUS_PARTIALLY_PAID,
    ]);

    $response = getJson('/api/v1/invoices?status=PAID');

    $response->assertStatus(200);
    $returnedIds = collect($response->json('data'))->pluck('id')->all();

    expect($returnedIds)->toContain($paid1->id, $paid2->id);
    expect($returnedIds)->not->toContain($unpaid->id);
    expect($returnedIds)->not->toContain($partial->id);
    expect(collect($response->json('data'))->every(fn ($inv) => $inv['paid_status'] === 'PAID'))->toBeTrue();
});

/**
 * TC-INV-017: GET /api/v1/invoices/{id} - Iliskili detay getirme
 * On Kosul: Mevcut fatura ID (customer, items, taxes iliskili)
 * Beklenen: HTTP 200, customer, items, taxes iliskileri yuklu donmeli.
 */
test('TC-INV-017: GET /api/v1/invoices/{id} customer, items ve taxes iliskileriyle HTTP 200 donmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
        'name' => 'Detay Test Musterisi',
    ]);

    $taxType = TaxType::create([
        'name' => 'KDV',
        'percent' => 18,
        'compound_tax' => 0,
        'company_id' => $this->company->id,
    ]);

    $createRes = postJson('/api/v1/invoices', [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-API-017',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 50000,
        'tax' => 9000,
        'total' => 59000,
        'items' => [
            [
                'name' => 'Danismanlik',
                'quantity' => 1,
                'price' => 50000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 50000,
            ],
        ],
        'taxes' => [
            [
                'tax_type_id' => $taxType->id,
                'name' => 'KDV',
                'percent' => 18,
                'compound_tax' => 0,
                'amount' => 9000,
            ],
        ],
    ]);

    $createRes->assertStatus(200);
    $invoiceId = $createRes->json('data.id');

    $showRes = getJson("/api/v1/invoices/{$invoiceId}");

    $showRes->assertStatus(200)
        ->assertJsonPath('data.id', $invoiceId)
        ->assertJsonPath('data.customer.name', 'Detay Test Musterisi')
        ->assertJsonCount(1, 'data.items')
        ->assertJsonCount(1, 'data.taxes')
        ->assertJsonPath('data.items.0.name', 'Danismanlik')
        ->assertJsonPath('data.taxes.0.name', 'KDV');
});

/**
 * TC-INV-018: PUT /api/v1/invoices/{id} - Fatura kalem guncelleme
 * On Kosul: Kayitli fatura (miktar 2, fiyat 100.00 = 200.00)
 * Girdi: Kalem miktari 2'den 5'e cikarilir (500.00)
 * Beklenen: HTTP 200, toplam tutar ve DB kalem kaydi guncellenmeli.
 */
test('TC-INV-018: PUT /api/v1/invoices/{id} kalem miktarini 2den 5e cikarip toplami ve DB kaydini guncellemelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $createRes = postJson('/api/v1/invoices', [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-API-018',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 20000,
        'tax' => 0,
        'total' => 20000,
        'items' => [
            [
                'name' => 'Guncellenecek Kalem',
                'quantity' => 2,
                'price' => 10000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 20000,
            ],
        ],
    ]);

    $createRes->assertStatus(200);
    $invoiceId = $createRes->json('data.id');

    $updateRes = putJson("/api/v1/invoices/{$invoiceId}", [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-API-018',
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 50000,
        'tax' => 0,
        'total' => 50000,
        'items' => [
            [
                'name' => 'Guncellenecek Kalem',
                'quantity' => 5,
                'price' => 10000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 50000,
            ],
        ],
    ]);

    $updateRes->assertStatus(200)
        ->assertJsonPath('data.total', 50000)
        ->assertJsonPath('data.due_amount', 50000);

    $this->assertDatabaseHas('invoices', [
        'id' => $invoiceId,
        'sub_total' => 50000,
        'total' => 50000,
        'due_amount' => 50000,
    ]);

    $this->assertDatabaseHas('invoice_items', [
        'invoice_id' => $invoiceId,
        'name' => 'Guncellenecek Kalem',
        'quantity' => 5,
        'total' => 50000,
    ]);
});

/**
 * TC-INV-019: DELETE /api/v1/invoices/{id} - Fatura silme (Soft delete dogrulamasi)
 * On Kosul: Mevcut fatura ID
 * Girdi: DELETE /api/v1/invoices/{id} silme istegi
 * Beklenen: HTTP 200, fatura silinmeli (Soft delete dogrulamasi).
 */
test('TC-INV-019: DELETE /api/v1/invoices/{id} HTTP 200 donmeli ve faturayi soft delete ile silmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $invoice = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-DEL-019',
    ]);

    // Exact REST endpoint from requirements catalog: DELETE /api/v1/invoices/{id}
    $response = deleteJson("/api/v1/invoices/{$invoice->id}");

    $response->assertStatus(200);
    expect(Schema::hasColumn('invoices', 'deleted_at'))
        ->toBeTrue('invoices table has NO deleted_at column and Invoice model does not use SoftDeletes.');
    $this->assertSoftDeleted('invoices', ['id' => $invoice->id]);
});

/**
 * TC-INV-020: POST /api/v1/invoices/{id}/send - E-posta tetikleme
 * On Kosul: Kayitli fatura
 * Girdi: Fatura gonder endpointi
 * Beklenen: Mail kuyruga alinmali (SendInvoiceMail queued event).
 */
test('TC-INV-020: POST /api/v1/invoices/{id}/send SendInvoiceMail e-postasini kuyruga almalidir', function () {
    Mail::fake();

    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
        'email' => 'musteri@cratertest.local',
    ]);

    $invoice = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-SEND-020',
        'status' => Invoice::STATUS_DRAFT,
    ]);

    $response = postJson("/api/v1/invoices/{$invoice->id}/send", [
        'from' => 'admin@craterapp.com',
        'to' => 'musteri@cratertest.local',
        'subject' => 'Fatura {INVOICE_NUMBER}',
        'body' => 'Sayin {CONTACT_DISPLAY_NAME}, faturaniz ektedir.',
    ]);

    $response->assertStatus(200)
        ->assertJson(['success' => true]);

    $invoice->refresh();
    expect($invoice->status)->toBe(Invoice::STATUS_SENT);

    // Requirement specifies SendInvoiceMail must be queued (queued event)
    Mail::assertQueued(SendInvoiceMail::class, function ($mail) {
        return $mail->hasTo('musteri@cratertest.local');
    });
});

/**
 * TC-INV-021: POST /api/v1/recurring-invoices - Sablon kaydi
 * On Kosul: Yetkili kullanici
 * Girdi: Tekrarlama sikligi ve fatura taslagi
 * Beklenen: HTTP 200/201, recurring_invoices tablosuna kayit.
 */
test('TC-INV-021: POST /api/v1/recurring-invoices tekrarlayan fatura sablonunu DB ye kaydetmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $payload = [
        'starts_at' => '2026-11-01',
        'send_automatically' => false,
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'status' => RecurringInvoice::ACTIVE,
        'frequency' => '0 0 1 * *',
        'limit_by' => RecurringInvoice::COUNT,
        'limit_count' => 12,
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 25000,
        'tax' => 0,
        'total' => 25000,
        'items' => [
            [
                'name' => 'Aylik Bakim Hizmeti',
                'quantity' => 1,
                'price' => 25000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 25000,
            ],
        ],
    ];

    $response = postJson('/api/v1/recurring-invoices', $payload);

    expect($response->status())->toBeIn([200, 201]);
    $recId = $response->json('data.id');
    expect($recId)->not->toBeNull();

    $this->assertDatabaseHas('recurring_invoices', [
        'id' => $recId,
        'customer_id' => $customer->id,
        'frequency' => '0 0 1 * *',
        'status' => RecurringInvoice::ACTIVE,
        'limit_by' => RecurringInvoice::COUNT,
        'limit_count' => 12,
        'total' => 25000,
    ]);
});

/**
 * TC-INV-022: POST /api/v1/recurring-invoices/{id}/status - Durum guncelleme
 * On Kosul: Aktif tekrarlayan fatura
 * Girdi: Durum: PAUSED
 * Beklenen: Durum duraklatildi olarak guncellenmeli.
 */
test('TC-INV-022: POST /api/v1/recurring-invoices/{id}/status aktif tekrarlayan faturayi PAUSED durumuna guncellemelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $recurring = RecurringInvoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'status' => RecurringInvoice::ACTIVE,
        'frequency' => '0 0 1 * *',
        'limit_by' => RecurringInvoice::NONE,
    ]);

    // Exact endpoint from requirements catalog: POST /api/v1/recurring-invoices/{id}/status
    $response = postJson("/api/v1/recurring-invoices/{$recurring->id}/status", [
        'status' => 'PAUSED',
    ]);

    $response->assertStatus(200);

    $recurring->refresh();
    expect($recurring->status)->toBeIn(['PAUSED', RecurringInvoice::ON_HOLD]);
});
