import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'child_process';
import * as path from 'path';
import { loginAsAdmin, seedScenario, queryDb, PHP_BIN } from '../helpers/crater';

const ARTISAN = path.resolve(__dirname, '../../../artisan');

async function loginToCustomerPortal(page: Page, slug: string, email: string, password: string) {
  await page.goto(`/${slug}/customer/login`);
  await page.waitForSelector('input[type="email"]', { state: 'visible' });
  await page.fill('input[type="email"]', email);
  await page.fill('input[type="password"]', password);
  await Promise.all([
    page.waitForURL(`**/${slug}/customer/dashboard`, { timeout: 25000 }),
    page.click('button[type="submit"]'),
  ]);
  await page.waitForLoadState('networkidle');
}

function headerActionMenu(page: Page) {
  return page.locator('main button[aria-haspopup="true"]').filter({ hasNotText: /[A-Za-z]/ }).first();
}

async function confirmDialog(page: Page) {
  const dialog = page.getByRole('dialog');
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: /^Ok$/i }).click();
  await expect(dialog).toBeHidden();
}

async function convertEstimateViaUi(page: Page, estimateId: number) {
  await page.goto(`/admin/estimates/${estimateId}/view`);
  await page.waitForLoadState('networkidle');
  await headerActionMenu(page).click();
  await page.getByRole('menuitem', { name: /Convert to Invoice/i }).click();
  await Promise.all([
    page.waitForURL('**/admin/invoices/*/edit', { timeout: 20000 }),
    confirmDialog(page),
  ]);
  await page.waitForLoadState('networkidle');
}

