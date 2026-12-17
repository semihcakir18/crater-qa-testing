# Crater Açık Kaynak Fatura & Muhasebe Sistemi
## Yüksek Lisans Yazılım Kalitesi ve Test Teknikleri — KİŞİ 2 Kapsamlı Test Raporu ve Hata Kataloğu

**Tarih:** 17 Aralık 2026  
**Test Edilen Proje:** `crater-invoice/crater` (v6.0.6, commit `05d5ce26`)  
**Sorumlu Modül:** KİŞİ 2 — Müşteri Yönetimi (CRM), Teklifler (Estimates) ve Müşteri Portalı  
**Test Kapsamı:** 42 Test Senaryosu (`TC-CUS-001` – `TC-CUS-042`)  
**Kaynak Kod Değişikliği:** **0 satır** (`git diff` tamamen boştur — yalnızca test ve dokümantasyon eklenmiştir)

---

## 1. Yönetici Özeti

| Test Seviyesi / Türü | Test ID Aralığı | Toplam | PASS | FAIL | Başarı Oranı | Araç |
|---|---|---:|---:|---:|---:|---|
| **Birim Testleri (UNIT)** | `TC-CUS-001` – `TC-CUS-012` | 12 | 8 | 4 | %66.7 | Pest PHP / PHPUnit (PHP 8.1.34) |
| **API & Entegrasyon (API)** | `TC-CUS-013` – `TC-CUS-022` | 10 | 6 | 4 | %60.0 | Pest PHP + Laravel HTTP / SQLite |
| **UI & E2E Testleri (UI)** | `TC-CUS-023` – `TC-CUS-032` | 10 | 5 | 5 | %50.0 | Playwright (Chromium GUI + Trace/Video) |
| **Sistem & İş Mantığı (SYS)** | `TC-CUS-033` – `TC-CUS-038` | 6 | 3 | 3 | %50.0 | Playwright Interactive UI Mode (`--ui`) + DB Verify |
| **Güvenlik & Sınır Değer (SEC)** | `TC-CUS-039` – `TC-CUS-042` | 4 | 1 | 3 | %25.0 | Pest PHP + Sanctum + Bouncer RBAC |
| **GENEL TOPLAM** | **`TC-CUS-001` – `TC-CUS-042`** | **42** | **23** | **19** | **%54.8** | **Pest PHP + Playwright GUI** |

**Öne çıkan bulgular:**
- **Çok kiracılı (multi-tenant) IDOR:** Şirket A yöneticisi, Şirket B'ye ait müşteriyi `PUT /api/v1/customers/{id}` ile güncelleyebiliyor (HTTP 200) — `DEF-CUS-001`.
- **Veri kaybı:** Müşteri silindiğinde geçmiş faturalar, ödemeler ve teklifler fiziksel olarak siliniyor; soft delete yok — `DEF-CUS-002`.
- **Müşteri portalında teklif onayı imkânsız:** "Accept/Reject Estimate" butonları yalnızca `DRAFT` teklifte render ediliyor, portal ise `DRAFT` teklifleri hiç döndürmüyor — `DEF-CUS-004`.
- Teklif toplamları sunucu tarafında yeniden hesaplanmıyor; istemcinin gönderdiği `total` olduğu gibi kaydediliyor — `DEF-CUS-003`.

---

## 2. Test Ortamı ve Kurulum Mimarisi

- **Backend Çalıştırma Ortamı:** Portable PHP 8.1.34 (`crater-tools/php81`, tüm gerekli uzantılar aktif: `pdo_sqlite`, `sqlite3`, `gd`, `zip`, `mbstring`, `fileinfo`, `openssl`, `bcmath`, `exif`, `curl`). Laravel 8.83.16 ve kilitli bağımlılıklarla tam uyumluluk için Crater `Dockerfile` hedef sürümü olan PHP 8.1 kullanılmıştır.
- **Veritabanı:** Birim/API/Güvenlik testlerinde SQLite `:memory:` (`RefreshDatabase` + `DatabaseSeeder` + `DemoSeeder`); canlı E2E/Sistem testlerinde her senaryodan önce `tests/E2E/helpers/seed-person2.php` ile `migrate:fresh` edilip deterministik verilerle doldurulan yerel SQLite veritabanı (`crater_e2e.sqlite`).
- **E2E Ön Ayarları (seed):** Şirket para birimi `USD`, tarih formatı `Y-m-d`, `estimate_convert_action = no_action`; portal kullanıcıları `enable_portal = true` ve parola ile oluşturulur.
- **Görsel (GUI) Sistem Test Aracı:** `@playwright/test` (Chromium). Tüm UI ve Sistem testleri için `trace: 'on'`, `video: 'on'` ve `screenshot: 'on'` aktiftir; `npx playwright test tests/person2.system.spec.ts --ui` ile etkileşimli görsel test koşucusu (GUI) hazırlanmıştır.
- **Node.js:** Playwright 1.x için Node 22 (`crater-tools/node22`); bağımlılıklar yalnızca `tests/E2E` altında kuruludur, kök `package.json` değiştirilmemiştir.

