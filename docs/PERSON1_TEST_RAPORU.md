# Crater Açık Kaynak Fatura & Muhasebe Sistemi
## Yüksek Lisans Yazılım Kalitesi ve Test Teknikleri — KİŞİ 1 Kapsamlı Test Raporu ve Hata Kataloğu

**Tarih:** 18 Aralık 2026  
**Test Edilen Proje:** `crater-invoice/crater` (v6.0.6, commit `05d5ce26`)  
**Sorumlu Modül:** KİŞİ 1 — Fatura ve Tekrarlayan Fatura Motoru (Invoices & Recurring Invoices)  
**Test Kapsamı:** 42 Test Senaryosu (`TC-INV-001` – `TC-INV-042`)  
**Kaynak Kod Değişikliği:** **0 satır** (`git diff origin/master -- app/ resources/ routes/ database/ config/ composer.json package.json` tamamen boştur — yalnızca test ve dokümantasyon eklenmiştir)

---

## 1. Yönetici Özeti

| Test Seviyesi / Türü | Test ID Aralığı | Toplam | PASS | FAIL | Başarı Oranı | Araç |
|---|---|---:|---:|---:|---:|---|
| **Birim Testleri (UNIT)** | `TC-INV-001` – `TC-INV-012` | 12 | 4 | 8 | %33.3 | Pest PHP / PHPUnit (PHP 8.1.34) |
| **API & Entegrasyon (API)** | `TC-INV-013` – `TC-INV-022` | 10 | 7 | 3 | %70.0 | Pest PHP + Laravel HTTP / SQLite |
| **UI & E2E Testleri (UI)** | `TC-INV-023` – `TC-INV-032` | 10 | 8 | 2 | %80.0 | Playwright (Chromium GUI + Trace/Video) |
| **Sistem & İş Mantığı (SYS)** | `TC-INV-033` – `TC-INV-038` | 6 | 4 | 2 | %66.7 | Playwright Interactive UI Mode (`--ui`) + DB Verify |
| **Güvenlik & Sınır Değer (SEC)** | `TC-INV-039` – `TC-INV-042` | 4 | 1 | 3 | %25.0 | Pest PHP + Sanctum + Policy + Blade Preview |
| **GENEL TOPLAM** | **`TC-INV-001` – `TC-INV-042`** | **42** | **24** | **18** | **%57.1** | **Pest PHP + Playwright GUI** |

---

## 2. Test Ortamı ve Kurulum Mimarisi

- **Backend Çalıştırma Ortamı:** PHP 8.1.34 (`CRATER_PHP_BIN=/opt/homebrew/opt/php@8.1/bin/php`, tüm gerekli uzantılar aktif: `pdo_sqlite`, `sqlite3`, `gd`, `zip`, `mbstring`, `fileinfo`, `openssl`, `bcmath`, `exif`, `curl`, `intl`). Laravel 8.83.16 ve kilitli bağımlılıklarla (`nesbot/carbon`, `facade/ignition`) tam uyumluluk sağlamak amacıyla Crater `Dockerfile` hedef sürümü olan PHP 8.1 kullanılmıştır.
- **Veritabanı:** Birim/API/Güvenlik testlerinde SQLite `:memory:` (`RefreshDatabase`); canlı E2E/Sistem testlerinde her senaryodan önce `tests/E2E/helpers/seed-person1.php` ile temizlenen ve deterministik verilerle doldurulan yerel SQLite veritabanı (`crater_e2e.sqlite`).
- **Görsel (GUI) Sistem Test Aracı:** `@playwright/test` (`Chromium`). Tüm UI ve Sistem testleri için `trace: 'on'`, `video: 'on'` ve `screenshot: 'on'` aktif edilmiş; ayrıca `npx playwright test tests/person1.system.spec.ts --ui` ile etkileşimli görsel test koşucusu (GUI) hazırlanmıştır.

### Test Dosyaları Dizini
- `tests/Unit/Person1/InvoiceRecurringUnitTest.php` — `TC-INV-001`..`TC-INV-012`
- `tests/Feature/Person1/InvoiceRecurringApiTest.php` — `TC-INV-013`..`TC-INV-022`
- `tests/Feature/Person1/InvoiceSecurityBoundaryTest.php` — `TC-INV-039`..`TC-INV-042`
- `tests/run-person1-backend-tests.ps1` — Kişi 1 Backend toplu koşum scripti
- `tests/E2E/tests/person1.ui.spec.ts` — `TC-INV-023`..`TC-INV-032`
- `tests/E2E/tests/person1.system.spec.ts` — `TC-INV-033`..`TC-INV-038`
- `tests/E2E/helpers/seed-person1.php` & `query-person1.php` — Senaryo bazlı SQLite seed, DB doğrulama ve Artisan komut yardımcıları
- `tests/E2E/open-person1-system-gui.ps1` — Playwright Interactive UI Mode (`--ui`) başlatıcı
- `tests/E2E/playwright-report/index.html` — Playwright Etkileşimli HTML Raporu
- `docs/evidence/TC-INV-023.png` .. `docs/evidence/TC-INV-038.png` — Tüm 16 UI ve Sistem testine ait ekran görüntüleri

