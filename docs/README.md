# Crater Yazılım Kalitesi ve Test Teknikleri — Ekip Test Dokümantasyonu

Bu klasör, Yüksek Lisans Yazılım Kalitesi ve Test Teknikleri dersi kapsamında açık kaynaklı **Crater Invoicing (`crater-invoice/crater` v6.0.6)** üzerinde yürütülen **126 test senaryoluk (3 Kişi × 42 Test)** kapsamlı test çalışmasının ana planını, kişi bazlı test raporlarını, hata kataloglarını ve görsel kanıtlarını içerir.

> **Temel Kural:** Crater kaynak kodu (`app/`, `resources/`, `routes/`, `database/`, `config/`, `composer.json`, `package.json`) **hiçbir şekilde değiştirilmemiştir**. Tespit edilen tüm hatalar ve gereksinim eksikleri doğrudan **FAIL** olarak kanıtlarıyla raporlanır.

## Ekip Modül Dağılımı & Dizin Standardı

| Üye | Modül | Test Aralığı | Backend Test Klasörleri | Playwright UI & Sistem Dosyaları | Rapor Dosyası | Durum |
|---|---|---|---|---|---|---|
| **Kişi 1** | Faturalar & Tekrarlayan Faturalar | `TC-INV-001` – `042` | `tests/Unit/Person1/`, `tests/Feature/Person1/` | `tests/E2E/tests/person1.ui.spec.ts`, `person1.system.spec.ts` | [PERSON1_TEST_RAPORU.md](./PERSON1_TEST_RAPORU.md) | **Tamamlandı (24 PASS / 18 FAIL)** |
| **Kişi 2** | Müşteriler & Teklifler | `TC-CUS-001` – `042` | `tests/Unit/Person2/`, `tests/Feature/Person2/` | `tests/E2E/tests/person2.ui.spec.ts`, `person2.system.spec.ts` | [PERSON2_TEST_RAPORU.md](./PERSON2_TEST_RAPORU.md) | **Tamamlandı (23 PASS / 19 FAIL)** |
| **Kişi 3** | Ödemeler, Giderler, Ayarlar & RBAC | `TC-PAY-001` – `042` | `tests/Unit/Person3/`, `tests/Feature/Person3/` | `tests/E2E/tests/person3.ui.spec.ts`, `person3.system.spec.ts` | [PERSON3_TEST_RAPORU.md](./PERSON3_TEST_RAPORU.md) | **Tamamlandı (27 PASS / 15 FAIL)** |

## Dokümanlar
- **Ana Test Planı ve 126 Gereksinim Kataloğu:** [crater_test_plan_and_requirements.md](./crater_test_plan_and_requirements.md)
- **Ekip Arkadaşları (Kişi 1 & Kişi 2) İçin AI Master Promptu:** [EKIP_AI_MASTER_PROMPT.md](./EKIP_AI_MASTER_PROMPT.md)
- **Kişi 3 Detaylı Test Raporu & Hata Kataloğu:** [PERSON3_TEST_RAPORU.md](./PERSON3_TEST_RAPORU.md)
- **Playwright GUI Sistem Testi Sunum Rehberi:** [GUI_TEST_SUNUM_REHBERI.md](./GUI_TEST_SUNUM_REHBERI.md)
- **Görsel Ekran Görüntüleri:** `./evidence/` (`TC-PAY-023.png` – `TC-PAY-038.png`)

## Hızlı Kurulum (Kişi 1 & Kişi 2 İçin)
1. PHP 8.1 + `composer install --no-interaction --prefer-dist` (veya PHP 8.1 taşınabilir kurulum)
2. `.env` dosyasını SQLite ile oluşturup `php artisan migrate:fresh --seed --force` ve `php artisan db:seed --class=DemoSeeder --force` çalıştırın.
3. `cd tests/E2E && npm install && npx playwright install chromium`
4. Backend testleri: `.\tests\run-person3-backend-tests.ps1`
5. Görsel Sistem Testi GUI: `.\tests\E2E\open-person3-system-gui.ps1`