### Test Dosyaları Dizini
- `tests/Unit/Person2/CustomerEstimateUnitTest.php` — `TC-CUS-001`..`TC-CUS-012`
- `tests/Feature/Person2/CustomerEstimateApiTest.php` — `TC-CUS-013`..`TC-CUS-022`
- `tests/Feature/Person2/CustomerSecurityBoundaryTest.php` — `TC-CUS-039`..`TC-CUS-042`
- `tests/E2E/tests/person2.ui.spec.ts` — `TC-CUS-023`..`TC-CUS-032`
- `tests/E2E/tests/person2.system.spec.ts` — `TC-CUS-033`..`TC-CUS-038`
- `tests/E2E/helpers/seed-person2.php` & `query-person2.php` — Senaryo bazlı SQLite seed ve DB doğrulama yardımcıları
- `tests/run-person2-backend-tests.ps1` — 26 backend testini (Unit + API + SEC) tek komutla çalıştırır
- `tests/E2E/open-person2-system-gui.ps1` — Sistem testlerini Playwright GUI modunda açar
- `tests/E2E/playwright-report/index.html` — Playwright Etkileşimli HTML Raporu
- `docs/evidence/TC-CUS-023.png` .. `TC-CUS-038.png` — Tüm 16 UI ve Sistem testine ait ekran görüntüleri

---

## 3. Tam İzlenebilirlik Matrisi (42 Test Senaryosu)

### 3.1 Birim Testleri (`TC-CUS-001` – `TC-CUS-012`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Süre | Durum | Gerçekleşen Sonuç | Kanıt | Hata Kodu |
|---|---|---|---:|:---:|---|---|---|
| **TC-CUS-001** | Müşteri ad-soyad formatlama (`"Ahmet Yılmaz"`) | String Format | 0.61s | PASS | Ad API kaynağında ve PDF yer tutucusunda Türkçe karakterleri bozulmadan `"Ahmet Yılmaz"` | Pest çıktısı | — |
| **TC-CUS-002** | Kümülatif açık bakiye (`500 ödenmiş + 300 + 200 açık`) | Agregasyon | 0.23s | PASS | `CustomersController::index` -> `due_amount = 50000` (500.00) | Pest çıktısı | — |
| **TC-CUS-003** | Fatura adresinin teslimat adresine klonlanması | Veri Kopyalama | 0.17s | PASS | İki adres tüm alanlarıyla birebir aynı, ayrı kayıtlar (`type = billing / shipping`) | Pest çıktısı | — |
| **TC-CUS-004** | Teklif toplamı (`2 kalem = 500`, `-50` indirim, `%18 KDV` -> `531.00`) | Matematiksel Formül | 0.16s | FAIL | Doğru değerler gönderildiğinde `53100` kaydediliyor; ancak `total = 100` gönderildiğinde `100` kaydedildi (sunucu yeniden hesaplamıyor) | Pest çıktısı | `DEF-CUS-003` |
| **TC-CUS-005** | `expiry_date` dün (teklif tarihinden önce) reddedilmeli | BVA / Tarih | 0.16s | FAIL | `EstimatesRequest` validasyonu geçti (`fails() = false`) | Pest çıktısı | `DEF-CUS-009` |
| **TC-CUS-006** | İlk teklif numarası `EST-000001` | Seri No Mantığı | 0.20s | PASS | `SerialNumberFormatter` -> `EST-000001` | Pest çıktısı | — |
| **TC-CUS-007** | Geçerli e-posta (`ahmet.yilmaz@sirket.com.tr`) | ECP (Geçerli Sınıf) | 0.21s | PASS | `CustomerRequest` validasyonu geçti | Pest çıktısı | — |
| **TC-CUS-008** | Telefon `+90 (555) 123-4567` -> `+905551234567` temizleme | Veri Normalizasyonu | 0.28s | FAIL | DB'de ham değer `"+90 (555) 123-4567"` saklandı | Pest çıktısı | `DEF-CUS-014` |
| **TC-CUS-009** | Teklif ACCEPTED + `accepted_at` zaman damgası | Durum Makinesi | 0.24s | FAIL | Durum `ACCEPTED` oldu ancak `estimates` tablosunda `accepted_at` kolonu yok | Pest çıktısı | `DEF-CUS-011` |
| **TC-CUS-010** | Teklif REJECTED durumu | Durum Makinesi | 0.23s | PASS | Durum kalıcı olarak `REJECTED` | Pest çıktısı | — |
| **TC-CUS-011** | Müşteri istatistikleri (faturalanan / ödenen) | Agregasyon | 0.32s | PASS | `CustomerStatsController` -> faturalanan `100000`, ödenen `50000` | Pest çıktısı | — |
| **TC-CUS-012** | Özel alan `"Vergi Dairesi: Kadıköy"` | Key-Value İlişki | 0.30s | PASS | `custom_field_values` kaydı müşteriyle hatasız ilişkilendirildi | Pest çıktısı | — |