---

## 3. Tam Gereksinim İzlenebilirlik Matrisi (RTM — 42 Test Senaryosu)

### 3.1 Birim Testleri (`TC-INV-001` – `TC-INV-012`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Durum | Gerçekleşen Çıktı | Hata ID |
|---|---|---|:---:|---|---|
| **TC-INV-001** | Kalem toplam tutarı hesaplama doğruluğu (`5 × 150.00 = 75000 cents`) | Matematiksel Doğrulama | FAIL | `Invoice::createItems()` / `InvoiceItem` sunucu tarafında `quantity * price` hesaplamıyor; istemciden gelen `total=0` değerini körü körüne yazdı | `DEF-INV-001` |
| **TC-INV-002** | Yüzdesel indirim hesabı (`1000 TL`, `%15` -> `150 TL` indirim, `850 TL` toplam) | ECP | FAIL | `InvoicesRequest::getInvoicePayload()` / `Invoice::createInvoice()` yüzde indirim hesaplamıyor; `discount_val=0`, `total=100000` olarak kaydedildi | `DEF-INV-001` |
| **TC-INV-003** | Sabit tutarlı indirim (`500 TL`, `100 TL` sabit -> `400 TL`) | BVA | FAIL | Sunucu tarafında sabit indirim düşümü yok; istemciden gelen `total=50000` yerine `40000` hesaplanmadı | `DEF-INV-001` |
| **TC-INV-004** | Tekil vergi (Simple Tax) hesaplama (`1000 TL`, `%18 KDV` -> `180 TL`) | ECP | FAIL | `Invoice::createTaxes()` vergi tutarını hesaplamıyor; `amount=0` ve `invoice.tax=0` olarak saklandı | `DEF-INV-002` |
| **TC-INV-005** | Bileşik vergi (Compound Tax) hesaplama (`1000 TL`, `%10` + `%5` bileşik -> `55 TL`) | Formül Testi | FAIL | PHP backend kod tabanında hiçbir `compound_tax` hesaplama formülü yok; bileşik vergi tutarı `0` kaydedildi | `DEF-INV-002` |
| **TC-INV-006** | Kuruş yuvarlama ve integer saklama bütünlüğü (`10.555 TL` = `1055.5 cents` -> `1056`) | BVA / Hassasiyet | FAIL | `Invoice::$casts['total'] => 'integer'` PHP `(int)` dökümü uygulayarak `1055.5` değerini `1056` yerine `1055` olarak kesti (truncation) | `DEF-INV-003` |
| **TC-INV-007** | Genel toplam bütünlük denklemi (`Total = Subtotal - Discount + Tax`) | Formül Doğrulama | FAIL | `InvoicesRequest` tutarsız `total=50000` (`100000 - 10000 + 18000 = 108000`) değerini reddetmedi ve DB'ye `50000` yazıldı | `DEF-INV-004` |
| **TC-INV-008** | Seri numarası formatlayıcı (`INV-{YYYY}-{NUMBER}`, Yıl `2026`, Sayı `42`, Pad `5`) | String Parsing | PASS | `SerialNumberFormatter::getNextNumber()` -> `INV-2026-00042` üretildi | — |
| **TC-INV-009** | Vade tarihi (`due_date`) kontrolü (`10.10.2026 < 15.10.2026`) | Tarih Mantığı | FAIL | `InvoicesRequest::rules()` `due_date => ['nullable']` tanımlar; `after_or_equal:invoice_date` kuralı olmadığından geçmiş vade geçti | `DEF-INV-005` |
| **TC-INV-010** | Tekrarlayan fatura `next_date` hesaplama (Aylık `0 0 1 * *`, `01.01.2026`) | Cron / Takvim | PASS | `RecurringInvoice::getNextInvoiceDate()` -> `2026-02-01` hesaplandı | — |
| **TC-INV-011** | Tekrarlayan fatura `COUNT` limit kontrolü (Limit `5`, 6. üretim engeli) | BVA | PASS | 5 fatura üretildi, 6. `generateInvoice()` çağrısı yeni fatura üretmedi ve durum `COMPLETED` oldu | — |
| **TC-INV-012** | Döviz kuru dönüşüm fonksiyonu (`100 USD × 34.50 TRY = 3450.00 TRY`) | ECP | PASS | `InvoicesRequest::getInvoicePayload()` -> `exchange_rate = 34.5`, `base_total = 345000` (`3450.00 TRY`) | — |

