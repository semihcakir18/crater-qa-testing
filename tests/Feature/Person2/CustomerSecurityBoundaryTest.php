<?php

use Crater\Models\Company;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\Customer;
use Crater\Models\User;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Vinkla\Hashids\Facades\Hashids;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->admin = User::find(1);
    $this->companyA = $this->admin->companies()->first();
    $this->usd = Currency::where('code', 'USD')->first();

    CompanySetting::setSettings([
        'currency' => $this->usd->id,
    ], $this->companyA->id);

    $this->withHeaders([
        'company' => (string) $this->companyA->id,
    ]);
});

/**
 * TC-CUS-039: ECP: Gecersiz e-posta formatlari testi
 * On Kosul: Musteri formu (POST /api/v1/customers)
 * Girdi: Gecersiz sinif: ali@, ali@com, ali@@domain  |  Gecerli sinif temsilcisi: ali@domain.com
 * Beklenen: Gecersiz siniflar icin validasyon hatasi (HTTP 422) verilmelidir.
 */
test('TC-CUS-039: ECP gecersiz e-posta siniflari (ali@, ali@com, ali@@domain) HTTP 422 ile reddedilmelidir', function () {
    Sanctum::actingAs($this->admin, ['*']);

    $valid = postJson('/api/v1/customers', ['name' => 'Gecerli Sinif', 'email' => 'ali@domain.com']);
    expect($valid->status())->toBeIn([200, 201]);

    $results = [];
    foreach (['ali@', 'ali@com', 'ali@@domain'] as $i => $email) {
        $res = postJson('/api/v1/customers', ['name' => "Gecersiz Sinif {$i}", 'email' => $email]);
        $results[$email] = $res->status();
    }

    $accepted = array_keys(array_filter($results, fn ($status) => $status !== 422));
    $summary = json_encode($results);

    expect($accepted)->toBe(
        [],
        "Gecersiz e-posta siniflarindan kabul edilenler: ".implode(', ', $accepted)." (sonuclar: {$summary}). CustomerRequest::rules() yalnizca Laravel 'email' (RFCValidation) kuralini kullaniyor; TLD/nokta zorunlulugu yok (app/Http/Requests/CustomerRequest.php:33-37)."
    );
    expect(Customer::where('email', 'ali@com')->exists())->toBeFalse();
});

/**
 * TC-CUS-040: Yetki Guvenligi: Musteri rolunun admin API'a erisimi
 * On Kosul: Musteri portal kimligi (1: portal oturumu - auth:customer guard, 2: Musteri modeline ait Sanctum personal access token)
 * Girdi: GET /api/v1/users istegi
 * Beklenen: Her iki durumda da HTTP 403 Forbidden ile engellenmelidir.
 */
test('TC-CUS-040: musteri portal kimligi ile GET /api/v1/users istegi HTTP 403 Forbidden ile engellenmelidir', function () {
    $customer = Customer::factory()->create([
        'company_id' => $this->companyA->id,
        'email' => 'portal.yetki@sirket.com.tr',
        'password' => 'secret123',
        'enable_portal' => true,
    ]);

    // 1) Portal oturumu (Crater portalinin gercek kimlik dogrulama yontemi)
    $this->actingAs($customer, 'customer');
    $sessionRes = getJson('/api/v1/users');
    $sessionStatus = $sessionRes->status();
    $sessionLeaked = str_contains($sessionRes->getContent(), 'admin@craterapp.com');

    // 2) Musteri modeline ait Sanctum token (Customer modeli HasApiTokens kullanir)
    app('auth')->forgetGuards();
    $token = $customer->createToken('customer-portal')->plainTextToken;
    $tokenRes = $this->withHeaders(['Authorization' => "Bearer {$token}"])->getJson('/api/v1/users');
    $tokenStatus = $tokenRes->status();
    $tokenLeaked = str_contains($tokenRes->getContent(), 'admin@craterapp.com');
    $tokenError = $tokenRes->json('message');

    expect($sessionLeaked || $tokenLeaked)->toBeFalse('Admin kullanici listesi musteri kimligine sizdi!');

    expect($sessionStatus)->toBe(
        403,
        "Portal oturumu ile GET /api/v1/users HTTP {$sessionStatus} dondu (beklenen 403)."
    );
    expect($tokenStatus)->toBe(
        403,
        "Musteri Sanctum token'i ile GET /api/v1/users HTTP {$tokenStatus} dondu (beklenen 403). Hata: {$tokenError}. auth:sanctum Customer modelini kimlik olarak kabul ediyor, CompanyMiddleware Customer::hasCompany() cagirip cokuyor (app/Http/Middleware/CompanyMiddleware.php:21-23)."
    );
});