### 3.2 API & Entegrasyon Testleri (`TC-CUS-013` – `TC-CUS-022`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Süre | Durum | Gerçekleşen Sonuç | Kanıt | Hata Kodu |
|---|---|---|---:|:---:|---|---|---|
| **TC-CUS-013** | `POST /api/v1/customers` — müşteri + adresler | Entegrasyon | 0.86s | PASS | HTTP `2xx` (başarılı), `customers` ve `addresses` tablolarına yazıldı | Pest çıktısı | — |
| **TC-CUS-014** | Aynı e-posta ile ikinci kayıt | Negatif Test | 0.32s | PASS | HTTP `422`, `"The email has already been taken."` | Pest çıktısı | — |
| **TC-CUS-015** | `GET /api/v1/customers?search=Ahmet` | API Filtreleme | 0.34s | PASS | Yalnızca eşleşen müşteriler döndü | Pest çıktısı | — |
| **TC-CUS-016** | `GET /api/v1/customers/{id}/stats` — faturalanan, ödenen, **bakiye** | API Raporlama | 0.24s | FAIL | Yanıtta `salesTotal`, `totalReceipts` var; bakiye (kalan borç) metriği yok (`null`) | Pest çıktısı | `DEF-CUS-012` |
| **TC-CUS-017** | `PUT /api/v1/customers/{id}` — adres + telefon | API Güncelleme | 0.19s | PASS | HTTP `200`, DB güncellendi | Pest çıktısı | — |
| **TC-CUS-018** | Faturası olan müşteriyi silme — kontrollü hata veya faturalar korunmalı | Veri Bütünlüğü | 0.29s | FAIL | `DELETE /api/v1/customers/{id}` HTTP `500` (`destroy()` yok); UI'ın kullandığı `POST /customers/delete` HTTP `200` ve fatura **fiziksel olarak silindi** | Pest çıktısı | `DEF-CUS-002` |
| **TC-CUS-019** | `POST /api/v1/estimates` | Entegrasyon | 0.34s | PASS | HTTP `201 Created`, `estimates` + `estimate_items` yazıldı | Pest çıktısı | — |
| **TC-CUS-020** | `POST /api/v1/estimates/{id}/convert-to-invoice` | Entegrasyon | 2.62s | PASS | Yeni fatura oluştu ve ID'si döndü | Pest çıktısı | — |
| **TC-CUS-021** | `POST /api/v1/estimates/{id}/send` — mail kuyruğa eklenmeli | Asenkron İş | 0.31s | FAIL | `Mail::assertQueued` sayısı `0`; `SendEstimateMail` senkron gönderiliyor (`ShouldQueue` yok) | Pest çıktısı | `DEF-CUS-013` |
| **TC-CUS-022** | `POST /api/v1/customer/login` — HTTP 200 + Sanctum token | Kimlik Doğrulama | 0.31s | FAIL | Tanımlı uç nokta HTTP `404`; gerçek uç nokta `POST /{slug}/customer/login` yalnızca `{"success":true}` döner, token yok | Pest çıktısı | `DEF-CUS-007` |