### 3.2 API & Entegrasyon Testleri (`TC-INV-013` – `TC-INV-022`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Durum | Gerçekleşen Çıktı | Hata ID |
|---|---|---|:---:|---|---|
| **TC-INV-013** | `POST /api/v1/invoices` — Başarılı fatura kaydı | Entegrasyon | PASS | HTTP `200`, `invoices`, `invoice_items` ve `taxes` tablolarına eksiksiz kayıt doğrulandı | — |
| **TC-INV-014** | `POST /api/v1/invoices` — Zorunlu alan validasyonu (`customer_id`, `items` eksik) | Error Guessing | PASS | HTTP `422 Unprocessable Entity`, `customer_id` ve `items` doğrulama hataları döndü | — |
| **TC-INV-015** | `GET /api/v1/invoices?page=2&limit=15` — 50 fatura sayfalama ve limit | API Kontratı | PASS | HTTP `200`, tam `15` kayıt ve `meta` (`current_page=2, per_page=15, total=50, last_page=4`) döndü | — |
| **TC-INV-016** | `GET /api/v1/invoices?status=PAID` — Durum filtresi | API Filtreleme | PASS | HTTP `200`, yalnızca `paid_status=PAID` faturalar listelendi | — |
| **TC-INV-017** | `GET /api/v1/invoices/{id}` — İlişkili detay getirme | API Detay | PASS | HTTP `200`, `customer`, `items` ve `taxes` ilişkileri yüklü olarak döndü | — |
| **TC-INV-018** | `PUT /api/v1/invoices/{id}` — Fatura kalem miktarı `2 -> 5` güncelleme | Veri Bütünlüğü | PASS | HTTP `200`, toplam (`50000`), `due_amount` ve `invoice_items` (`quantity=5`) güncellendi | — |
| **TC-INV-019** | `DELETE /api/v1/invoices/{id}` — Fatura silme (Soft delete doğrulaması) | DB Durum Kontrolü | FAIL | HTTP `500` (`BadMethodCallException: InvoicesController::destroy does not exist`); ayrıca `Invoice` modelinde `SoftDeletes` ve `deleted_at` sütunu yok | `DEF-INV-006` |
| **TC-INV-020** | `POST /api/v1/invoices/{id}/send` — E-posta tetikleme (`SendInvoiceMail` queued) | Entegrasyon | FAIL | HTTP `200` ve `SENT` geçişi gerçekleşti ancak `Invoice::send()` senkron `Mail::send()` kullandığından `SendInvoiceMail` kuyruğa alınmadı (`assertQueued` FAIL) | `DEF-INV-007` |
| **TC-INV-021** | `POST /api/v1/recurring-invoices` — Tekrarlayan fatura şablon kaydı | Entegrasyon | PASS | HTTP `201`, `recurring_invoices` tablosuna frekans, limit ve toplam tutar kaydedildi | — |
| **TC-INV-022** | `POST /api/v1/recurring-invoices/{id}/status` — `PAUSED` durum güncelleme | Durum Güncelleme | FAIL | HTTP `404 Not Found` (`recurring-invoices/{id}/status` rotası tanımlı değil ve `PAUSED` durumu yerine `ON_HOLD` kullanılıyor) | `DEF-INV-008` |

### 3.3 UI & E2E Testleri (`TC-INV-023` – `TC-INV-032`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Süre | Durum | Gerçekleşen Çıktı | Kanıt | Hata ID |
|---|---|---|---:|:---:|---|---|---|
| **TC-INV-023** | Fatura ekranında dinamik satır ekleme/çıkarma | UI Etkileşimi | 12.4s | PASS | 2. satır eklendi (`$ 350.00`), silinince satır sayısı `1` ve ara toplam `$ 200.00` oldu | [TC-INV-023.png](./evidence/TC-INV-023.png) | — |
| **TC-INV-024** | Reaktif ara toplam güncellemesi (Vue Reactivity) | UI Reaktivite | 7.2s | PASS | Miktar `1 -> 4` değiştiğinde sayfa yenilenmeden ara toplam `$ 100.00 -> $ 400.00` güncellendi | [TC-INV-024.png](./evidence/TC-INV-024.png) | — |
| **TC-INV-025** | İndirim türü seçimi (`% <-> $`) ve dinamik arayüz senkronu | UI Senkronizasyon | 5.7s | PASS | `%10` ile `$ 900.00`, `Fixed ($)` geçişinde buton simgesi `$` ve toplam `$ 990.00` oldu | [TC-INV-025.png](./evidence/TC-INV-025.png) | — |
| **TC-INV-026** | Çoklu vergi seçimi dropdown (`KDV %18` + `OTV %5`) ve döküm | UI Bileşen Testi | 5.4s | PASS | Kalem satırında ve alt özette `KDV - 18% ($ 180.00)`, `OTV - 5% ($ 50.00)` ve toplam `$ 1,230.00` listelendi | [TC-INV-026.png](./evidence/TC-INV-026.png) | — |
| **TC-INV-027** | Müşteri seçildiğinde fatura adresi ve para biriminin otomatik dolması | Form Entegrasyonu | 5.7s | PASS | EUR müşteri seçilince `BILL TO` (`Kadikoy, Istanbul, 34710`) ve `€` simgesi otomatik yansıdı | [TC-INV-027.png](./evidence/TC-INV-027.png) | — |
| **TC-INV-028** | Boş form gönderiminde Vuelidate kırmızı hata gösterimi | Form Doğrulama | 4.7s | PASS | Müşteri ve Fatura No altında kırmızı `Field is required` uyarıları çıktı, form gönderilmedi | [TC-INV-028.png](./evidence/TC-INV-028.png) | — |
| **TC-INV-029** | Fatura listesinde anlık arama ve sütun sıralama | Tablo Etkileşimi | 6.2s | PASS | `Total` sütun sıralama oku (`↑/↓`) çalıştı; `INV-TARGET-029` filtresiyle tek satır kaldı | [TC-INV-029.png](./evidence/TC-INV-029.png) | — |
| **TC-INV-030** | Fatura detay sayfasında `"Download PDF"` indirme butonu | E2E Dosya İndirme | 9.6s | FAIL | Fatura detayında ve üç nokta menüsünde `"Download PDF"` butonu yok (yalnızca `Copy PDF Url` ve inline iframe) | [TC-INV-030.png](./evidence/TC-INV-030.png) | `DEF-INV-012` |
| **TC-INV-031** | Tekrarlayan fatura frekans seçicide `Monthly` -> ayın günü seçici | UI Seçici Testi | 10.2s | FAIL | `Monthly` (`0 0 1 * *`) seçildiğinde ayın günü seçici bileşeni açılmıyor; yalnızca `Custom` seçiminde ham cron inputu var | [TC-INV-031.png](./evidence/TC-INV-031.png) | `DEF-INV-013` |
| **TC-INV-032** | Mobil cihazlarda (`375px`) fatura tablosunun responsive uyumu | Responsive / Görsel | 4.3s | PASS | `scrollWidth <= viewportWidth (375px)` (sayfa taşması yok) ve tablo `overflow-x-auto` ile kaydırılabilir | [TC-INV-032.png](./evidence/TC-INV-032.png) | — |