/**
 * TC-CUS-041: Multi-Tenancy Guvenligi: Sirketler arasi musteri izolasyonu
 * On Kosul: Sirket A (admin@craterapp.com) oturumu acik; Sirket B'ye ait musteri mevcut
 * Girdi: PUT /api/v1/customers/{Sirket_B_Musteri_ID}
 * Beklenen: Guncelleme engellenmeli, HTTP 404/403 donmeli ve Sirket B verisi degismemelidir.
 */
test('TC-CUS-041: Sirket A kullanicisi Sirket B musterisini PUT ile guncelleyememeli (HTTP 403/404)', function () {
    $ownerB = User::factory()->create([
        'name' => 'Company B Owner',
        'email' => 'ownerb.cus@cratertest.local',
        'role' => 'super admin',
    ]);
    $companyB = Company::create([
        'name' => 'Rakip Sirket B',
        'owner_id' => $ownerB->id,
        'slug' => 'rakip-sirket-b',
    ]);
    $companyB->unique_hash = Hashids::connection(Company::class)->encode($companyB->id);
    $companyB->save();
    $companyB->setupDefaultData();
    $ownerB->companies()->attach($companyB->id);

    $customerB = Customer::factory()->create([
        'company_id' => $companyB->id,
        'name' => 'Sirket B Gizli Musteri',
        'email' => 'gizli@sirketb.com',
        'phone' => '+905550000000',
    ]);

    Sanctum::actingAs($this->admin, ['*']);

    $readRes = getJson("/api/v1/customers/{$customerB->id}");
    $updateRes = putJson("/api/v1/customers/{$customerB->id}", [
        'name' => 'Sirket A Tarafindan Degistirildi',
        'email' => 'gizli@sirketb.com',
        'phone' => '+909999999999',
    ]);

    $after = Customer::find($customerB->id);

    expect($updateRes->status())->toBeIn(
        [403, 404],
        "IDOR: Sirket A kullanicisi Sirket B musterisini HTTP {$updateRes->status()} ile guncelledi (GET HTTP {$readRes->status()}); yeni ad: '{$after->name}'. CustomersController route-model binding sirket kapsami uygulamiyor ve CustomerPolicy::update() yalnizca Bouncer 'edit-customer' yetkisine bakiyor (app/Policies/CustomerPolicy.php:67-74)."
    );
    expect($after->name)->toBe('Sirket B Gizli Musteri');
    expect($after->company_id)->toBe($companyB->id);
});

/**
 * TC-CUS-042: SQL Enjeksiyonu: Musteri arama inputu guvenligi
 * On Kosul: Sirkette 3 musteri var
 * Girdi: search / display_name = admin' OR '1'='1
 * Beklenen: Parametreli sorgu calismali, tum veriler sizmamali (0 sonuc), HTTP 500 olusmamali ve tablo butunlugu korunmalidir.
 */
test('TC-CUS-042: arama inputundaki SQL enjeksiyonu (admin\' OR \'1\'=\'1) veri sizdirmamali ve parametreli calismalidir', function () {
    Sanctum::actingAs($this->admin, ['*']);

    foreach (['Zeynep Arslan', 'Burak Şahin', 'Elif Koç'] as $i => $name) {
        Customer::factory()->create([
            'company_id' => $this->companyA->id,
            'name' => $name,
            'email' => "musteri{$i}@sirket.com.tr",
            'phone' => "55500000{$i}",
        ]);
    }
    $countBefore = Customer::count();

    $payload = "admin' OR '1'='1";

    $searchRes = getJson('/api/v1/customers?limit=all&search='.urlencode($payload));
    $displayRes = getJson('/api/v1/customers?limit=all&display_name='.urlencode($payload));
    $dropRes = getJson('/api/v1/customers?limit=all&search='.urlencode("x'; DROP TABLE customers; --"));

    $searchRes->assertOk();
    $displayRes->assertOk();
    $dropRes->assertOk();

    expect($searchRes->json('data'))->toHaveCount(0);
    expect($displayRes->json('data'))->toHaveCount(0);
    expect($dropRes->json('data'))->toHaveCount(0);
    expect(Customer::count())->toBe($countBefore);
});