### 3.3 UI & E2E Testleri (`TC-CUS-023` – `TC-CUS-032`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Süre | Durum | Gerçekleşen Sonuç | Kanıt | Hata Kodu |
|---|---|---|---:|:---:|---|---|---|
| **TC-CUS-023** | "Aynı adres" checkbox -> teslimat adresi kilitli / reaktif kopya | UI Form Mantığı | 18.8s | FAIL | Checkbox yok; yalnızca tek seferlik `"Copy from Billing"` butonu var. Fatura şehri `Ankara` yapılınca teslimat `İstanbul` kaldı ve düzenlenebilir | [TC-CUS-023.png](./evidence/TC-CUS-023.png) | `DEF-CUS-015` |
| **TC-CUS-024** | Müşteri detayında "Faturalar / Teklifler" sekmeleri | UI Navigasyon | 17.8s | FAIL | Sayfada `role=tab` öğesi yok; yalnızca kenar çubuğu + satış grafiği; `INV-000001` / `EST-000001` listelenmiyor | [TC-CUS-024.png](./evidence/TC-CUS-024.png) | `DEF-CUS-016` |
| **TC-CUS-025** | Teklif oluşturma akışı ve dinamik tutar | E2E Form Akışı | 26.0s | PASS | Müşteri + ürün seçildi, miktar `2` -> tutar anında `$ 3,000.00`; kayıt sonrası DB `total = 300000` | [TC-CUS-025.png](./evidence/TC-CUS-025.png) | — |
| **TC-CUS-026** | Teklif listesinden önizleme modalı (PDF şablonu) | UI Modal | 19.2s | FAIL | Listede `"Preview"` aksiyonu yok; `"Resend Estimate"` modalındaki `"Preview"` yalnızca e-posta gövdesini gösteriyor (kalemler/tutarlar yok) | [TC-CUS-026.png](./evidence/TC-CUS-026.png) | `DEF-CUS-017` |
| **TC-CUS-027** | `"Convert to Invoice"` onay modalı | UI Onay Diyaloğu | 19.1s | PASS | `"Are you sure?"` + `"This estimate will be used to create a new Invoice."`; `Cancel` sonrası fatura oluşmadı | [TC-CUS-027.png](./evidence/TC-CUS-027.png) | — |
| **TC-CUS-028** | Müşteri aramasında debounce (tek API isteği) | Performans / Ağ | 19.1s | PASS | `"Test"` harf harf yazıldı -> yalnızca **1** `display_name=Test` isteği; tabloda 2 eşleşme | [TC-CUS-028.png](./evidence/TC-CUS-028.png) | — |
| **TC-CUS-029** | Portalda yalnızca kendi faturalarını görme | Veri İzolasyonu | 14.0s | PASS | Liste yalnızca `INV-ALI-001/002`; `invoice_id` filtre sondası da başka müşterinin faturasını döndürmedi | [TC-CUS-029.png](./evidence/TC-CUS-029.png) | — |
| **TC-CUS-030** | Portalda teklif kabul -> anında ACCEPTED | E2E Portal | 26.8s | FAIL | SENT teklif ekranında `"Accept Estimate"` butonu render edilmiyor | [TC-CUS-030.png](./evidence/TC-CUS-030.png) | `DEF-CUS-004` |
| **TC-CUS-031** | Silme işleminde kırmızı tehlike modalı | UI Uyarı | 19.1s | PASS | `bg-red-100` ikon kutusu, `text-red-600` ikon, `bg-red-600` Ok butonu; iptalde müşteri korundu | [TC-CUS-031.png](./evidence/TC-CUS-031.png) | — |
| **TC-CUS-032** | Telefon giriş maskesi `(555) 000-0000` | UI Input Mask | 18.7s | FAIL | Değer maskesiz `"5550000000"` kaldı (ana ve fatura adresi telefonu) | [TC-CUS-032.png](./evidence/TC-CUS-032.png) | `DEF-CUS-018` |

### 3.4 Sistem & İş Mantığı (Lifecycle) Testleri (`TC-CUS-033` – `TC-CUS-038`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Süre | Durum | Gerçekleşen Sonuç | Kanıt | Hata Kodu |
|---|---|---|---:|:---:|---|---|---|
| **TC-CUS-033** | Teklif yaşam döngüsü `DRAFT -> SENT -> ACCEPTED` | Durum Geçişi | 30.8s | PASS | `"Mark as Sent"` ve `"Mark as accepted"` ile geçişler UI ve DB'de doğrulandı | [TC-CUS-033.png](./evidence/TC-CUS-033.png) | — |
| **TC-CUS-034** | 3 kalemli, %10 iskontolu, %18 KDV'li teklif -> fatura (kuruş eşitliği) | Finansal Dönüşüm | 26.8s | PASS | Fatura `sub_total 75000`, `discount_val 7500`, `tax 12150`, `total = due_amount = 79650`, 3 kalem birebir | [TC-CUS-034.png](./evidence/TC-CUS-034.png) | — |
| **TC-CUS-035** | Dönüşüm sonrası `estimates.invoice_id` referansı | Referans Bütünlüğü | 34.3s | FAIL | Fatura oluştu ancak `estimates` tablosunda `invoice_id` kolonu yok; teklif-fatura ilişkisi kurulmuyor | [TC-CUS-035.png](./evidence/TC-CUS-035.png) | `DEF-CUS-006` |
| **TC-CUS-036** | Süresi geçen teklif -> `EXPIRED` (zamanlanmış görev) | Zamanlanmış İş | 23.9s | PASS | `php artisan check:estimates:status` sonrası `EST-000001` `EXPIRED`, `EST-000002` `SENT` kaldı | [TC-CUS-036.png](./evidence/TC-CUS-036.png) | — |
| **TC-CUS-037** | Müşteri silindiğinde geçmiş faturaların korunması (soft delete) | Veri Bütünlüğü | 24.5s | FAIL | UI'dan silme sonrası kalan fatura `0`, ödeme `0`; müşteri tablosunda `deleted_at` yok | [TC-CUS-037.png](./evidence/TC-CUS-037.png) | `DEF-CUS-002` |
| **TC-CUS-038** | Portal kabulü sonrası admin panelinde okunmamış bildirim | Bildirim Akışı | 30.6s | FAIL | Kabul sonrası `notifications` tablosu boş (`toplam = 0`); Dashboard'da bildirim alanı yok | [TC-CUS-038.png](./evidence/TC-CUS-038.png) | `DEF-CUS-008` |