### 3.4 Sistem & İş Mantığı (Lifecycle) Testleri (`TC-INV-033` – `TC-INV-038`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Süre | Durum | Gerçekleşen Çıktı | Kanıt | Hata ID |
|---|---|---|---:|:---:|---|---|---|
| **TC-INV-033** | Fatura Durum Makinesi (`DRAFT -> SENT -> VIEWED`) | STT | 10.2s | PASS | Taslak fatura `Send Invoice` modalıyla `SENT`, müşteri token bağlantısı açılınca `VIEWED` oldu (UI + DB) | [TC-INV-033.png](./evidence/TC-INV-033.png) | — |
| **TC-INV-034** | Günü geçen faturanın `OVERDUE` olarak işaretlenmesi | Zaman / Durum | 5.6s | PASS | `check:invoices:status` sonrası `overdue=true` oldu ve tabloda kırmızı `Overdue` rozeti göründü *(Not: v6.0.5+ tasarımında `paid_status=UNPAID` rozeti korunur)* | [TC-INV-034.png](./evidence/TC-INV-034.png) | — |
| **TC-INV-035** | Kısmi ödeme (`400 / 1000`) -> `PARTIALLY_PAID` ve `600` bakiye | Sistem Entegrasyonu | 8.6s | PASS | UI + DB: `paid_status = PARTIALLY_PAID`, kalan `due_amount = 60000` (`$ 600.00`) | [TC-INV-035.png](./evidence/TC-INV-035.png) | — |
| **TC-INV-036** | Kalan bakiye (`600 / 600`) kapandığında otomatik `PAID` geçişi | Sistem Entegrasyonu | 7.7s | PASS | UI + DB: `paid_status = PAID`, `status = COMPLETED`, `due_amount = 0` (`$ 0.00`) | [TC-INV-036.png](./evidence/TC-INV-036.png) | — |
| **TC-INV-037** | Tekrarlayan fatura cron motoru (`php artisan recurring:check`) | Sistem İşi (Job) | 4.2s | FAIL | `The command "recurring:check" does not exist.` — Crater'da bu Artisan komutu yok, yalnızca `Kernel::schedule()` içi closure mevcut | [TC-INV-037.png](./evidence/TC-INV-037.png) | `DEF-INV-014` |
| **TC-INV-038** | DomPDF çıktısında görsel ve matematiksel uyum (çok kalemli, vergili) | Sistem Çıktısı | 5.4s | FAIL | HTML şablon önizlemesi (`?preview=1`) DB ile birebir uyuştu (`$600.00 / $60.00 / $97.20 / $637.20`), ancak canlı DomPDF akışı (`/invoices/pdf/{hash}`) `%PDF-` yerine `HTTP/1.0 200 OK...` ile başlayarak bozuk PDF üretti ve iframe boş kaldı | [TC-INV-038.png](./evidence/TC-INV-038.png) | `DEF-INV-015` |

### 3.5 Güvenlik & Sınır Değer Testleri (`TC-INV-039` – `TC-INV-042`)

