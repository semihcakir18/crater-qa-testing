import { test, expect, Locator } from '@playwright/test';
import {
  loginAsAdmin,
  seedScenario,
  queryDb,
  inputGroupByLabel,
} from '../helpers/crater';

/**
 * Cross-platform (macOS + Windows + Linux) money input helper for Crater's v-money3 BaseMoney component.
 */
async function fillMoneyCrossPlatform(amountInput: Locator, centsDigits: string) {
  await amountInput.waitFor({ state: 'visible' });
  await amountInput.click();
  await amountInput.press('ControlOrMeta+A');
  await amountInput.press('Backspace');
  await amountInput.type(centsDigits, { delay: 30 });
  await amountInput.press('Tab');
}

test.describe('KİŞİ 1 - Sistem & İş Mantığı (Lifecycle) Testleri (TC-INV-033 .. TC-INV-038)', () => {

  /**
   * TC-INV-033: Fatura Durum Makinesi (State Machine) akışı
   * Ön Koşul: Taslak (DRAFT) fatura
   * Adımlar: DRAFT -> SENT (Send Invoice modal) -> VIEWED (müşteri bağlantısı)
   * Beklenen: Her adımda faturanın durum alanı sırayla güncellenmelidir.
   */
  test('TC-INV-033: Fatura yaşam döngüsü DRAFT -> SENT -> VIEWED adımlarını UI ve DB üzerinde eksiksiz tamamlamalıdır', async ({ page }) => {
    const data = seedScenario('tc-inv-033', 'person1');

    await test.step('Adım 1 (DRAFT): Admin girişi yap ve faturanın başlangıçta DRAFT olduğunu UI + DB üzerinde doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');

      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText('DRAFT');

      const invDraft = queryDb('invoice', data.invoice_id, 'person1');
      expect(invDraft.status).toBe('DRAFT');
    });

    await test.step('Adım 2 (SENT): Fatura detayından "Send Invoice" modalını kullanarak faturayı gönder ve SENT durumunu doğrula', async () => {
      await page.goto(`/admin/invoices/${data.invoice_id}/view`);
      await page.waitForLoadState('networkidle');

      await page.getByRole('button', { name: /Send Invoice/i }).click();
      // Step 2a: Fill From address if empty, then click Preview
      const fromInput = inputGroupByLabel(page, 'From').locator('input').first();
      if ((await fromInput.inputValue()).trim() === '') {
        await fromInput.fill('admin@craterapp.com');
      }

      await page.getByRole('button', { name: /Preview/i }).click();
      const sendBtn = page.getByRole('button', { name: /^Send$/i });
      await sendBtn.waitFor({ state: 'visible', timeout: 15000 });
      await sendBtn.click();
      await page.waitForLoadState('networkidle');

      // Wait for status to update in DB and UI
      await expect.poll(() => queryDb('invoice', data.invoice_id, 'person1').status, { timeout: 15000 }).toBe('SENT');

      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText('SENT');
    });

    await test.step('Adım 3 (VIEWED): Müşteriye giden e-posta bağlantı tokenı ile faturayı görüntüle ve VIEWED geçişini doğrula', async () => {
      const emailLog = queryDb('latest_email_log', data.invoice_id, 'person1');
      expect(emailLog).not.toBeNull();
      expect(emailLog.token).toBeTruthy();

      // Simulate customer opening the emailed invoice view link
      await page.goto(`/customer/invoices/view/${emailLog.token}`);
      await page.waitForLoadState('networkidle');

      const invViewed = queryDb('invoice', data.invoice_id, 'person1');
      expect(invViewed.status).toBe('VIEWED');
      expect(invViewed.viewed).toBe(true);

      // Verify VIEWED badge in Admin Invoices list
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText('VIEWED');
    });
  });

  /**
   * TC-INV-034: Günü geçen faturanın OVERDUE durumuna geçişi
   * Ön Koşul: Vadesi dünün tarihi olan SENT / UNPAID fatura
   * Adımlar: Sistem kontrol rutini (php artisan check:invoices:status) çalıştırılır
   * Beklenen: Fatura durumu UNPAID yerine OVERDUE olarak işaretlenmelidir.
   */
  test('TC-INV-034: Vadesi geçmiş fatura sistem kontrol rutini sonrası OVERDUE olarak işaretlenmelidir', async ({ page }) => {
    const data = seedScenario('tc-inv-034', 'person1');

    await test.step('Başlangıçta vadesi geçmiş faturanın UNPAID olduğunu ve Overdue rozetinin olmadığını doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');

      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText('UNPAID');
      await expect(row).not.toContainText(/Overdue/i);
      expect(queryDb('invoice', data.invoice_id, 'person1').overdue).toBe(false);
    });

    await test.step('Sistem vade kontrol komutunu (check:invoices:status) çalıştır', async () => {
      const cmdResult = queryDb('run_check_overdue', undefined, 'person1');
      expect(cmdResult.exit_code).toBe(0);
      expect(cmdResult.output).toContain(data.invoice_number);
    });

    await test.step('Fatura listesini yenile ve faturanın DB + UI üzerinde OVERDUE olarak işaretlendiğini doğrula', async () => {
      const invAfter = queryDb('invoice', data.invoice_id, 'person1');
      expect(invAfter.overdue).toBe(true);

      await page.reload();
      await page.waitForLoadState('networkidle');
      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText(/Overdue/i);
    });
  });

  /**
   * TC-INV-035: Kısmi ödeme alındığında PARTIALLY_PAID geçişi
   * Ön Koşul: 1,000.00 SENT (UNPAID) fatura
   * Adımlar: 400.00 tahsilat işlenir
   * Beklenen: Fatura durumu PARTIALLY_PAID, kalan bakiye 600.00 olmalıdır.
   */
  test('TC-INV-035: 1,000.00 tutarlı SENT faturaya 400.00 kısmi ödeme alındığında PARTIALLY_PAID ve kalan bakiye 600.00 olmalıdır', async ({ page }) => {
    const data = seedScenario('tc-inv-035', 'person1');

    await test.step('Admin girişi yap ve faturanın başlangıçta UNPAID (1,000.00) olduğunu doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText('UNPAID');
      await expect(row).toContainText('1,000.00');
    });

    await test.step('Fatura detayından Record Payment ile 400.00 kısmi tahsilat kaydet', async () => {
      await page.goto(`/admin/invoices/${data.invoice_id}/view`);
      await page.waitForLoadState('networkidle');
      await page.getByRole('button', { name: /Record Payment/i }).click();
      await page.waitForLoadState('networkidle');

      const amountInput = inputGroupByLabel(page, 'Amount').locator('input').first();
      await expect(amountInput).toHaveValue(/1,000\.00/);
      await fillMoneyCrossPlatform(amountInput, '40000');

      await Promise.all([
        page.waitForURL('**/admin/payments/*/view', { timeout: 20000 }),
        page.getByRole('button', { name: /Save Payment/i }).click(),
      ]);
    });

    await test.step('Fatura listesi ve DB üzerinde durumun PARTIALLY_PAID ve kalan bakiyenin 600.00 olduğunu doğrula', async () => {
      const invAfter = queryDb('invoice', data.invoice_id, 'person1');
      expect(invAfter.paid_status).toBe('PARTIALLY_PAID');
      expect(invAfter.due_amount).toBe(60000);

      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText(/PARTIALLY[_ ]PAID/i);
      await expect(row).toContainText('600.00');
    });
  });

  /**
   * TC-INV-036: Kalan bakiye kapandığında PAID durumuna geçiş
   * Ön Koşul: 600.00 kalan borçlu (PARTIALLY_PAID) fatura
   * Adımlar: 600.00 tahsilat işlenir
   * Beklenen: Fatura durumu otomatik PAID (COMPLETED) ve kalan bakiye 0.00 olmalıdır.
   */
  test('TC-INV-036: 600.00 kalan borçlu faturaya 600.00 kapanış tahsilatı işlendiğinde durum otomatik PAID olmalıdır', async ({ page }) => {
    const data = seedScenario('tc-inv-036', 'person1');

    await test.step('Admin girişi yap ve faturanın PARTIALLY_PAID (kalan 600.00) olduğunu doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText(/PARTIALLY[_ ]PAID/i);
      await expect(row).toContainText('600.00');
    });

    await test.step('Fatura detayından Record Payment ile kalan 600.00 bakiyeyi tahsil et', async () => {
      await page.goto(`/admin/invoices/${data.invoice_id}/view`);
      await page.waitForLoadState('networkidle');
      await page.getByRole('button', { name: /Record Payment/i }).click();
      await page.waitForLoadState('networkidle');

      const amountInput = inputGroupByLabel(page, 'Amount').locator('input').first();
      await expect(amountInput).toHaveValue(/600\.00/);

      await Promise.all([
        page.waitForURL('**/admin/payments/*/view', { timeout: 20000 }),
        page.getByRole('button', { name: /Save Payment/i }).click(),
      ]);
    });

    await test.step('Fatura listesi ve DB üzerinde PAID (COMPLETED) ve 0.00 kalan bakiye durumunu doğrula', async () => {
      const invAfter = queryDb('invoice', data.invoice_id, 'person1');
      expect(invAfter.paid_status).toBe('PAID');
      expect(invAfter.status).toBe('COMPLETED');
      expect(invAfter.due_amount).toBe(0);

      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      const row = page.locator('table tbody tr', { hasText: data.invoice_number });
      await expect(row).toContainText('COMPLETED');
      await expect(row).toContainText('PAID');
      await expect(row).toContainText('0.00');
    });
  });

  /**
   * TC-INV-037: Tekrarlayan fatura cron motoru çalıştırma testi
   * Ön Koşul: Vakti gelen ACTIVE tekrarlayan fatura şablonu
   * Adımlar: php artisan recurring:check komutu çalıştırılır
   * Beklenen: Şablondan yeni bir fatura oluşturulup DB'ye yazılmalı ve fatura listesinde görünmelidir.
   */
  test('TC-INV-037: php artisan recurring:check komutu vakti gelen tekrarlayan faturadan yeni fatura üretmelidir', async ({ page }) => {
    const data = seedScenario('tc-inv-037', 'person1');

    await test.step('Admin girişi yap ve aktif tekrarlayan fatura şablonunun listede olduğunu doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/recurring-invoices');
      await page.waitForLoadState('networkidle');
      await expect(page.locator('table tbody')).toContainText(data.customer_name);
      await expect(page.locator('table tbody')).toContainText('ACTIVE');
    });

    await test.step('Gereksinimde tanımlı `php artisan recurring:check` komutunu çalıştır ve yeni fatura üretimini doğrula', async () => {
      const cmdResult = queryDb('run_recurring_check', undefined, 'person1');

      expect(
        cmdResult.exit_code,
        `Command "php artisan recurring:check" failed: ${cmdResult.error || cmdResult.output}. Crater has NO recurring:check Artisan command (it only uses an inline closure inside Kernel::schedule()).`
      ).toBe(0);

      const genState = queryDb('recurring_generated_count', data.recurring_invoice_id, 'person1');
      expect(genState.generated_count).toBeGreaterThanOrEqual(1);

      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      await expect(page.locator('table tbody')).toContainText(data.customer_name);
    });
  });

  /**
   * TC-INV-038: PDF render çıktısında görsel ve matematiksel uyum
   * Ön Koşul: Çok kalemli, %10 iskontolu, %18 KDV'li fatura (Subtotal 600.00, Discount 60.00, Tax 97.20, Total 637.20)
   * Adımlar: DomPDF render servisi (/invoices/pdf/{hash}) ve HTML şablon çıktısı (?preview=1) doğrulanır
   * Beklenen: PDF içeriğindeki tutarlar UI ve DB ile birebir uyuşmalıdır.
   */
  test('TC-INV-038: DomPDF çıktısı ve şablon render tutarları çok kalemli vergili faturada UI ve DB ile birebir uyuşmalıdır', async ({ page }) => {
    const data = seedScenario('tc-inv-038', 'person1');

    await test.step('Admin girişi yap ve fatura detay sayfasında PDF iframe ile DB verilerini doğrula', async () => {
      await loginAsAdmin(page);
      const dbInv = queryDb('invoice', data.invoice_id, 'person1');
      expect(dbInv.sub_total).toBe(60000);
      expect(dbInv.discount_val).toBe(6000);
      expect(dbInv.tax).toBe(9720);
      expect(dbInv.total).toBe(63720);

      await page.goto(`/admin/invoices/${data.invoice_id}/view`);
      await page.waitForLoadState('networkidle');
      const iframe = page.locator('iframe');
      await expect(iframe).toBeVisible();
      await expect(iframe).toHaveAttribute('src', `/invoices/pdf/${data.unique_hash}`);
    });

    await test.step('PDF şablon önizlemesini (?preview=1) aç ve tüm kalem, indirim, vergi ve toplam tutarlarının DB ile birebir uyuştuğunu doğrula', async () => {
      await page.goto(`/invoices/pdf/${data.unique_hash}?preview=1`);
      await page.waitForLoadState('networkidle');

      const body = page.locator('body');
      await expect(body).toContainText(data.invoice_number);
      await expect(body).toContainText('Guvenlik Denetimi');
      await expect(body).toContainText('Performans Testi');
      await expect(body).toContainText('$300.00'); // Item 1 & Item 2 line totals
      await expect(body).toContainText('$600.00'); // Subtotal
      await expect(body).toContainText('10%');     // Discount %
      await expect(body).toContainText('$60.00');  // Discount amount
      await expect(body).toContainText('KDV (18%)');
      await expect(body).toContainText('$97.20');  // Tax amount
      await expect(body).toContainText('$637.20'); // Grand total
    });

    await test.step('DomPDF ikili çıktısının (%PDF-) geçerli PDF başlığı ile üretildiğini doğrula', async () => {
      const pdfRes = await page.request.get(`/invoices/pdf/${data.unique_hash}`);
      expect(pdfRes.status()).toBe(200);
      expect(pdfRes.headers()['content-type']).toContain('application/pdf');
      const bodyBuffer = await pdfRes.body();
      const header = bodyBuffer.slice(0, 5).toString('utf8');
      expect(
        header,
        `GeneratesPdfTrait.php:29 wraps $pdf->stream() (a Symfony Response object) inside response()->make(), prepending raw "HTTP/1.0 200 OK..." text before "%PDF-" and corrupting the PDF stream (first 5 bytes: "${header}").`
      ).toBe('%PDF-');
      expect(bodyBuffer.length).toBeGreaterThan(1000);
    });
  });
});
