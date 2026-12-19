<?php

use Crater\Models\Company;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\Customer;
use Crater\Models\Invoice;
use Crater\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->admin = User::find(1);
    $this->company = $this->admin->companies()->first();
    $this->usd = Currency::where('code', 'USD')->first();

    CompanySetting::setSettings([
        'currency' => (string) $this->usd->id,
        'save_pdf_to_disk' => 'NO',
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
    ], $this->company->id);

    $this->withHeaders([
        'company' => (string) $this->company->id,
    ]);

    Sanctum::actingAs($this->admin, ['*']);
});

/**
 * TC-INV-039: BVA - Fatura kalem adedinde 0 ve negatif deger
 * On Kosul: Fatura olusturma
 * Girdi: Miktar: 0 veya -5 girilir
 * Beklenen: API islemi reddetmeli (HTTP 422 Validasyon hatasi).
 */
test('TC-INV-039: BVA - fatura kalem miktari 0 veya -5 girildiginde API HTTP 422 ile reddetmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $basePayload = [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'template_name' => 'invoice1',
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 0,
        'tax' => 0,
        'total' => 0,
    ];

    // 1) Quantity = 0
    $zeroRes = postJson('/api/v1/invoices', array_merge($basePayload, [
        'invoice_number' => 'INV-BVA-ZERO',
        'items' => [
            [
                'name' => 'Sifir Adet Kalem',
                'quantity' => 0,
                'price' => 10000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 0,
            ],
        ],
    ]));

    expect($zeroRes->status())
        ->toBe(422, 'POST /api/v1/invoices accepted quantity=0 with HTTP ' . $zeroRes->status() . ' instead of HTTP 422.');

    // 2) Quantity = -5
    $negRes = postJson('/api/v1/invoices', array_merge($basePayload, [
        'invoice_number' => 'INV-BVA-NEG',
        'items' => [
            [
                'name' => 'Negatif Adet Kalem',
                'quantity' => -5,
                'price' => 10000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 0,
            ],
        ],
    ]));

    expect($negRes->status())
        ->toBe(422, 'POST /api/v1/invoices accepted quantity=-5 with HTTP ' . $negRes->status() . ' instead of HTTP 422.');
});

/**
 * TC-INV-040: BVA - Indirim yuzdesinde sinir deger (%0, %100, %100.01 / %105)
 * On Kosul: 100 TL (10000 cents) fatura
 * Girdi: Iskonto %0, %100, %100.01 (ve %105)
 * Beklenen: %0 ve %100 kabul edilmeli (%100 toplam 0 olmali); %100.01 hata (HTTP 422) vermelidir.
 */