| Test ID | Gereksinim / Test Tanımı | Teknik | Durum | Gerçekleşen Çıktı | Hata ID |
|---|---|---|:---:|---|---|
| **TC-INV-039** | BVA: Fatura kalem adedinde `0` ve `-5` reddi | BVA | FAIL | `POST /api/v1/invoices` hem `quantity=0` hem `quantity=-5` değerlerini HTTP `200` ile kabul ederek DB'ye kaydetti | `DEF-INV-009` |
| **TC-INV-040** | BVA: Yüzdesel indirim sınırı (`%0`, `%100`, `%100.01`, `%105`) | BVA | FAIL | `%0` ve `%100` kabul edildi ancak `%100.01` ve `%105` de HTTP `422` yerine HTTP `200` ile kabul edildi | `DEF-INV-010` |
| **TC-INV-041** | Multi-Tenancy IDOR: Şirket A kullanıcısının Şirket B faturasını okuması | IDOR / Güvenlik | PASS | Hem normal hem sahte `company` başlığı ile `GET /api/v1/invoices/{B_ID}` **HTTP 403 Forbidden** ile engellendi | — |
| **TC-INV-042** | XSS Önleme: Fatura notlarında `<script>alert('xss')</script>` sanitizasyonu | XSS Güvenlik | FAIL | PDF HTML önizlemesi (`/invoices/pdf/{hash}?preview=1`) ham `<script>alert('xss')</script>` etiketini escape etmeden DOM'a bastı (Stored XSS) | `DEF-INV-011` |

---

## 4. Detaylı Hata Kataloğu (IEEE 829 / ISTQB Formatı)

### 4.1 Critical (Kritik) Hatalar

#### `DEF-INV-001` — Sunucu Tarafında Fatura Kalem ve İndirim Hesaplamasının Eksik Olması (Client-Trusted Totals)
- **İlişkili Testler:** `TC-INV-001`, `TC-INV-002`, `TC-INV-003`
- **Önem / Öncelik:** Critical / P1
- **Kaynak Konumu:** `app/Models/Invoice.php:317-364, 481-520`, `app/Models/InvoiceItem.php:11-81`, `app/Http/Requests/InvoicesRequest.php:111-136`
- **Beklenen:** Sunucu, kalem tutarını (`quantity * price`), yüzdesel/sabit indirimi (`discount_val`) ve indirimli toplamı bağımsız olarak hesaplayıp doğrulamalıdır.
- **Gerçekleşen:** `Invoice::createItems()` ve `Invoice::createInvoice()` istemciden gelen `total` ve `discount_val` değerlerini hiçbir hesaplama yapmadan veritabanına yazmaktadır.
- **Teknik Kök Neden:** Tüm finansal hesaplama mantığı yalnızca Vue 3 frontend bileşenlerinde (`CreateItemRow.vue`, `CreateTotal.vue`) yer almakta; PHP backend'de hesaplama servisi bulunmamaktadır.

#### `DEF-INV-002` — Sunucu Tarafında Tekil ve Bileşik Vergi (Simple & Compound Tax) Hesaplamasının Yokluğu
- **İlişkili Testler:** `TC-INV-004`, `TC-INV-005`
- **Önem / Öncelik:** Critical / P1
- **Kaynak Konumu:** `app/Models/Invoice.php:522-540`, `app/Models/Tax.php:10-104`
- **Beklenen:** Tekil vergi (`matrah * percent / 100`) ve bileşik vergi (`(matrah + tekil_vergi) * percent / 100`) backend tarafından hesaplanmalıdır.
- **Gerçekleşen:** `Invoice::createTaxes()` yalnızca istemciden gönderilen `taxes[][amount]` alanını saklar; `app/` dizininin tamamında `compound_tax` kullanan hiçbir formül yoktur.
- **Teknik Kök Neden:** Vergi tutarı hesaplaması yalnızca frontend'de (`CreateTotalTaxes.vue:52-66`) yapılmakta, API doğrudan istemci payload'ına güvenmektedir.

#### `DEF-INV-004` — Genel Toplam Bütünlük Denkleminin (`Total = Subtotal - Discount + Tax`) Doğrulanmaması
- **İlişkili Testler:** `TC-INV-007`
- **Önem / Öncelik:** Critical / P1
- **Kaynak Konumu:** `app/Http/Requests/InvoicesRequest.php:47-61, 118-135`, `app/Models/Invoice.php:317-325`
- **Beklenen:** `sub_total - discount_val + tax != total` olan tutarsız bir fatura isteği reddedilmeli veya sunucu tarafından doğru toplam hesaplanmalıdır.
- **Gerçekleşen:** `sub_total=100000, discount_val=10000, tax=18000` iken `total=50000` (olması gereken `108000`) geçerli kabul edilip veritabanına yazılmıştır.
- **Teknik Kök Neden:** `InvoicesRequest::rules()` bu alanlar için yalnızca `'required'` kuralını uygular; finansal bütünlük kuralı yoktur.

#### `DEF-INV-009` — BVA: Sıfır ve Negatif Kalem Miktarının (`quantity <= 0`) API Tarafından Kabul Edilmesi
- **İlişkili Testler:** `TC-INV-039`
- **Önem / Öncelik:** Critical / P1
- **Kaynak Konumu:** `app/Http/Requests/InvoicesRequest.php:79-81`
- **Beklenen:** `items.*.quantity` alanı `0` veya `-5` olduğunda HTTP `422 Unprocessable Entity` dönmelidir.
- **Gerçekleşen:** Hem `quantity=0` hem `quantity=-5` HTTP `200` ile kabul edilip `invoice_items` tablosuna yazılmıştır.
- **Teknik Kök Neden:** `InvoicesRequest.php:79-81` satırlarında `'items.*.quantity' => ['required']` tanımlıdır; `numeric` veya `gt:0` kısıtı eksiktir.