> **TC-CUS-038 notu:** Portalda `"Accept Estimate"` butonu render edilmediği için (`DEF-CUS-004`), kabul işlemi portal oturum çerezleriyle aynı uç noktaya (`POST /api/v1/xyz/customer/estimate/{id}/status`) yapılmış ve DB'de `ACCEPTED` olduğu doğrulandıktan sonra bildirim kontrolüne geçilmiştir.

### 3.5 Güvenlik & Sınır Değer Testleri (`TC-CUS-039` – `TC-CUS-042`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Süre | Durum | Gerçekleşen Sonuç | Kanıt | Hata Kodu |
|---|---|---|---:|:---:|---|---|---|
| **TC-CUS-039** | ECP: `ali@`, `ali@com`, `ali@@domain` reddedilmeli | ECP | 1.05s | FAIL | `ali@` ve `ali@@domain` reddedildi (HTTP `422`); **`ali@com` kabul edilip kaydedildi** | Pest çıktısı | `DEF-CUS-010` |
| **TC-CUS-040** | Portal kimliğiyle `GET /api/v1/users` -> HTTP 403 | Yetki Matrisi | 0.42s | FAIL | Portal oturumu HTTP `401`; müşteri Sanctum token'ı HTTP `500` (`Call to undefined method Customer::hasCompany()`) | Pest çıktısı | `DEF-CUS-005` |
| **TC-CUS-041** | IDOR: Şirket A kullanıcısı Şirket B müşterisini `PUT` edememeli | IDOR / Multi-Tenancy | 0.49s | FAIL | HTTP **`200`**, Şirket B müşterisinin adı değişti; `GET` de HTTP `200` | Pest çıktısı | `DEF-CUS-001` |
| **TC-CUS-042** | SQLi: arama alanında `admin' OR '1'='1` | SQL Injection | 0.39s | PASS | HTTP `200`, `0` sonuç; `scopeWhereSearch` parametreli `LIKE` kullanıyor | Pest çıktısı | — |

---

## 4. Hata Kataloğu (IEEE 829)

### 4.1 Özet Tablo