test.describe('KİŞİ 2 - Sistem / Yaşam Döngüsü Testleri (TC-CUS-033 .. TC-CUS-038)', () => {

  /**
   * TC-CUS-033: Teklif yaşam döngüsü: DRAFT -> SENT -> ACCEPTED
   * Ön Koşul: DRAFT durumunda teklif (EST-000001)
   * Adımlar: Teklif "Mark as Sent" ile gönderildi işaretlenir, ardından "Mark as accepted" ile kabul edilir
   * Beklenen: Statüler sırasıyla geçerli şekilde değişmeli ve DB'ye yansımalıdır.
   */
  test('TC-CUS-033: Teklif durumu UI üzerinden sırasıyla DRAFT -> SENT -> ACCEPTED geçişlerini yapmalı ve DB\'ye yansıtmalıdır', async ({ page }) => {
    const data = seedScenario('tc-cus-033', 'person2');

    await test.step('Ön koşul: Teklifin DB\'de DRAFT olduğunu doğrula', async () => {
      expect(queryDb('estimate', data.estimate_id, 'person2').status).toBe('DRAFT');
    });

    await test.step('Admin girişi yap ve teklif detay sayfasını aç', async () => {
      await loginAsAdmin(page);
      await page.goto(`/admin/estimates/${data.estimate_id}/view`);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).toContainText(data.estimate_number);
    });

    await test.step('"Mark as Sent" butonuna bas, onayla ve DB\'de SENT olduğunu doğrula', async () => {
      await page.getByRole('button', { name: /Mark as Sent/i }).click();
      await confirmDialog(page);
      await expect.poll(() => queryDb('estimate', data.estimate_id, 'person2').status, { timeout: 10000 }).toBe('SENT');
    });

    await test.step('Üç nokta menüsünden "Mark as accepted" seç, onayla ve DB\'de ACCEPTED olduğunu doğrula', async () => {
      await page.reload();
      await page.waitForLoadState('networkidle');
      await headerActionMenu(page).click();
      await page.getByRole('menuitem', { name: /Mark as accepted/i }).click();
      await confirmDialog(page);
      await expect.poll(() => queryDb('estimate', data.estimate_id, 'person2').status, { timeout: 10000 }).toBe('ACCEPTED');
    });

    await test.step('Teklif listesinde durum rozetinin ACCEPTED gösterildiğini doğrula', async () => {
      await page.goto('/admin/estimates');
      const row = page.locator('table tbody tr', { hasText: data.estimate_number });
      await expect(row).toContainText('ACCEPTED');
    });
  });

  /**
   * TC-CUS-034: Kabul edilen teklifin faturaya dönüştürülmesi
   * Ön Koşul: 3 kalemli, %10 iskontolu, %18 KDV'li teklif (Toplam 796.50)
   * Adımlar: UI'dan "Convert to Invoice" tıklanır ve onaylanır
   * Beklenen: Yeni faturanın kalemleri, iskontosu, vergisi ve toplamı teklifle kuruşu kuruşuna aynı olmalıdır.
   */
  test('TC-CUS-034: 3 kalemli iskontolu teklif faturaya dönüştürüldüğünde fatura tutarları teklifle kuruşu kuruşuna aynı olmalıdır', async ({ page }) => {
    const data = seedScenario('tc-cus-034', 'person2');
    const exp = data.expected;

    await test.step('Ön koşul: Teklif tutarlarını DB\'de doğrula (750.00 / 75.00 / 121.50 / 796.50)', async () => {
      const est = queryDb('estimate', data.estimate_id, 'person2');
      expect(est.sub_total).toBe(exp.sub_total);
      expect(est.discount_val).toBe(exp.discount_val);
      expect(est.tax).toBe(exp.tax);
      expect(est.total).toBe(exp.total);
      expect(est.items.length).toBe(exp.items);
    });

    await test.step('Admin girişi yap ve teklifi UI üzerinden faturaya dönüştür', async () => {
      await loginAsAdmin(page);
      await convertEstimateViaUi(page, data.estimate_id);
      await expect(page.locator('main')).toContainText('796.50');
    });

    await test.step('Oluşan faturanın tutarlarını ve kalemlerini teklifle kuruş bazında karşılaştır', async () => {
      const invoiceId = Number(page.url().match(/invoices\/(\d+)\/edit/)![1]);
      const inv = queryDb('latest_invoice', undefined, 'person2');
      expect(inv.id).toBe(invoiceId);
      expect(inv.sub_total, 'sub_total farklı').toBe(exp.sub_total);
      expect(inv.discount_val, 'iskonto farklı').toBe(exp.discount_val);
      expect(inv.tax, 'vergi farklı').toBe(exp.tax);
      expect(inv.total, 'toplam farklı').toBe(exp.total);
      expect(inv.due_amount, 'kalan borç toplamla aynı olmalı').toBe(exp.total);
      expect(inv.items.length).toBe(exp.items);
      expect(inv.items.map((i: any) => [i.name, Number(i.quantity), i.price]).sort()).toEqual(
        [['Destek Saati', 4, 5000], ['Lisans Bedeli', 1, 25000], ['Sunucu Kurulumu', 2, 15000]]
      );
    });
  });

  /**
   * TC-CUS-035: Dönüşüm sonrası referans ilişkisi bütünlüğü
   * Ön Koşul: ACCEPTED teklif dönüştürülür
   * Adımlar: DB'de estimates.invoice_id kontrol edilir
   * Beklenen: Teklif kaydında yeni oluşan invoice_id bulunmalıdır (çift yönlü ilişki).
   */
  test('TC-CUS-035: Faturaya dönüştürülen teklifin estimates.invoice_id alanı yeni faturanın ID\'sini göstermelidir', async ({ page }) => {
    const data = seedScenario('tc-cus-035', 'person2');
    let invoiceId = 0;

    await test.step('Admin girişi yap ve ACCEPTED teklifi UI üzerinden faturaya dönüştür', async () => {
      await loginAsAdmin(page);
      await convertEstimateViaUi(page, data.estimate_id);
      invoiceId = Number(page.url().match(/invoices\/(\d+)\/edit/)![1]);
      expect(invoiceId).toBeGreaterThan(0);
    });

    await test.step('Teklif detay ekranında oluşan faturaya referans olup olmadığını gözlemle', async () => {
      await page.goto(`/admin/estimates/${data.estimate_id}/view`);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).toContainText(data.estimate_number);
    });

    await test.step('DB kontrolü: estimates.invoice_id yeni faturanın ID\'sine eşit olmalıdır', async () => {
      const est = queryDb('estimate', data.estimate_id, 'person2');
      expect(
        est.invoice_id,
        `estimates tablosunda invoice_id kolonu yok (database/migrations/2017_05_05_055609_create_estimates_table.php) ve ConvertEstimateController (app/Http/Controllers/V1/Admin/Estimate/ConvertEstimateController.php:25-133) teklif ile faturayı ilişkilendirmiyor. Okunan değer: ${est.invoice_id}`
      ).toBe(invoiceId);
    });
  });

  /**
   * TC-CUS-036: Geçerlilik tarihi geçen teklifin EXPIRED olması
   * Ön Koşul: Bitiş tarihi dün olan SENT teklif + bitişi 7 gün sonra olan SENT teklif
   * Adımlar: Zamanlanmış görev (check:estimates:status) çalıştırılır
   * Beklenen: Süresi geçen teklif EXPIRED olmalı, geçerli teklif SENT kalmalıdır.
   */
  test('TC-CUS-036: Zamanlanmış görev çalıştığında bitiş tarihi geçmiş teklif EXPIRED olmalı, geçerli teklif SENT kalmalıdır', async ({ page }) => {
    const data = seedScenario('tc-cus-036', 'person2');

    await test.step('Admin girişi yap ve iki teklifin de SENT listelendiğini doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/estimates');
      await expect(page.locator('table tbody tr', { hasText: data.expired_estimate_number })).toContainText('SENT');
      await expect(page.locator('table tbody tr', { hasText: data.valid_estimate_number })).toContainText('SENT');
    });

    await test.step('Zamanlanmış görevi çalıştır: php artisan check:estimates:status', async () => {
      execFileSync(PHP_BIN, [ARTISAN, 'check:estimates:status'], { stdio: 'pipe' });
    });

    await test.step('Listeyi yenile ve EXPIRED / SENT durumlarını UI + DB üzerinde doğrula', async () => {
      await page.reload();
      await page.waitForLoadState('networkidle');
      await expect(page.locator('table tbody tr', { hasText: data.expired_estimate_number })).toContainText('EXPIRED');
      await expect(page.locator('table tbody tr', { hasText: data.valid_estimate_number })).toContainText('SENT');
      expect(queryDb('estimate', data.expired_estimate_id, 'person2').status).toBe('EXPIRED');
      expect(queryDb('estimate', data.valid_estimate_id, 'person2').status).toBe('SENT');
    });
  });

  /**
   * TC-CUS-037: Müşteri silindiğinde geçmiş faturaların korunması
   * Ön Koşul: 2 faturası (biri ödenmiş) olan müşteri
   * Adımlar: Müşteri UI üzerinden silinir
   * Beklenen: Geçmiş faturalar silinmemeli, müşteri soft-delete olmalı, raporlar bozulmamalıdır.
   */
  test('TC-CUS-037: Müşteri silindiğinde geçmiş faturaları ve ödemeleri korunmalı (soft delete) ve raporlar bozulmamalıdır', async ({ page }) => {
    const data = seedScenario('tc-cus-037', 'person2');

    await test.step('Ön koşul: Müşterinin 2 faturası ve 1 ödemesi olduğunu DB\'de doğrula', async () => {
      const before = queryDb('customer_integrity', data.customer_id, 'person2');
      expect(before.invoice_count).toBe(2);
      expect(before.payment_count).toBe(1);
    });

    await test.step('Admin girişi yap, müşteri profilinden "Delete" seç ve onayla', async () => {
      await loginAsAdmin(page);
      await page.goto(`/admin/customers/${data.customer_id}/view`);
      await page.waitForLoadState('networkidle');
      await headerActionMenu(page).click();
      await page.getByRole('menuitem', { name: /Delete/i }).click();
      await Promise.all([
        page.waitForURL('**/admin/customers', { timeout: 20000 }),
        confirmDialog(page),
      ]);
    });

    await test.step('Fatura listesinde geçmiş faturaların hâlâ görüntülendiğini kontrol et', async () => {
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
    });

    await test.step('DB bütünlük kontrolü: Faturalar ve ödeme korunmuş, müşteri soft-delete olmalıdır', async () => {
      const after = queryDb('customer_integrity', data.customer_id, 'person2');
      expect(
        after.invoice_count,
        `Müşteri silindiğinde geçmiş faturalar fiziksel olarak silindi (kalan fatura: ${after.invoice_count}, ödeme: ${after.payment_count}, müşteri soft-delete: ${after.customer_soft_deleted}). Customer::deleteCustomers() fatura/ödeme/teklifleri hard-delete ediyor (app/Models/Customer.php:132-176), modellerde SoftDeletes yok.`
      ).toBe(2);
      expect(after.payment_count).toBe(1);
      expect(after.customer_soft_deleted).toBe(true);
      for (const num of data.invoice_numbers) {
        await expect(page.locator('main')).toContainText(num);
      }
    });
  });

  /**
   * TC-CUS-038: Portal kabulü sonrası admin bildirimi
   * Ön Koşul: Portal kullanıcısı ve SENT teklif
   * Adımlar: Müşteri portaldan teklifi onaylar; admin paneli açılır
   * Beklenen: Admin panelinde (Dashboard) okunmamış bildirim düşmelidir.
   */
  test('TC-CUS-038: Müşteri portaldan teklifi kabul ettiğinde admin panelinde okunmamış bildirim oluşmalıdır', async ({ page, browser }) => {
    const data = seedScenario('tc-cus-038', 'person2');

    await test.step('Ön koşul: Bildirim tablosunun boş olduğunu doğrula', async () => {
      expect(queryDb('notifications', undefined, 'person2').admin_unread).toBe(0);
    });

    await test.step('Müşteri portalına giriş yap ve teklifi portal kabul uç noktası üzerinden kabul et', async () => {
      const portalContext = await browser.newContext();
      const portal = await portalContext.newPage();
      await loginToCustomerPortal(portal, data.company_slug, data.portal.email, data.portal.password);
      await portal.goto(`/${data.company_slug}/customer/estimates/${data.estimate_id}/view`);
      await portal.waitForLoadState('networkidle');
      // Accept butonu portalda render edilmediği için (bkz. TC-CUS-030) aynı uç nokta oturum çerezleriyle çağrılır.
      const status = await portal.evaluate(async ({ slug, id }) => {
        const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
        const res = await fetch(`/api/v1/${slug}/customer/estimate/${id}/status`, {
          method: 'POST',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf },
          credentials: 'same-origin',
          body: JSON.stringify({ status: 'ACCEPTED' }),
        });
        return res.status;
      }, { slug: data.company_slug, id: data.estimate_id });
      expect(status).toBe(200);
      expect(queryDb('estimate', data.estimate_id, 'person2').status).toBe('ACCEPTED');
      await portalContext.close();
    });

    await test.step('Admin girişi yap ve Dashboard\'u aç', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/dashboard');
      await page.waitForLoadState('networkidle');
    });

    await test.step('Bildirim kontrolü: Admin için okunmamış bildirim oluşmuş olmalıdır', async () => {
      const n = queryDb('notifications', undefined, 'person2');
      expect(
        n.admin_unread,
        `Portal kabulünden sonra admin için hiç bildirim oluşmadı (notifications tablosu: toplam=${n.total}, okunmamış=${n.unread}). AcceptEstimateController (app/Http/Controllers/V1/Customer/Estimate/AcceptEstimateController.php:21-35) yalnızca status günceller; Notification gönderimi ve admin arayüzünde bildirim alanı bulunmuyor.`
      ).toBeGreaterThan(0);
    });
  });

});