#### `DEF-INV-010` — BVA: `%100` Üzerindeki Yüzdesel İndirimin (`100.01%`, `105%`) API Tarafından Kabul Edilmesi
- **İlişkili Testler:** `TC-INV-040`
- **Önem / Öncelik:** Critical / P1
- **Kaynak Konumu:** `app/Http/Requests/InvoicesRequest.php:47-52`
- **Beklenen:** `discount_type = percentage` iken `%100.01` ve `%105` değerleri HTTP `422` ile reddedilmelidir.
- **Gerçekleşen:** `%100.01` ve `%105` indirim oranları HTTP `200` ile kaydedilmiştir.
- **Teknik Kök Neden:** `discount` ve `discount_val` için `min:0` veya `max:100` validasyon kuralı tanımlanmamıştır.

#### `DEF-INV-011` — Stored XSS Zafiyeti: Fatura Notlarının HTML Önizlemesinde Escape Edilmeden Basılması
- **İlişkili Testler:** `TC-INV-042`
- **Önem / Öncelik:** Critical / P1
- **Kaynak Konumu:** `resources/views/app/pdf/invoice/invoice1.blade.php:407`, `app/Traits/GeneratesPdfTrait.php:168-183`
- **Beklenen:** Fatura notlarındaki `<script>alert('xss')</script>` girdisi escape edilmeli (`&lt;script&gt;...`) veya temizlenmelidir.
- **Gerçekleşen:** `GET /invoices/pdf/{hash}?preview=1` yanıtında ham `<script>alert('xss')</script>` etiketi doğrudan HTML içine basılmıştır.
- **Teknik Kök Neden:** `GeneratesPdfTrait::getFormattedString()` yalnızca yer tutucu değerlerine (`$values`) `htmlspecialchars()` uygular, kullanıcı notunun kendisini (`$format`) escape etmez; `invoice1.blade.php:407` ise `{!! $notes !!}` ile ham HTML çıktısı üretir.

#### `DEF-INV-015` — Canlı DomPDF Akışının (`GET /invoices/pdf/{hash}`) Bozuk PDF Baytları Üretmesi
- **İlişkili Testler:** `TC-INV-038`
- **Önem / Öncelik:** Critical / P1
- **Kaynak Konumu:** `app/Traits/GeneratesPdfTrait.php:27-32`, `app/Models/Company.php:208, 237`
- **Beklenen:** DomPDF render uç noktası `%PDF-` sihirli başlığıyla geçerli PDF ikili verisi dönmeli ve detay ekranındaki iframe faturayı görsel olarak göstermelidir.
- **Gerçekleşen:** Varsayılan `save_pdf_to_disk = 'NO'` ayarında `/invoices/pdf/{hash}` yanıtının gövdesi `%PDF-` yerine `HTTP/1.0 200 OK...` metin başlıklarıyla başlamakta, bu nedenle tarayıcı iframe içinde PDF'i hiç görüntüleyememektedir ([TC-INV-038.png](./evidence/TC-INV-038.png)).
- **Teknik Kök Neden:** `GeneratesPdfTrait.php:29` satırındaki `response()->make($pdf->stream(), 200, ...)` çağrısı, `barryvdh/laravel-dompdf`'in `Symfony\Component\HttpFoundation\Response` nesnesi döndüren `$pdf->stream()` çıktısını `$pdf->output()` yerine string'e çevirerek yanıt gövdesine yazmaktadır.

---

### 4.2 High (Yüksek) Hatalar

#### `DEF-INV-006` — `DELETE /api/v1/invoices/{id}` Uç Noktasında HTTP 500 ve Soft Delete Eksikliği
- **İlişkili Testler:** `TC-INV-019`
- **Önem / Öncelik:** High / P1
- **Kaynak Konumu:** `routes/api.php:280`, `app/Http/Controllers/V1/Admin/Invoice/InvoicesController.php:13-111`, `app/Models/Invoice.php:21-43`
- **Beklenen:** `DELETE /api/v1/invoices/{id}` HTTP `200` dönmeli ve faturayı `deleted_at` ile yumuşak silme (soft delete) yapmalıdır.
- **Gerçekleşen:** HTTP `500` (`BadMethodCallException: Method InvoicesController::destroy does not exist.`) fırlatıldı; ayrıca `Invoice` modeli `SoftDeletes` trait'ini kullanmamakta ve `invoices` tablosunda `deleted_at` sütunu bulunmamaktadır.
- **Teknik Kök Neden:** `Route::apiResource('invoices', ...)` `destroy` rotasını kaydetmesine rağmen controller yalnızca `POST /api/v1/invoices/delete` için `delete()` metodunu tanımlamıştır.