| Hata ID | Önem | İlişkili Test(ler) | Kök Neden (Dosya & Satır) | Kısa Açıklama |
|---|:---:|---|---|---|
| **DEF-CUS-001** | **Critical** | `TC-CUS-041` | `app/Policies/CustomerPolicy.php:67-74`, `routes/api.php:252` | Müşteri güncelleme politikası şirket aidiyetini kontrol etmiyor; başka şirketin müşterisi güncellenebiliyor (IDOR). |
| **DEF-CUS-002** | **Critical** | `TC-CUS-018`, `TC-CUS-037` | `app/Models/Customer.php:132-176`, `routes/api.php:248,252` | Müşteri silme; fatura, ödeme, teklif ve adresleri hard-delete ediyor. REST `DELETE` rotası `destroy()` olmadığı için HTTP 500. |
| **DEF-CUS-003** | **Critical** | `TC-CUS-004` | `app/Http/Requests/EstimatesRequest.php:53-61`, `app/Models/Estimate.php:208-246` | `sub_total` / `tax` / `total` istemciden alınıp yeniden hesaplanmadan kaydediliyor (tutar manipülasyonu). |
| **DEF-CUS-004** | **High** | `TC-CUS-030` | `resources/scripts/customer/views/estimates/View.vue:6-21`, `app/Http/Controllers/V1/Customer/Estimate/EstimatesController.php:29` | Portal Accept/Reject butonları yalnızca `DRAFT` durumda render ediliyor; portal `DRAFT` teklifleri hiç döndürmüyor -> butonlar asla görünmüyor. |
| **DEF-CUS-005** | **High** | `TC-CUS-040` | `app/Http/Middleware/CompanyMiddleware.php:21-23` | Müşteri token'ı admin API'sine geldiğinde `Customer::hasCompany()` çağrılıyor -> HTTP 500; 403 ile kontrollü reddedilmiyor. |
| **DEF-CUS-006** | **High** | `TC-CUS-035` | `database/migrations/2017_05_05_055609_create_estimates_table.php`, `app/Http/Controllers/V1/Admin/Estimate/ConvertEstimateController.php:25-133` | Teklif ile oluşan fatura arasında referans (`invoice_id`) yok; dönüşüm izlenemiyor. |
| **DEF-CUS-007** | **High** | `TC-CUS-022` | `routes/web.php:10,44`, `app/Http/Controllers/V1/Customer/Auth/LoginController.php` | Portal girişi API uç noktası (`/api/v1/customer/login`) yok; mevcut web girişi yalnızca oturum açar, Sanctum token döndürmez. |
| **DEF-CUS-008** | **High** | `TC-CUS-038` | `app/Http/Controllers/V1/Customer/Estimate/AcceptEstimateController.php:21-35` | Müşteri teklifi kabul ettiğinde admin için bildirim (Notification) oluşturulmuyor. |
| **DEF-CUS-009** | **Medium** | `TC-CUS-005` | `app/Http/Requests/EstimatesRequest.php:34-36` | `expiry_date` yalnızca `nullable`; `after_or_equal:estimate_date` kuralı yok. |
| **DEF-CUS-010** | **Medium** | `TC-CUS-039` | `app/Http/Requests/CustomerRequest.php:33-37` | E-posta kuralı RFC modunda; noktasız alan adı (`ali@com`) kabul ediliyor (`email:rfc,dns` / `filter` yok). |
| **DEF-CUS-011** | **Medium** | `TC-CUS-009` | `database/migrations/2017_05_05_055609_create_estimates_table.php`, `app/Http/Controllers/V1/Admin/Estimate/ChangeEstimateStatusController.php:22` | Kabul zamanını tutan `accepted_at` alanı yok; durum değişikliği zaman damgası kaydetmiyor. |
| **DEF-CUS-012** | **Medium** | `TC-CUS-016` | `app/Http/Controllers/V1/Admin/Customer/CustomerStatsController.php:123-140` | Müşteri istatistiklerinde bakiye (kalan borç) metriği yok. |
| **DEF-CUS-013** | **Medium** | `TC-CUS-021` | `app/Models/Estimate.php:357-372`, `app/Mail/SendEstimateMail.php:12` | Teklif e-postası `Mail::send()` ile senkron gönderiliyor; `ShouldQueue` uygulanmamış. |
| **DEF-CUS-014** | **Medium** | `TC-CUS-008` | `app/Http/Requests/CustomerRequest.php:41-43` | Telefon numarası normalize edilmeden (`+90 (555) 123-4567`) saklanıyor. |
| **DEF-CUS-015** | **Low** | `TC-CUS-023` | `resources/scripts/admin/views/customers/Create.vue:399-420`, `resources/scripts/admin/stores/customer.js:42-47` | "Aynı adres" checkbox'ı yok; `copyAddress()` tek seferlik kopya, reaktif bağ yok. |
| **DEF-CUS-016** | **Low** | `TC-CUS-024` | `resources/scripts/admin/views/customers/View.vue:85-89` | Müşteri detayında fatura/teklif sekmeleri yok. |
| **DEF-CUS-017** | **Low** | `TC-CUS-026` | `resources/scripts/admin/components/dropdowns/EstimateIndexDropdown.vue:2-147`, `resources/scripts/admin/components/modal-components/SendEstimateModal.vue:90-106` | Listede PDF önizleme modalı yok; mevcut "Preview" yalnızca e-posta gövdesini gösteriyor. |
| **DEF-CUS-018** | **Low** | `TC-CUS-032` | `resources/scripts/admin/views/customers/Create.vue:89-99` | Telefon alanında giriş maskesi yok. |
| **BONUS-01** | **Medium** | Statik İnceleme | `app/Http/Controllers/V1/Admin/Estimate/ConvertEstimateController.php:97-101` | `base_*` kur dönüşüm değerleri tanımsız `$estimateItem` değişkenine yazılıyor (ölü kod); fatura kalemleri güncel kurla yeniden hesaplanmıyor. |
| **BONUS-02** | **Medium** | Statik İnceleme | `app/Http/Controllers/V1/Customer/Estimate/AcceptEstimateController.php:32`, `app/Http/Controllers/V1/Admin/Estimate/ChangeEstimateStatusController.php:22` | `update($request->only('status'))` — durum değeri doğrulanmıyor; portal müşterisi teklifi herhangi bir duruma (`DRAFT`, rastgele metin) çekebilir. |
| **BONUS-03** | **Low** | Statik İnceleme | `resources/scripts/customer/stores/estimate.js:68-70, 95-97` | `findIndex(estimate.id === id)` — `id` route parametresinden string gelir, sayısal ID ile `===` eşleşmez; liste durumu güncellenmez. |

### 4.2 Detaylı Hata Kayıtları

#### Critical

**DEF-CUS-001 — Çok kiracılı IDOR: başka şirketin müşterisi güncellenebiliyor**
- **İlişkili Test:** `TC-CUS-041`
- **Önem / Öncelik:** Critical / P1
- **Kaynak:** `app/Policies/CustomerPolicy.php:67-74` (`update()` yalnızca `BouncerFacade::can('edit-customer', $customer)` kontrol eder), `routes/api.php:252` (`Route::resource('customers')` kapsamsız route-model binding).
- **Beklenen:** Şirket A yöneticisi `PUT /api/v1/customers/{CompanyB_ID}` çağırdığında HTTP 403/404.
- **Gerçekleşen:** HTTP 200; Şirket B müşterisinin adı değişti. `GET` de HTTP 200 ile veriyi döndürüyor.
- **Kök Neden:** Politika `$customer->company_id === request()->header('company')` kontrolü yapmıyor ve binding şirkete göre kapsamlanmamış.

