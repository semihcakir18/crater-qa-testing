import { test, expect, Locator } from '@playwright/test';
import {
  loginAsAdmin,
  seedScenario,
  inputGroupByLabel,
  selectFromBaseMultiselect,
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

test.describe('KİŞİ 1 - UI & E2E Testleri (TC-INV-023 .. TC-INV-032)', () => {

  /**
   * TC-INV-023: Fatura ekranında dinamik satır ekleme/çıkarma
   * Girdi: "Add New Item" ve satır "Sil" (TrashIcon) butonları
   * Beklenen: Satır eklenmeli, silinen satır toplamdan düşmelidir.
   */
  test('TC-INV-023: Fatura ekranında dinamik satır ekleme ve silme toplamı anlık güncellemelidir', async ({ page }) => {
    seedScenario('tc-inv-023', 'person1');

    await test.step('Admin girişi yap ve Yeni Fatura oluşturma ekranına git', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices/create');
      await page.waitForLoadState('networkidle');
      await expect(page.locator('table.item-table')).toBeVisible();
    });

    await test.step('1. kalemi doldur (Miktar: 2, Fiyat: 100.00 -> 200.00)', async () => {
      const firstRow = page.locator('table.item-table > tbody > tr').nth(0);
      const qtyInput = firstRow.locator('input[type="number"]').first();
      await qtyInput.fill('2');
      await qtyInput.press('Tab');

      const priceInput = firstRow.locator('input').nth(2);
      await fillMoneyCrossPlatform(priceInput, '10000');
      await expect(firstRow).toContainText('200.00');
    });

    await test.step('"Add New Item" ile 2. satırı ekle (Miktar: 1, Fiyat: 150.00) ve ara toplamın 350.00 olduğunu doğrula', async () => {
      await page.locator('table.item-table + div', { hasText: 'Add New Item' }).click();
      const rows = page.locator('table.item-table > tbody > tr');
      await expect(rows).toHaveCount(2);

      const secondRow = rows.nth(1);
      const priceInput2 = secondRow.locator('input').nth(2);
      await fillMoneyCrossPlatform(priceInput2, '15000');
      await expect(secondRow).toContainText('150.00');

      const summaryCard = page.locator('.invoice-foot');
      await expect(summaryCard).toContainText('350.00');
    });

    await test.step('2. satırı çöp kutusu (Sil) ikonu ile kaldır ve ara toplamın 200.00 değerine düştüğünü doğrula', async () => {
      const secondRow = page.locator('table.item-table > tbody > tr').nth(1);
      await secondRow.locator('svg.cursor-pointer').last().click();

      await expect(page.locator('table.item-table > tbody > tr')).toHaveCount(1);
      const summaryCard = page.locator('.invoice-foot');
      await expect(summaryCard).toContainText('200.00');
      await expect(summaryCard).not.toContainText('350.00');
    });
  });

  /**
   * TC-INV-024: Reaktif ara toplam güncellemesi (Vue Reactivity)
   * Girdi: Miktar inputu değiştirilir
   * Beklenen: Sayfa yenilenmeden ara toplam anında güncellenmelidir.
   */
  test('TC-INV-024: Fatura kalem miktarı değiştiğinde sayfa yenilenmeden ara toplam ve genel toplam reaktif güncellenmelidir', async ({ page }) => {
    seedScenario('tc-inv-024', 'person1');

    await test.step('Yeni Fatura ekranını aç ve birim fiyatı 100.00 olarak gir', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices/create');
      await page.waitForLoadState('networkidle');

      const row = page.locator('table.item-table > tbody > tr').first();
      const priceInput = row.locator('input').nth(2);
      await fillMoneyCrossPlatform(priceInput, '10000');

      const summaryCard = page.locator('.invoice-foot');
      await expect(summaryCard).toContainText('100.00');
    });

    await test.step('Miktarı 1 değerinden 4 değerine çıkar ve sayfa yenilenmeden 400.00 olduğunu doğrula', async () => {
      let reloaded = false;
      page.on('load', () => { reloaded = true; });

      const row = page.locator('table.item-table > tbody > tr').first();
      const qtyInput = row.locator('input[type="number"]').first();
      await qtyInput.fill('4');
      await qtyInput.press('Tab');

      await expect(row).toContainText('400.00');
      const summaryCard = page.locator('.invoice-foot');
      await expect(summaryCard).toContainText('400.00');
      expect(reloaded).toBe(false);
    });
  });

  /**
   * TC-INV-025: İndirim türü seçimi ve dinamik arayüz senkronu
   * Girdi: İndirim tipi Yüzde (%) -> Sabit ($) değiştirilir
   * Beklenen: Giriş maskesi/sembolü ve toplam hesaplama dinamik değişmelidir.
   */
  test('TC-INV-025: İndirim tipi Yüzde (%) ile Sabit ($) arasında değiştirildiğinde sembol ve toplam anlık senkronize olmalıdır', async ({ page }) => {
    seedScenario('tc-inv-025', 'person1');

    await test.step('Yeni Fatura ekranında 1,000.00 tutarlı kalem gir', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices/create');
      await page.waitForLoadState('networkidle');

      const row = page.locator('table.item-table > tbody > tr').first();
      const priceInput = row.locator('input').nth(2);
      await fillMoneyCrossPlatform(priceInput, '100000'); // 1,000.00
      await expect(page.locator('.invoice-foot')).toContainText('1,000.00');
    });

    await test.step('İndirim tipini Percentage (%) seç, 10 gir ve toplamın 900.00 olduğunu doğrula', async () => {
      const discountGroup = page.locator('.invoice-foot div[role="group"]').first();
      const typeBtn = discountGroup.locator('button').first();
      await typeBtn.click();
      await page.getByRole('menuitem', { name: /Percentage/i }).click();
      await expect(typeBtn).toContainText('%');

      const discountInput = discountGroup.locator('input').first();
      await discountInput.fill('10');
      await discountInput.press('Tab');

      await expect(page.locator('.invoice-foot')).toContainText('900.00');
    });

    await test.step('İndirim tipini Fixed ($) olarak değiştir ve sembol ile toplamın (990.00) dinamik değiştiğini doğrula', async () => {
      const discountGroup = page.locator('.invoice-foot div[role="group"]').first();
      const typeBtn = discountGroup.locator('button').first();
      await typeBtn.click();
      await page.getByRole('menuitem', { name: /Fixed/i }).click();
      await expect(typeBtn).toContainText('$');

      await expect(page.locator('.invoice-foot')).toContainText('990.00');
    });
  });

  /**
   * TC-INV-026: Çoklu vergi seçimi dropdown ve döküm görünümü
   * Ön Koşul: tax_per_item = YES, iki vergi tanımlı (KDV %18, OTV %5)
   * Girdi: Fatura kalemi satırında birden fazla vergi seçilir
   * Beklenen: Kalem yanında ve alt özette vergi adları listelenmelidir.
   */
  test('TC-INV-026: Fatura kaleminde çoklu vergi (KDV %18 ve OTV %5) seçildiğinde kalem satırında ve alt özette listelenmelidir', async ({ page }) => {
    seedScenario('tc-inv-026', 'person1');

    await test.step('Yeni Fatura ekranını aç ve 1,000.00 tutarlı kalem gir', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices/create');
      await page.waitForLoadState('networkidle');

      const row = page.locator('table.item-table > tbody > tr').first();
      const priceInput = row.locator('input').nth(2);
      await fillMoneyCrossPlatform(priceInput, '100000');
      await expect(row).toContainText('1,000.00');
    });

    await test.step('Kalem vergi dropdownlarından 1. vergi olarak KDV (%18) ve 2. vergi olarak OTV (%5) seç', async () => {
      const row = page.locator('table.item-table > tbody > tr').first();
      const taxDropdowns = row.locator('div[tabindex]');

      // Select KDV from first tax multiselect (inside the tax sub-row)
      const firstTaxRow = row.locator('tr').nth(1).locator('> td').nth(1).locator('> div').nth(0);
      await selectFromBaseMultiselect(firstTaxRow, 'KDV');

      // Second tax dropdown appears automatically
      const secondTaxRow = row.locator('tr').nth(1).locator('> td').nth(1).locator('> div').nth(1);
      await secondTaxRow.waitFor({ state: 'visible', timeout: 10000 });
      await selectFromBaseMultiselect(secondTaxRow, 'OTV');

      // Verify tax names appear next to the item row
      await expect(row).toContainText('KDV');
      await expect(row).toContainText('OTV');
      await expect(taxDropdowns.first()).toBeVisible();
    });

    await test.step('Alt özet kutusunda KDV - 18% (180.00), OTV - 5% (50.00) ve genel toplamın (1,230.00) göründüğünü doğrula', async () => {
      const summaryCard = page.locator('.invoice-foot');
      await expect(summaryCard).toContainText(/KDV.*18%/i);
      await expect(summaryCard).toContainText(/OTV.*5%/i);
      await expect(summaryCard).toContainText('180.00');
      await expect(summaryCard).toContainText('50.00');
      await expect(summaryCard).toContainText('1,230.00');
    });
  });

  /**
   * TC-INV-027: Müşteri seçildiğinde bilgilerin otomatik dolması
   * Ön Koşul: Fatura adresi (Kadikoy, Istanbul, 34710) ve EUR (€) para birimli müşteri
   * Girdi: Müşteri dropdown'ından müşteri seçilir
   * Beklenen: Fatura adresi ve para birimi otomatik forma yansımalıdır.
   */
  test('TC-INV-027: Müşteri seçildiğinde fatura adresi (Bill to) ve müşteri para birimi (€) forma otomatik yansımalıdır', async ({ page }) => {
    const data = seedScenario('tc-inv-027', 'person1');

    await test.step('Yeni Fatura ekranını aç ve başlangıç para biriminin USD ($) olduğunu doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices/create');
      await page.waitForLoadState('networkidle');
      await expect(page.locator('.invoice-foot')).toContainText('$');
    });

    await test.step('Müşteri seçici popover üzerinden EUR para birimli ve fatura adresli müşteriyi seç', async () => {
      await page.getByText(/New Customer/i).click();
      const customerOption = page.locator('ul li', { hasText: data.customer_name }).first();
      await customerOption.waitFor({ state: 'visible', timeout: 10000 });
      await customerOption.click();
      await page.waitForLoadState('networkidle');
    });

    await test.step('Fatura adresi (Kadikoy, Istanbul, 34710) ve para birimi simgesinin (€) otomatik yansıdığını doğrula', async () => {
      await expect(page.locator('form')).toContainText(/Bill to/i);
      await expect(page.locator('form')).toContainText(data.expected_city);
      await expect(page.locator('form')).toContainText(data.expected_zip);
      await expect(page.locator('.invoice-foot')).toContainText('€');
    });
  });

  /**
   * TC-INV-028: Boş form gönderiminde Vuelidate hata gösterimi
   * Girdi: Zorunlu alanlar boş bırakılarak "Save Invoice" butonuna tıklanır
   * Beklenen: Zorunlu alanların altında kırmızı hata yazıları çıkmalıdır.
   */
  test('TC-INV-028: Boş fatura formu gönderildiğinde Vuelidate zorunlu alan hata mesajlarını kırmızı göstermelidir', async ({ page }) => {
    seedScenario('tc-inv-028', 'person1');

    await test.step('Yeni Fatura ekranına git, otomatik dolan Fatura Numarasını temizle ve müşteriyi boş bırak', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices/create');
      await page.waitForLoadState('networkidle');

      const invNumberGroup = inputGroupByLabel(page, 'Invoice Number');
      const invNumInput = invNumberGroup.locator('input').first();
      await expect(invNumInput).not.toHaveValue('');
      await invNumInput.fill('');
    });

    await test.step('"Save Invoice" butonuna tıkla ve kırmızı Vuelidate doğrulama hatalarını kontrol et', async () => {
      await page.getByRole('button', { name: /Save Invoice/i }).click();

      // Customer required red error message
      const customerError = page.locator('p.text-red-500', { hasText: /required/i }).first();
      await expect(customerError).toBeVisible();

      // Invoice Number required red error message
      const invNumberGroup = inputGroupByLabel(page, 'Invoice Number');
      const invNumberError = invNumberGroup.locator('span.block.text-red-500').first();
      await expect(invNumberError).toBeVisible();
      await expect(invNumberError).toContainText(/required/i);

      // Must stay on create page (did not submit)
      expect(page.url()).toContain('/admin/invoices/create');
    });
  });

  /**
   * TC-INV-029: Fatura listesinde anlık arama ve sıralama
   * Girdi: Fatura listesi ekranında filtre açılarak fatura numarası yazılır ve sütun sıralaması yapılır
   * Beklenen: Tablo sadece aranan faturayı anlık filtrelemelidir.
   */
  test('TC-INV-029: Fatura listesinde fatura numarası ile filtreleme yalnızca hedef faturayı göstermeli ve sıralama çalışmalıdır', async ({ page }) => {
    const data = seedScenario('tc-inv-029', 'person1');

    await test.step('Faturalar listesini aç ve 3 faturanın listelendiğini doğrula', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      await expect(page.locator('table tbody')).toContainText(data.target_number);
      await expect(page.locator('table tbody')).toContainText(data.other_number);
    });

    await test.step('Sütun başlığına (Total) tıklayarak sıralama etkileşimini doğrula', async () => {
      const totalHeader = page.locator('table thead th', { hasText: /Total/i }).first();
      await totalHeader.click();
      await page.waitForLoadState('networkidle');
      await expect(totalHeader).toContainText(/[↑↓]/);
    });

    await test.step('Filter panelini aç, hedef fatura numarasını yaz ve yalnızca aranan faturanın kaldığını doğrula', async () => {
      await page.getByRole('button', { name: /Filter/i }).click();
      const invNumFilterGroup = inputGroupByLabel(page, 'Invoice Number');
      const searchInput = invNumFilterGroup.locator('input').first();
      await searchInput.fill(data.target_number);

      // Wait for debouncedWatch (500ms) + API response
      await expect(page.locator('table tbody tr')).toHaveCount(1, { timeout: 10000 });
      await expect(page.locator('table tbody')).toContainText(data.target_number);
      await expect(page.locator('table tbody')).not.toContainText(data.other_number);
    });
  });

  /**
   * TC-INV-030: PDF İndir butonunun dosya indirmeyi tetiklemesi
   * Ön Koşul: Fatura detay sayfası (/admin/invoices/{id}/view)
   * Girdi: "Download PDF" butonuna tıklanır
   * Beklenen: Tarayıcı .pdf dosya indirmesini başlatmalıdır.
   */
  test('TC-INV-030: Fatura detay sayfasında "Download PDF" butonu bulunmalı ve tıklandığında .pdf indirmesi başlatmalıdır', async ({ page }) => {
    const data = seedScenario('tc-inv-030', 'person1');

    await test.step('Fatura detay sayfasına git ve aksiyon alanlarını incele', async () => {
      await loginAsAdmin(page);
      await page.goto(`/admin/invoices/${data.invoice_id}/view`);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('iframe')).toBeVisible();
    });

    await test.step('Sayfa üst aksiyonları ve üç nokta menüsünde "Download PDF" butonunu ara ve indirmeyi tetikle', async () => {
      // Open three-dots dropdown menu to inspect all available invoice actions
      const dropdownActivator = page.locator('button:has(svg)').last();
      await dropdownActivator.click();

      const downloadBtn = page
        .getByRole('button', { name: /Download PDF/i })
        .or(page.getByRole('menuitem', { name: /Download PDF/i }))
        .or(page.getByRole('link', { name: /Download PDF/i }));

      await expect(
        downloadBtn,
        'Invoice View page and InvoiceIndexDropdown have NO "Download PDF" button (only Copy PDF Url and inline iframe).'
      ).toBeVisible({ timeout: 5000 });

      const [download] = await Promise.all([
        page.waitForEvent('download', { timeout: 10000 }),
        downloadBtn.first().click(),
      ]);
      expect(download.suggestedFilename()).toMatch(/\.pdf$/i);
    });
  });

  /**
   * TC-INV-031: Tekrarlayan fatura frekans seçici etkileşimi
   * Ön Koşul: Tekrarlayan fatura oluşturma formu (/admin/recurring-invoices/create)
   * Girdi: Frekans: Monthly seçilir
   * Beklenen: Ayın günü seçici bileşeni aktifleşmelidir.
   */
  test('TC-INV-031: Tekrarlayan fatura formunda Monthly frekansı seçildiğinde ayın günü seçici bileşeni aktifleşmelidir', async ({ page }) => {
    seedScenario('tc-inv-031', 'person1');

    await test.step('Tekrarlayan Fatura oluşturma sayfasına git', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/recurring-invoices/create');
      await page.waitForLoadState('networkidle');
    });

    await test.step('Select Frequency alanından Monthly (On the first day of every month) seçeneğini seç', async () => {
      const freqGroup = inputGroupByLabel(page, 'Select Frequency');
      await selectFromBaseMultiselect(freqGroup, 'every month');
      await page.waitForLoadState('networkidle');
    });

    await test.step('Ayın günü seçici (Day of Month) bileşeninin görünür ve aktif olduğunu doğrula', async () => {
      const dayOfMonthPicker = page.locator(
        'label:has-text("Day of Month"), label:has-text("Day of month"), input[name*="day_of_month"], select[name*="day"]'
      );

      await expect(
        dayOfMonthPicker.first(),
        'RecurringInvoiceCreateBasicFields.vue has NO day-of-month selector when Monthly frequency ("0 0 1 * *") is chosen; it only shows a raw cron input for "Custom".'
      ).toBeVisible({ timeout: 5000 });
    });
  });

  /**
   * TC-INV-032: Mobil cihazlarda fatura tablosunun responsive uyumu
   * Ön Koşul: Mobil ekran çözünürlüğü (375px x 812px)
   * Girdi: Fatura listesi ekranı açılır
   * Beklenen: Yatay sayfa taşması olmamalı, responsive scroll konteyneri düzgün çalışmalıdır.
   */
  test('TC-INV-032: 375px mobil çözünürlükte fatura listesi sayfasında yatay taşma olmamalı ve tablo yatay kaydırmayı desteklemelidir', async ({ page }) => {
    const data = seedScenario('tc-inv-032', 'person1');

    await test.step('Viewport boyutunu 375x812 (mobil) olarak ayarla ve fatura listesini aç', async () => {
      await page.setViewportSize({ width: 375, height: 812 });
      await loginAsAdmin(page);
      await page.goto('/admin/invoices');
      await page.waitForLoadState('networkidle');
      await expect(page.locator('table tbody')).toContainText(data.target_number);
    });

    await test.step('Sayfa düzeyinde yatay taşma (overflow) olmadığını ve tablo kapsayıcısında overflow-x-auto bulunduğunu doğrula', async () => {
      const metrics = await page.evaluate(() => {
        const docScrollWidth = document.documentElement.scrollWidth;
        const viewportWidth = window.innerWidth;
        const table = document.querySelector('table');
        const scrollWrapper = table?.closest('.overflow-x-auto') as HTMLElement | null;
        return {
          docScrollWidth,
          viewportWidth,
          hasScrollWrapper: !!scrollWrapper,
          wrapperScrollWidth: scrollWrapper?.scrollWidth ?? 0,
          wrapperClientWidth: scrollWrapper?.clientWidth ?? 0,
        };
      });

      expect(metrics.hasScrollWrapper).toBe(true);
      expect(
        metrics.docScrollWidth,
        `Page horizontal overflow detected at 375px mobile width: documentElement.scrollWidth (${metrics.docScrollWidth}px) > viewportWidth (${metrics.viewportWidth}px).`
      ).toBeLessThanOrEqual(metrics.viewportWidth + 1);
    });
  });
});