#### `DEF-INV-008` — `POST /api/v1/recurring-invoices/{id}/status` Rotasının ve `PAUSED` Durumunun Olmaması
- **İlişkili Testler:** `TC-INV-022`
- **Önem / Öncelik:** High / P2
- **Kaynak Konumu:** `routes/api.php:283-290`, `app/Models/RecurringInvoice.php:31-33`
- **Beklenen:** `POST /api/v1/recurring-invoices/{id}/status` uç noktası HTTP `200` ile durumu `PAUSED` olarak güncellemelidir.
- **Gerçekleşen:** HTTP `404 Not Found` döndü.
- **Teknik Kök Neden:** Faturalar için `POST /api/v1/invoices/{invoice}/status` mevcutken tekrarlayan faturalar için durum güncelleme uç noktası tanımlanmamıştır ve modelde `PAUSED` yerine `ON_HOLD` sabiti yer almaktadır.

#### `DEF-INV-014` — `php artisan recurring:check` Artisan Komutunun Mevcut Olmaması
- **İlişkili Testler:** `TC-INV-037`
- **Önem / Öncelik:** High / P2
- **Kaynak Konumu:** `app/Console/Kernel.php:30-48`, `app/Console/Commands/`
- **Beklenen:** `php artisan recurring:check` komutu vakti gelen tekrarlayan faturalardan yeni fatura üretmelidir.
- **Gerçekleşen:** `The command "recurring:check" does not exist.` hatası ile başarısız oldu ([TC-INV-037.png](./evidence/TC-INV-037.png)).
- **Teknik Kök Neden:** `check:invoices:status` ve `check:estimates:status` ayrı Artisan komutları olarak tanımlanmışken, tekrarlayan fatura üretimi bağımsız komut yerine `Kernel::schedule()` içinde anonim closure olarak yazılmıştır.

---

### 4.3 Medium (Orta) Hatalar

#### `DEF-INV-003` — Kuruş Yuvarlama Yerine Integer Kesme (Truncation) Davranışı
- **İlişkili Testler:** `TC-INV-006`
- **Önem / Öncelik:** Medium / P2
- **Kaynak Konumu:** `app/Models/Invoice.php:45-52`, `app/Http/Requests/InvoicesRequest.php:128-132`
- **Beklenen:** `10.555 TL` (`1055.5 cents`) half-up yuvarlama ile `1056` olarak saklanmalıdır.
- **Gerçekleşen:** Eloquent `'integer'` cast'i PHP `(int) 1055.5` uygulayarak `1055` değerini sakladı (1 kuruş kayıp).
- **Teknik Kök Neden:** `Invoice` modelinde ve `InvoicesRequest::getInvoicePayload()` kur çarpımlarında `round()` uygulanmamaktadır.

#### `DEF-INV-005` — Fatura Tarihinden Önceki Vade Tarihinin (`due_date < invoice_date`) Reddedilmemesi
- **İlişkili Testler:** `TC-INV-009`
- **Önem / Öncelik:** Medium / P2
- **Kaynak Konumu:** `app/Http/Requests/InvoicesRequest.php:31-36`
- **Beklenen:** `due_date` (`2026-10-10`) < `invoice_date` (`2026-10-15`) durumunda validasyon hatası verilmelidir.
- **Gerçekleşen:** Validasyon başarıyla geçti (`fails() === false`).
- **Teknik Kök Neden:** `'due_date' => ['nullable']` tanımında `date` ve `after_or_equal:invoice_date` kuralları eksiktir.

#### `DEF-INV-007` — `SendInvoiceMail` E-postasının Kuyruğa Alınmak Yerine Senkron Gönderilmesi
- **İlişkili Testler:** `TC-INV-020`
- **Önem / Öncelik:** Medium / P2
- **Kaynak Konumu:** `app/Models/Invoice.php:463-479`, `app/Mail/SendInvoiceMail.php:12`
- **Beklenen:** `POST /api/v1/invoices/{id}/send` e-postayı kuyruğa (`ShouldQueue` / `Mail::queue`) almalıdır.
- **Gerçekleşen:** `Mail::to(...)->send(new SendInvoiceMail($data))` çağrısı senkron çalıştığından `Mail::assertQueued(SendInvoiceMail::class)` başarısız oldu.
- **Teknik Kök Neden:** `SendInvoiceMail` sınıfı `ShouldQueue` arayüzünü uygulamamakta ve `Invoice::send()` `queue()` yerine `send()` çağırmaktadır.

#### `DEF-INV-012` — Fatura Detay Sayfasında `"Download PDF"` İndirme Butonunun Bulunmaması
- **İlişkili Testler:** `TC-INV-030`
- **Önem / Öncelik:** Medium / P2
- **Kaynak Konumu:** `resources/scripts/admin/views/invoices/View.vue:235-285`, `resources/scripts/admin/components/dropdowns/InvoiceIndexDropdown.vue:1-114`
- **Beklenen:** Fatura detay ekranında veya aksiyon menüsünde doğrudan `.pdf` indirmesini başlatan `"Download PDF"` butonu olmalıdır.
- **Gerçekleşen:** Yalnızca `Copy PDF Url` ve inline PDF `<iframe>` mevcuttur; doğrudan indirme butonu bulunmamaktadır ([TC-INV-030.png](./evidence/TC-INV-030.png)).
- **Teknik Kök Neden:** Arayüzde dosya indirme aksiyonu eklenmemiş, PDF uç noktası da `Content-Disposition: inline` ile yanıt vermektedir.