test('TC-INV-040: BVA - yuzdesel indirimde %0 ve %100 kabul edilmeli, %100.01 ve %105 HTTP 422 vermelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $makePayload = fn (string $num, float $pct, int $discVal, int $total) => [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => $num,
        'template_name' => 'invoice1',
        'discount_type' => 'percentage',
        'discount' => $pct,
        'discount_val' => $discVal,
        'sub_total' => 10000,
        'tax' => 0,
        'total' => $total,
        'items' => [
            [
                'name' => 'BVA Test Kalemi',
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

    // 1) 0% discount -> accepted, total = 10000
    $res0 = postJson('/api/v1/invoices', $makePayload('INV-DISC-0', 0, 0, 10000));
    $res0->assertStatus(200);
    expect((int) $res0->json('data.total'))->toBe(10000);

    // 2) 100% discount -> accepted, total = 0
    $res100 = postJson('/api/v1/invoices', $makePayload('INV-DISC-100', 100, 10000, 0));
    $res100->assertStatus(200);
    expect((int) $res100->json('data.total'))->toBe(0);

    // 3) 100.01% discount -> MUST be rejected with HTTP 422
    $resOver = postJson('/api/v1/invoices', $makePayload('INV-DISC-10001', 100.01, 10001, 0));
    expect($resOver->status())
        ->toBe(422, 'POST /api/v1/invoices accepted 100.01% discount with HTTP ' . $resOver->status() . ' instead of HTTP 422.');

    // 4) 105% discount -> MUST be rejected with HTTP 422
    $res105 = postJson('/api/v1/invoices', $makePayload('INV-DISC-105', 105, 10500, 0));
    expect($res105->status())
        ->toBe(422, 'POST /api/v1/invoices accepted 105% discount with HTTP ' . $res105->status() . ' instead of HTTP 422.');
});

/**
 * TC-INV-041: Multi-Tenancy Guvenligi - Baska firmanin faturasini okuma (IDOR)
 * On Kosul: Sirket A oturumu acik
 * Girdi: GET /api/v1/invoices/{Sirket_B_Fatura_ID}
 * Beklenen: HTTP 404 veya 403 erisim engeli donmelidir.
 */
test('TC-INV-041: Multi-Tenancy IDOR - Sirket A kullanicisi Sirket B faturasini okuyamamali (HTTP 403/404)', function () {
    // Create Company B owned by User B
    $companyB = Company::create([
        'name' => 'Rakip Sirket B',
        'slug' => 'rakip-sirket-b',
        'unique_hash' => 'rakiphashcompanyb041',
    ]);
    $companyB->setupDefaultData();

    $customerB = Customer::factory()->create([
        'company_id' => $companyB->id,
        'currency_id' => $this->usd->id,
    ]);

    $invoiceB = Invoice::factory()->create([
        'company_id' => $companyB->id,
        'customer_id' => $customerB->id,
        'currency_id' => $this->usd->id,
        'recurring_invoice_id' => null,
        'invoice_number' => 'INV-COMPB-SECRET',
        'total' => 77700,
    ]);

    // Create isolated Company A user (belongs ONLY to Company A, NOT Company B)
    $userA = User::factory()->create([
        'name' => 'Sirket A Yoneticisi',
        'email' => 'compa.admin@cratertest.local',
        'role' => 'admin',
    ]);
    $userA->companies()->attach($this->company->id);
    BouncerFacade::scope()->to($this->company->id);
    $userA->assign('super admin');

    Sanctum::actingAs($userA, ['*']);

    // Attempt 1: Normal Company A header targeting Company B invoice ID
    $resNormal = $this->withHeaders(['company' => (string) $this->company->id])
        ->getJson("/api/v1/invoices/{$invoiceB->id}");
    expect($resNormal->status())->toBeIn([403, 404]);

    // Attempt 2: Forged Company B header targeting Company B invoice ID
    $resForged = $this->withHeaders(['company' => (string) $companyB->id])
        ->getJson("/api/v1/invoices/{$invoiceB->id}");
    expect($resForged->status())->toBeIn([403, 404]);
});

/**
 * TC-INV-042: XSS Onleme - Fatura notlari alaninda script sanitization
 * On Kosul: Fatura kayit formu / API
 * Girdi: Not: <script>alert('xss')</script>
 * Beklenen: Script tagleri escape edilmeli, HTML onizlemede/ekranda calismamalidir.
 */
test('TC-INV-042: XSS Onleme - fatura notlarindaki script etiketi escape edilmeli, PDF HTML onizlemede ham olarak basilmamalidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->company->id,
        'currency_id' => $this->usd->id,
    ]);

    $xssPayload = "<script>alert('xss')</script>";

    $createRes = postJson('/api/v1/invoices', [
        'invoice_date' => '2026-10-15',
        'due_date' => '2026-10-30',
        'customer_id' => $customer->id,
        'currency_id' => $this->usd->id,
        'invoice_number' => 'INV-XSS-042',
        'template_name' => 'invoice1',
        'notes' => $xssPayload,
        'discount_type' => 'fixed',
        'discount' => 0,
        'discount_val' => 0,
        'sub_total' => 10000,
        'tax' => 0,
        'total' => 10000,
        'items' => [
            [
                'name' => 'Guvenlik Test Kalemi',
                'quantity' => 1,
                'price' => 10000,
                'discount_type' => 'fixed',
                'discount_val' => 0,
                'discount' => 0,
                'tax' => 0,
                'total' => 10000,
            ],
        ],
    ]);

    $createRes->assertStatus(200);
    $uniqueHash = $createRes->json('data.unique_hash');

    // Render invoice HTML preview endpoint (GET /invoices/pdf/{hash}?preview=1)
    // which renders resources/views/app/pdf/invoice/invoice1.blade.php ({!! $notes !!})
    $previewRes = get("/invoices/pdf/{$uniqueHash}?preview=1");
    $previewRes->assertStatus(200);

    $html = $previewRes->getContent();

    expect(str_contains($html, "<script>alert('xss')</script>"))
        ->toBeFalse('STORED XSS VULNERABILITY: Invoice HTML preview renders raw unescaped <script>alert(\'xss\')</script> via {!! $notes !!} in invoice1.blade.php:407 and GeneratesPdfTrait::getFormattedString().');
});