**DEF-CUS-002 — Müşteri silme geçmiş finansal kayıtları fiziksel olarak siliyor**
- **İlişkili Testler:** `TC-CUS-018`, `TC-CUS-037`
- **Önem / Öncelik:** Critical / P1
- **Kaynak:** `app/Models/Customer.php:132-176` (`deleteCustomers()` -> `estimates()->delete()`, `invoice->delete()`, `payments()->delete()` …), `routes/api.php:248` (`POST /customers/delete`), `routes/api.php:252` (`destroy()` olmayan resource rotası).
- **Beklenen:** Faturası olan müşteri silinmek istendiğinde kontrollü hata ya da soft delete; geçmiş faturalar ve ödemeler korunmalı.
- **Gerçekleşen:** UI silme sonrası `INV-ARSIV-001/002` ve `PAY-000001` DB'den tamamen silindi; REST `DELETE` HTTP 500 (`BadMethodCallException`).
- **Kök Neden:** Modellerde `SoftDeletes` yok; silme kaskadı muhasebe kayıtlarını da kapsıyor.

**DEF-CUS-003 — Teklif tutarları sunucuda yeniden hesaplanmıyor**
- **İlişkili Test:** `TC-CUS-004`
- **Önem / Öncelik:** Critical / P1
- **Kaynak:** `app/Http/Requests/EstimatesRequest.php:53-61`, `app/Models/Estimate.php:208-246` (`createEstimate()` payload'u olduğu gibi yazar).
- **Beklenen:** Kalemler (`2 × 250`), `50` indirim ve `%18` KDV'den `total = 53100` sunucuda hesaplanmalı.
- **Gerçekleşen:** İstemci `total = 100` gönderdiğinde DB'ye `100` yazıldı.
- **Kök Neden:** Toplam/vergi alanları yalnızca `required` doğrulanıyor; formül sunucuda uygulanmıyor.

#### High

**DEF-CUS-004 — Portalda teklif kabul/ret butonları hiçbir zaman görünmüyor**
- **İlişkili Test:** `TC-CUS-030`
- **Kaynak:** `resources/scripts/customer/views/estimates/View.vue:6-21` (`v-if="status === 'DRAFT'"`), `app/Http/Controllers/V1/Customer/Estimate/EstimatesController.php:29` (`where('status', '<>', 'DRAFT')`).
- **Beklenen:** SENT teklifte "Accept Estimate" butonu görünür; tıklanınca durum anında `ACCEPTED`.
- **Gerçekleşen:** Buton DOM'da yok; müşteri teklifi kabul/ret edemiyor.
- **Kök Neden:** Koşul ters kurgulanmış (`SENT`/`VIEWED` olmalı).

**DEF-CUS-005 — Müşteri kimliği admin API'sinde 403 yerine 500 üretiyor**
- **İlişkili Test:** `TC-CUS-040`
- **Kaynak:** `app/Http/Middleware/CompanyMiddleware.php:21-23`.
- **Beklenen:** HTTP 403 Forbidden.
- **Gerçekleşen:** Müşteri Sanctum token'ı -> HTTP 500 `Call to undefined method App\Models\Customer::hasCompany()`; portal oturumu -> HTTP 401.
- **Kök Neden:** Middleware kimliğin `User` olduğunu varsayıyor; `Customer` modeli için tip kontrolü yok.

**DEF-CUS-006 — Teklif-fatura referans ilişkisi yok**
- **İlişkili Test:** `TC-CUS-035`
- **Kaynak:** `database/migrations/2017_05_05_055609_create_estimates_table.php` (kolon yok), `app/Http/Controllers/V1/Admin/Estimate/ConvertEstimateController.php:25-133`.
- **Beklenen:** Dönüşüm sonrası `estimates.invoice_id = yeni fatura ID`.
- **Gerçekleşen:** Kolon mevcut değil; fatura oluşuyor ama teklifle bağlantısı kurulmuyor.

**DEF-CUS-007 — Portal giriş API'si ve token desteği yok**
- **İlişkili Test:** `TC-CUS-022`
- **Kaynak:** `routes/web.php:44` (`POST /{company:slug}/customer/login`).
- **Beklenen:** `POST /api/v1/customer/login` -> HTTP 200 + Sanctum token.
- **Gerçekleşen:** HTTP 404; mevcut web girişi `{"success":true}` döndürüp yalnızca oturum çerezi açıyor.

**DEF-CUS-008 — Portal kabulünde admin bildirimi oluşmuyor**
- **İlişkili Test:** `TC-CUS-038`
- **Kaynak:** `app/Http/Controllers/V1/Customer/Estimate/AcceptEstimateController.php:21-35`.
- **Beklenen:** Admin Dashboard'da okunmamış bildirim.
- **Gerçekleşen:** `notifications` tablosu boş; admin arayüzünde bildirim alanı bulunmuyor.

#### Medium

| Hata ID | Test | Kaynak | Beklenen | Gerçekleşen | Kök Neden |
|---|---|---|---|---|---|
| **DEF-CUS-009** | `TC-CUS-005` | `EstimatesRequest.php:34-36` | Dünkü `expiry_date` reddedilmeli | Validasyon geçti | `after_or_equal:estimate_date` kuralı yok |
| **DEF-CUS-010** | `TC-CUS-039` | `CustomerRequest.php:33-37` | `ali@com` HTTP 422 | Kabul edildi, kayıt oluştu | Laravel `email` (RFC) kuralı noktasız alan adını kabul ediyor |
| **DEF-CUS-011** | `TC-CUS-009` | estimates migration, `ChangeEstimateStatusController.php:22` | `accepted_at` dolu | Kolon yok | Durum geçişi zaman damgası tutulmuyor |
| **DEF-CUS-012** | `TC-CUS-016` | `CustomerStatsController.php:123-140` | Bakiye metriği | Yalnızca satış/tahsilat/gider/net kâr | `due_amount` agregasyonu yanıta eklenmemiş |
| **DEF-CUS-013** | `TC-CUS-021` | `Estimate.php:357-372`, `SendEstimateMail.php:12` | Mail kuyruğa eklenmeli | Kuyruk `0`, senkron gönderim | `Mailable` `ShouldQueue` uygulamıyor |
| **DEF-CUS-014** | `TC-CUS-008` | `CustomerRequest.php:41-43` | `+905551234567` | `+90 (555) 123-4567` | Telefon için normalizasyon/format kuralı yok |

#### Low

| Hata ID | Test | Kaynak | Beklenen | Gerçekleşen |
|---|---|---|---|---|
| **DEF-CUS-015** | `TC-CUS-023` | `customers/Create.vue:399-420`, `stores/customer.js:42-47` | "Aynı adres" checkbox, kilitli/reaktif teslimat adresi | Tek seferlik "Copy from Billing" butonu; sonraki değişiklikler yansımıyor |
| **DEF-CUS-016** | `TC-CUS-024` | `customers/View.vue:85-89` | Faturalar/Teklifler sekmeleri | Sekme yok, yalnızca grafik ve kenar çubuğu |
| **DEF-CUS-017** | `TC-CUS-026` | `EstimateIndexDropdown.vue:2-147`, `SendEstimateModal.vue:90-106` | Listeden PDF önizleme modalı | Önizleme aksiyonu yok; Send modalı yalnızca e-posta gövdesini gösteriyor |
| **DEF-CUS-018** | `TC-CUS-032` | `customers/Create.vue:89-99` | `(555) 000-0000` maskesi | Ham `5550000000` |

### 4.3 Bonus Statik Analiz Bulguları

| Bulgu ID | Önem | Kaynak | Açıklama |
|---|:---:|---|---|
| **BONUS-01** | Medium | `ConvertEstimateController.php:97-101` | `base_price`, `base_tax`, `base_total` vb. tanımsız `$estimateItem` dizisine atanıyor ve hiç kullanılmıyor; fatura kalemleri tekliften kopyalanan eski `base_*` değerleriyle oluşturuluyor (çoklu para biriminde kur farkı riski). |
| **BONUS-02** | Medium | `AcceptEstimateController.php:32`, `ChangeEstimateStatusController.php:22` | `status` için `in:ACCEPTED,REJECTED` gibi bir kural yok; istemci teklifi keyfi bir duruma çekebilir. |
| **BONUS-03** | Low | `customer/stores/estimate.js:68-70, 95-97` | Route parametresi (string) ile sayısal `estimate.id` `===` ile karşılaştırılıyor; kabul/ret sonrası liste durumu güncellenmiyor. |

---

## 5. Testleri Yeniden Çalıştırma

```powershell
# Sistem testlerini (TC-CUS-033..038) Playwright GUI modunda açar
.\tests\E2E\open-person2-system-gui.ps1

# 26 backend testini (Unit + API + Güvenlik) PHP 8.1 + Pest ile çalıştırır
.\tests\run-person2-backend-tests.ps1

# Playwright HTML raporunu (trace / video / screenshot) açar
.\tests\E2E\open-html-report.ps1
```

Tüm 16 UI + Sistem testini tek seferde çalıştırmak için:

```powershell
cd tests\E2E
npx playwright test tests/person2.ui.spec.ts tests/person2.system.spec.ts
```