#### `DEF-INV-013` — Tekrarlayan Fatura Formunda `Monthly` Seçiminde Ayın Günü Seçicisinin Bulunmaması
- **İlişkili Testler:** `TC-INV-031`
- **Önem / Öncelik:** Medium / P3
- **Kaynak Konumu:** `resources/scripts/admin/views/recurring-invoices/create/RecurringInvoiceCreateBasicFields.vue:136-171`, `resources/scripts/admin/stores/recurring-invoice.js:38-50`
- **Beklenen:** Frekans `Monthly` seçildiğinde kullanıcının ayın gününü belirleyebileceği bir seçici bileşen aktifleşmelidir.
- **Gerçekleşen:** Yalnızca sabit `"On the first day of every month at 00:00"` (`0 0 1 * *`) seçeneği mevcuttur; seçildiğinde ek gün seçici görünmemektedir ([TC-INV-031.png](./evidence/TC-INV-031.png)).
- **Teknik Kök Neden:** `RecurringInvoiceCreateBasicFields.vue` yalnızca `CUSTOM` seçildiğinde ham cron string girişi göstermekte, görsel ayın günü seçicisi sunmamaktadır.

---

### 4.4 Statik Kod İncelemesi (Bonus Bulgular)

| Bulgu ID | Önem | Kaynak Konumu | Açıklama |
|---|:---:|---|---|
| **BONUS-INV-01** | **High** | `app/Models/RecurringInvoice.php:400-406` | `updateNextInvoiceDate()` metodu `self::getNextInvoiceDate($this->frequency, $this->starts_at)` çağrısında her seferinde sabit `$this->starts_at` tarihini verir; bu nedenle `next_invoice_at` 1. üretimden sonra bir sonraki döneme ilerlemez. |
| **BONUS-INV-02** | **High** | `app/Http/Controllers/V1/Admin/Invoice/InvoicesController.php:51-53` | `store()` içinde `$invoice->send($request->subject, $request->body)` 2 string argümanla çağrılırken `Invoice::send($data)` tek dizi beklemektedir (`invoiceSend` gönderildiğinde çalışma zamanı hatası). |
| **BONUS-INV-03** | **Medium** | `app/Models/Invoice.php:259-261` | `scopeApplyFilters()` `paid_status` filtresi geldiğinde `$filters->get('paid_status')` yerine yanlışlıkla `$filters->get('status')` parametresini sorguya verir. |
| **BONUS-INV-04** | **Medium** | `app/Models/RecurringInvoice.php:387` | `markStatusAsCompleted()` içinde `if ($this->status == $this->status)` şeklinde her zaman `true` dönen hatalı koşul vardır. |
| **BONUS-INV-05** | **Medium** | `resources/scripts/admin/components/estimate-invoice-common/CreateItemRow.vue:343-346` | Hata mesajı `qty_must_greater_than_zero` olmasına rağmen Vuelidate kuralı `minValue(0)` olarak tanımlıdır ve `0` miktarını geçerli sayar. |
| **BONUS-INV-06** | **Low** | `app/Http/Requests/InvoicesRequest.php:124`, `RecurringInvoiceRequest.php:113` | `tax_per_item` varsayılan fallback değeri `'NO '` (sonda boşluklu) yazılmıştır; strict `'NO'` kontrollerini bozabilir. |

---

## 5. Playwright GUI Sunum ve Yeniden Çalıştırma Komutları

### Windows (PowerShell)
```powershell
# 1. Backend Testleri (Unit + API + Security = 26 Test):
.\tests\run-person1-backend-tests.ps1

# 2. Sistem Testlerini Playwright Etkileşimli GUI Modunda İzleme (TC-INV-033 .. TC-INV-038):
.\tests\E2E\open-person1-system-gui.ps1

# 3. HTML Rapor ve Trace Viewer Açma:
.\tests\E2E\open-html-report.ps1
```

### macOS / Linux (Bash / Zsh)
```bash
# 1. Backend Testleri (PHP 8.1 + Pest):
CRATER_PHP_BIN=/opt/homebrew/opt/php@8.1/bin/php
$CRATER_PHP_BIN vendor/bin/pest tests/Unit/Person1/InvoiceRecurringUnitTest.php
$CRATER_PHP_BIN vendor/bin/pest tests/Feature/Person1/InvoiceRecurringApiTest.php
$CRATER_PHP_BIN vendor/bin/pest tests/Feature/Person1/InvoiceSecurityBoundaryTest.php

# 2. Playwright UI & Sistem Testleri (16 Test):
cd tests/E2E
CRATER_PHP_BIN=/opt/homebrew/opt/php@8.1/bin/php npx playwright test tests/person1.ui.spec.ts tests/person1.system.spec.ts

# 3. Playwright Interactive UI Mode (Sistem Testleri GUI Sunumu):
CRATER_PHP_BIN=/opt/homebrew/opt/php@8.1/bin/php npx playwright test tests/person1.system.spec.ts --ui
```
