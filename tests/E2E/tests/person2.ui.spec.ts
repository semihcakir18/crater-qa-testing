import { test, expect, Page } from '@playwright/test';
import {
  loginAsAdmin,
  seedScenario,
  queryDb,
  inputGroupByLabel,
} from '../helpers/crater';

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

/** The "..." (HeadlessUI Menu) action button inside the page header of view pages. */
function headerActionMenu(page: Page) {
  return page.locator('main button[aria-haspopup="true"]').filter({ hasNotText: /[A-Za-z]/ }).first();
}

test.describe('KİŞİ 2 - UI & E2E Testleri (TC-CUS-023 .. TC-CUS-032)', () => {

  /**
   * TC-CUS-023: Müşteri formunda "Aynı adres" checkbox davranışı
   * Ön Koşul: Müşteri ekleme ekranı
   * Adımlar: Fatura adresi doldurulur, "Aynı adres" checkbox'ı işaretlenir, ardından fatura adresi değiştirilir
   * Beklenen: Teslimat adresi inputları kilitlenmeli / fatura adresiyle reaktif olarak otomatik kopyalanmalı.
   */
  test('TC-CUS-023: Müşteri formunda "Aynı adres" checkbox işaretlendiğinde teslimat adresi kilitlenmeli veya reaktif kopyalanmalıdır', async ({ page }) => {
    seedScenario('tc-cus-023', 'person2');

    await test.step('Admin girişi yap ve yeni müşteri formunu aç', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/customers/create');
      await page.waitForLoadState('networkidle');
      await page.locator('input[name="name"]').first().fill('Adres Senkron Musterisi');
    });

    await test.step('Fatura (Billing) adresini doldur', async () => {
      await page.locator('input[name="address_name"]').first().fill('Ahmet Yılmaz');
      await page.locator('input[name="billing.state"]').fill('Kadıköy');
      await page.locator('input[name="billing.city"]').fill('İstanbul');
      await page.locator('textarea[name="billing_street1"]').fill('Bağdat Cad. No:42');
    });

    let sameAsCheckboxCount = 0;
    await test.step('Teslimat adresi bölümünde "Aynı adres / Same as billing" checkbox\'ını ara', async () => {
      sameAsCheckboxCount = await page
        .getByRole('checkbox', { name: /same|aynı|billing/i })
        .or(page.locator('label', { hasText: /same as billing|aynı adres/i }).locator('input[type="checkbox"]'))
        .count();
    });

    await test.step('Crater\'ın sunduğu tek alternatif olan "Copy from Billing" butonuna tıkla ve kopyalamayı doğrula', async () => {
      await page.getByRole('button', { name: /Copy from Billing/i }).click();
      await expect(page.locator('input[name="shipping.city"]')).toHaveValue('İstanbul');
      await expect(page.locator('input[name="shipping.state"]')).toHaveValue('Kadıköy');
    });

    let shippingCityAfter = '';
    let shippingEditable = true;
    await test.step('Reaktivite kontrolü: Fatura şehrini "Ankara" yap ve teslimat adresinin senkron/kilitli olup olmadığını gözlemle', async () => {
      await page.locator('input[name="billing.city"]').fill('Ankara');
      await page.waitForTimeout(500);
      shippingCityAfter = await page.locator('input[name="shipping.city"]').inputValue();
      shippingEditable = await page.locator('input[name="shipping.city"]').isEditable();
    });

    await test.step('Gereksinim kontrolü: Checkbox mevcut olmalı ve teslimat adresi kilitli/senkron olmalıdır', async () => {
      expect(
        sameAsCheckboxCount,
        `Müşteri formunda "Aynı adres" checkbox'ı yok (resources/scripts/admin/views/customers/Create.vue:399-418 yalnızca tek seferlik "Copy from Billing" butonu sunuyor).`
      ).toBeGreaterThan(0);
      expect(
        shippingCityAfter === 'Ankara' || !shippingEditable,
        `Fatura şehri "Ankara" yapıldıktan sonra teslimat şehri "${shippingCityAfter}" kaldı ve input düzenlenebilir (editable=${shippingEditable}); kopyalama reaktif değil (resources/scripts/admin/stores/customer.js:42-47 copyAddress()).`
      ).toBe(true);
    });
  });

  /**
   * TC-CUS-024: Müşteri detay ekranında sekmeler arası geçiş
   * Ön Koşul: Faturası ve teklifi olan müşteri profili açık
   * Adımlar: "Faturalar", "Teklifler" sekmelerine tıklanır
   * Beklenen: İlgili alt tablolar sayfa yenilenmeden yüklenmelidir.
   */
  test('TC-CUS-024: Müşteri detay ekranında "Invoices" ve "Estimates" sekmeleri arasında sayfa yenilenmeden geçiş yapılabilmelidir', async ({ page }) => {
    const data = seedScenario('tc-cus-024', 'person2');

    await test.step('Admin girişi yap ve müşteri detay sayfasını aç', async () => {
      await loginAsAdmin(page);
      await page.goto(`/admin/customers/${data.customer_id}/view`);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).toContainText(data.customer_name);
      await expect(page.locator('main')).toContainText('1,200.00');
    });

    let invoiceTabs = 0;
    let estimateTabs = 0;
    await test.step('"Invoices" ve "Estimates" sekmelerini ara', async () => {
      invoiceTabs = await page.locator('main').getByRole('tab', { name: /Invoices|Faturalar/i }).count();
      estimateTabs = await page.locator('main').getByRole('tab', { name: /Estimates|Teklifler/i }).count();
    });

    await test.step('Gereksinim kontrolü: Sekmeler mevcut olmalı ve ilgili kayıtları (INV-000001 / EST-000001) listelemelidir', async () => {
      expect(
        invoiceTabs + estimateTabs,
        `Müşteri detay ekranında fatura/teklif sekmesi yok; sayfa yalnızca CustomerViewSidebar + CustomerChart (grafik ve temel bilgi) içeriyor (resources/scripts/admin/views/customers/View.vue:85-89). Müşterinin ${data.invoice_number} ve ${data.estimate_number} kayıtları bu ekranda listelenmiyor.`
      ).toBeGreaterThanOrEqual(2);

      await page.locator('main').getByRole('tab', { name: /Invoices|Faturalar/i }).click();
      await expect(page.locator('main')).toContainText(data.invoice_number);
      await page.locator('main').getByRole('tab', { name: /Estimates|Teklifler/i }).click();
      await expect(page.locator('main')).toContainText(data.estimate_number);
    });
  });

  /**
   * TC-CUS-025: Teklif oluşturma sihirbazı arayüz akışı
   * Ön Koşul: Teklif sayfası, kayıtlı müşteri ve ürün (Yazilim Danismanligi - 1,500.00)
   * Adımlar: Müşteri seçilir, ürün eklenir, miktar 2 yapılır
   * Beklenen: Tutar dinamik hesaplanmalı (3,000.00) ve form geçerli olup kaydedilmelidir.
   */
  test('TC-CUS-025: Teklif oluşturma akışında müşteri ve ürün seçimiyle tutar dinamik hesaplanmalı ve teklif kaydedilmelidir', async ({ page }) => {
    const data = seedScenario('tc-cus-025', 'person2');

    await test.step('Admin girişi yap ve yeni teklif ekranını aç', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/estimates/create');
      await page.waitForLoadState('networkidle');
    });

    await test.step('Müşteri seçici popover\'ından müşteriyi seç', async () => {
      await page.getByText('New Customer', { exact: false }).first().click();
      const option = page.locator('li', { hasText: data.customer_name }).first();
      await expect(option).toBeVisible();
      await Promise.all([
        page.waitForResponse((r) => new RegExp(`/api/v1/customers/${data.customer_id}$`).test(r.url()), { timeout: 15000 }),
        option.click(),
      ]);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).toContainText(data.customer_name);
    });

    await test.step('Ürün satırında "Yazilim Danismanligi" ürününü seç', async () => {
      const itemSelect = page.locator('table div[tabindex]').first();
      await itemSelect.click();
      const itemOption = page.locator('table ul li', { hasText: data.item_name }).first();
      await expect(itemOption).toBeVisible();
      await itemOption.click();
      await expect(page.locator('main')).toContainText('1,500.00');
    });

    await test.step('Miktarı 2 yap ve tutarın reaktif olarak 3,000.00 olduğunu doğrula', async () => {
      const qty = page.locator('table input[type="number"]').first();
      await qty.fill('2');
      await page.getByRole('heading', { name: 'New Estimate' }).click();
      await expect(page.locator('table').first()).toContainText('3,000.00');
      await expect(page.locator('main')).toContainText(/TOTAL AMOUNT[\s\S]*3,000\.00/i);
    });

    await test.step('Teklifi kaydet ve DB üzerinde toplam tutarı doğrula', async () => {
      const [saveResponse] = await Promise.all([
        page.waitForResponse((r) => r.request().method() === 'POST' && /\/api\/v1\/estimates$/.test(r.url()), { timeout: 20000 }),
        page.getByRole('button', { name: /Save Estimate/i }).click(),
      ]);
      expect(saveResponse.ok(), await saveResponse.text()).toBe(true);
      await page.waitForURL('**/admin/estimates/*/view', { timeout: 20000 });
      const estimateId = page.url().match(/estimates\/(\d+)\/view/)![1];
      const est = queryDb('estimate', estimateId, 'person2');
      expect(est.total).toBe(300000);
      expect(est.items[0].name).toBe(data.item_name);
      expect(Number(est.items[0].quantity)).toBe(2);
    });
  });

  /**
   * TC-CUS-026: Teklif önizleme modalı açılması
   * Ön Koşul: Teklif listesi ekranı (SENT teklif)
   * Adımlar: Liste satırı aksiyon menüsünden "Önizle" (Preview) tıklanır
   * Beklenen: Modal içinde şablon PDF önizlemesi (kalemler ve tutarlar) görüntülenmelidir.
   */
  test('TC-CUS-026: Teklif listesinden önizleme modalı açılmalı ve modal içinde teklif PDF şablonu görüntülenmelidir', async ({ page }) => {
    const data = seedScenario('tc-cus-026', 'person2');

    await test.step('Admin girişi yap ve teklif listesini aç', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/estimates');
      await expect(page.locator('table tbody')).toContainText(data.estimate_number);
    });

    let previewMenuItems = 0;
    await test.step('Satır aksiyon menüsünü aç ve doğrudan "Preview / Önizle" öğesini ara', async () => {
      const row = page.locator('table tbody tr', { hasText: data.estimate_number });
      await row.locator('button[aria-haspopup="true"]').click();
      await expect(page.getByRole('menuitem').first()).toBeVisible();
      previewMenuItems = await page.getByRole('menuitem', { name: /Preview|Önizle/i }).count();
    });

    await test.step('Listede önizleme sunan tek modal yolu olan "Resend Estimate" modalını aç ve "Preview" tıkla', async () => {
      await page.getByRole('menuitem', { name: /Send Estimate|Resend Estimate/i }).click();
      const dialog = page.getByRole('dialog');
      await expect(dialog).toBeVisible();
      await expect(dialog.getByRole('textbox').nth(1)).toHaveValue('onizleme@musteri.test');
      await page.waitForLoadState('networkidle');
      const [previewResponse] = await Promise.all([
        page.waitForResponse((r) => r.url().includes('/send/preview'), { timeout: 15000 }),
        dialog.getByRole('button', { name: /Preview/i }).click(),
      ]);
      expect(previewResponse.status()).toBe(200);
      await expect(dialog.locator('iframe')).toBeVisible({ timeout: 15000 });
    });

    await test.step('Gereksinim kontrolü: Modal içindeki önizleme teklif PDF şablonunu (kalemler + tutar) göstermelidir', async () => {
      const frameText = await page.getByRole('dialog').frameLocator('iframe').locator('body').innerText();
      const showsPdfTemplate = frameText.includes('Kurulum Hizmeti') && frameText.includes('Egitim Paketi');
      expect(
        previewMenuItems > 0 || showsPdfTemplate,
        `Teklif listesinde "Preview" aksiyonu yok (resources/scripts/admin/components/dropdowns/EstimateIndexDropdown.vue:2-147) ve Send modalındaki "Preview" PDF şablonunu değil yalnızca e-posta gövdesini (emails.send.estimate) gösteriyor; kalemler (Kurulum Hizmeti, Egitim Paketi) önizlemede yer almıyor. Önizleme metni: "${frameText.replace(/\s+/g, ' ').slice(0, 160)}"`
      ).toBe(true);
    });
  });

  /**
   * TC-CUS-027: "Faturaya Dönüştür" butonunda onay modalı
   * Ön Koşul: Teklif detay ekranı (SENT teklif)
   * Adımlar: "Convert to Invoice" tıklanır
   * Beklenen: Kullanıcıya onay penceresi ("Emin misiniz?") çıkmalıdır; iptalde fatura oluşmamalıdır.
   */
  test('TC-CUS-027: Teklif detayında "Convert to Invoice" tıklandığında "Are you sure?" onay modalı çıkmalıdır', async ({ page }) => {
    const data = seedScenario('tc-cus-027', 'person2');

    await test.step('Admin girişi yap ve teklif detay sayfasını aç', async () => {
      await loginAsAdmin(page);
      await page.goto(`/admin/estimates/${data.estimate_id}/view`);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).toContainText(data.estimate_number);
    });

    await test.step('Üç nokta menüsünden "Convert to Invoice" seç', async () => {
      await headerActionMenu(page).click();
      await page.getByRole('menuitem', { name: /Convert to Invoice/i }).click();
    });

    await test.step('Onay modalının başlığını ve mesajını doğrula', async () => {
      const dialog = page.getByRole('dialog');
      await expect(dialog).toBeVisible();
      await expect(dialog).toContainText('Are you sure?');
      await expect(dialog).toContainText('This estimate will be used to create a new Invoice.');
      await expect(dialog.getByRole('button', { name: /^Ok$/i })).toBeVisible();
      await expect(dialog.getByRole('button', { name: /^Cancel$/i })).toBeVisible();
    });

    await test.step('"Cancel" ile iptal et ve fatura oluşmadığını doğrula', async () => {
      await page.getByRole('dialog').getByRole('button', { name: /^Cancel$/i }).click();
      await expect(page.getByRole('dialog')).toBeHidden();
      expect(queryDb('invoice_count', undefined, 'person2').count).toBe(0);
    });
  });

  /**
   * TC-CUS-028: Müşteri arama alanında Debounce optimizasyonu
   * Ön Koşul: Müşteri listesi (4 müşteri, 2'si "Test" içeriyor)
   * Adımlar: Filtre panelinde Display Name alanına hızlıca "Test" yazılır
   * Beklenen: Her harfte değil, yazma bitince tek API isteği gitmelidir.
   */
  test('TC-CUS-028: Müşteri aramasında hızlı "Test" yazımı her harf için değil yalnızca tek API isteği üretmelidir (debounce)', async ({ page }) => {
    const data = seedScenario('tc-cus-028', 'person2');
    const searchRequests: string[] = [];

    await test.step('Admin girişi yap, müşteri listesini aç ve filtre panelini göster', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/customers');
      await expect(page.locator('table tbody')).toContainText('Delta Holding');
      await page.getByRole('button', { name: /Filter/i }).click();
      await expect(inputGroupByLabel(page, 'Display Name').locator('input')).toBeVisible();
    });

    await test.step('API isteklerini dinlemeye başla ve "Test" kelimesini harf harf hızlıca yaz', async () => {
      page.on('request', (req) => {
        const url = req.url();
        if (url.includes('/api/v1/customers?') && /display_name=[^&]+/.test(url)) {
          searchRequests.push(url);
        }
      });
      await inputGroupByLabel(page, 'Display Name').locator('input').pressSequentially(data.search_term, { delay: 60 });
      await page.waitForTimeout(1500);
      await page.waitForLoadState('networkidle');
    });

    await test.step('Tek API isteği gittiğini ve tablonun yalnızca 2 "Test" müşterisini gösterdiğini doğrula', async () => {
      expect(searchRequests.length, `Gönderilen arama istekleri: ${searchRequests.join(' | ')}`).toBe(1);
      expect(decodeURIComponent(searchRequests[0])).toContain('display_name=Test');
      await expect(page.locator('table tbody tr')).toHaveCount(data.expected_matches);
      await expect(page.locator('table tbody')).not.toContainText('Delta Holding');
    });
  });

  /**
   * TC-CUS-029: Müşteri portalı: Yalnızca kendi kayıtlarını görme
   * Ön Koşul: Portal kullanıcısı "Ali" (2 fatura) ve başka müşteri "Veli" (2 fatura)
   * Adımlar: Portal faturalar sekmesi açılır; ayrıca portalın kendi API'si filtre parametresiyle sorgulanır
   * Beklenen: Başka müşterilerin faturaları asla listelenmemelidir.
   */
  test('TC-CUS-029: Müşteri portalında yalnızca oturum sahibi müşterinin faturaları listelenmeli, başka müşterinin faturaları asla görünmemelidir', async ({ page }, testInfo) => {
    const data = seedScenario('tc-cus-029', 'person2');

    await test.step('Portal kullanıcısı (Ali) ile müşteri portalına giriş yap', async () => {
      await loginToCustomerPortal(page, data.company_slug, data.portal.email, data.portal.password);
    });

    await test.step('Portal "Invoices" sekmesinde yalnızca kendi faturalarının listelendiğini doğrula', async () => {
      await page.goto(`/${data.company_slug}/customer/invoices`);
      const tbody = page.locator('table tbody');
      for (const own of data.own_invoices) {
        await expect(tbody).toContainText(own);
      }
      for (const foreign of data.foreign_invoices) {
        await expect(tbody).not.toContainText(foreign);
      }
    });

    let leakedNumbers: string[] = [];
    await test.step('Güvenlik sondası: Portalın fatura listesi API\'sini "invoice_id" filtresiyle çağır', async () => {
      const result = await page.evaluate(async ({ slug, id }) => {
        const res = await fetch(`/api/v1/${slug}/customer/invoices?invoice_id=${id}&limit=all`, {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        return { status: res.status, body: await res.json() };
      }, { slug: data.company_slug, id: data.foreign_invoice_id });

      await testInfo.attach('portal-invoices-invoice_id-response.json', {
        body: JSON.stringify(result, null, 2),
        contentType: 'application/json',
      });
      expect(result.status).toBe(200);
      const numbers: string[] = (result.body.data || []).map((i: any) => i.invoice_number);
      leakedNumbers = numbers.filter((n) => data.foreign_invoices.includes(n));
    });

    await test.step('Gereksinim kontrolü: Yanıtta başka müşteriye ait hiçbir fatura bulunmamalıdır', async () => {
      expect(
        leakedNumbers,
        `Veri sızıntısı: Portal API'si başka müşterinin faturalarını döndürdü (${leakedNumbers.join(', ')}) - app/Http/Controllers/V1/Customer/Invoice/InvoicesController.php:23-28.`
      ).toEqual([]);
    });
  });

  /**
   * TC-CUS-030: Müşteri portalı: Teklif kabul etme / reddetme
   * Ön Koşul: Portalda açık (SENT) teklif
   * Adımlar: Teklif açılır ve "Kabul Et" (Accept Estimate) butonuna basılır
   * Beklenen: Teklif durumu ekranda anında ACCEPTED olmalıdır.
   */
  test('TC-CUS-030: Müşteri portalında açık teklif "Accept Estimate" ile kabul edildiğinde durum anında ACCEPTED olmalıdır', async ({ page }) => {
    const data = seedScenario('tc-cus-030', 'person2');

    await test.step('Portal kullanıcısı ile giriş yap ve teklifin SENT olarak listelendiğini doğrula', async () => {
      await loginToCustomerPortal(page, data.company_slug, data.portal.email, data.portal.password);
      await page.goto(`/${data.company_slug}/customer/estimates`);
      const row = page.locator('table tbody tr', { hasText: data.estimate_number });
      await expect(row).toContainText('SENT');
    });

    await test.step('Teklif detay ekranını aç', async () => {
      await page.goto(`/${data.company_slug}/customer/estimates/${data.estimate_id}/view`);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).toContainText(data.estimate_number);
    });

    await test.step('"Accept Estimate" butonuna bas, onayla ve durumun ACCEPTED olduğunu doğrula', async () => {
      const acceptBtn = page.getByRole('button', { name: /Accept Estimate/i });
      await expect(
        acceptBtn,
        `Portal teklif ekranında "Accept Estimate" butonu görünmüyor: buton yalnızca status === 'DRAFT' iken render ediliyor (resources/scripts/customer/views/estimates/View.vue:6-21) ancak portal API'si DRAFT teklifleri hiç döndürmüyor (app/Http/Controllers/V1/Customer/Estimate/EstimatesController.php:29). Müşteri SENT teklifi kabul/ret edemiyor.`
      ).toBeVisible({ timeout: 8000 });
      await acceptBtn.click();
      await page.getByRole('dialog').getByRole('button', { name: /^Ok$/i }).click();
      await expect(page.locator('table tbody tr', { hasText: data.estimate_number })).toContainText('ACCEPTED');
      expect(queryDb('estimate', data.estimate_id, 'person2').status).toBe('ACCEPTED');
    });
  });

  /**
   * TC-CUS-031: Silme işleminde tehlike uyarısı (Delete modal)
   * Ön Koşul: Müşteri profil sayfası
   * Adımlar: "Müşteriyi Sil" (Delete) tıklanır
   * Beklenen: Kırmızı renkli kritik uyarı modalı gösterilmeli; iptalde müşteri silinmemelidir.
   */
  test('TC-CUS-031: Müşteri profilinde "Delete" tıklandığında kırmızı renkli kritik uyarı modalı gösterilmelidir', async ({ page }) => {
    const data = seedScenario('tc-cus-031', 'person2');

    await test.step('Admin girişi yap ve müşteri profil sayfasını aç', async () => {
      await loginAsAdmin(page);
      await page.goto(`/admin/customers/${data.customer_id}/view`);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).toContainText(data.customer_name);
    });

    await test.step('Üç nokta menüsünden "Delete" seç', async () => {
      await headerActionMenu(page).click();
      await page.getByRole('menuitem', { name: /Delete/i }).click();
    });

    await test.step('Modalın kırmızı (danger) tehlike stilini ve kalıcı silme uyarısını doğrula', async () => {
      const dialog = page.getByRole('dialog');
      await expect(dialog).toBeVisible();
      await expect(dialog).toContainText('Are you sure?');
      await expect(dialog).toContainText('You will not be able to recover this customer');
      await expect(dialog.locator('.bg-red-100').first()).toBeVisible();
      await expect(dialog.locator('svg.text-red-600').first()).toBeVisible();
      const okBtn = dialog.getByRole('button', { name: /^Ok$/i });
      await expect(okBtn).toHaveClass(/bg-red-600/);
    });

    await test.step('"Cancel" ile iptal et ve müşterinin silinmediğini doğrula', async () => {
      await page.getByRole('dialog').getByRole('button', { name: /^Cancel$/i }).click();
      await expect(page.getByRole('dialog')).toBeHidden();
      expect(queryDb('customer', data.customer_id, 'person2')).not.toBeNull();
    });
  });

  /**
   * TC-CUS-032: Telefon ve vergi no alanlarında giriş maskesi
   * Ön Koşul: Müşteri formu
   * Adımlar: Telefon alanına rakamlar (5550000000) tuşlanır
   * Beklenen: (555) 000-0000 format maskesi otomatik uygulanmalıdır.
   */
  test('TC-CUS-032: Müşteri formu telefon alanına rakamlar yazıldığında (555) 000-0000 maskesi otomatik uygulanmalıdır', async ({ page }) => {
    seedScenario('tc-cus-032', 'person2');

    await test.step('Admin girişi yap ve yeni müşteri formunu aç', async () => {
      await loginAsAdmin(page);
      await page.goto('/admin/customers/create');
      await page.waitForLoadState('networkidle');
    });

    let phoneValue = '';
    let billingPhoneValue = '';
    await test.step('Ana telefon ve fatura adresi telefon alanlarına 5550000000 rakamlarını tuşla', async () => {
      const phone = page.locator('input[name="phone"]').first();
      await phone.click();
      await phone.pressSequentially('5550000000', { delay: 40 });
      phoneValue = await phone.inputValue();

      const billingPhone = page.locator('input[name="phone"]').nth(1);
      await billingPhone.click();
      await billingPhone.pressSequentially('5550000000', { delay: 40 });
      billingPhoneValue = await billingPhone.inputValue();
    });

    await test.step('Gereksinim kontrolü: Alanlar (555) 000-0000 formatında maskelenmiş olmalıdır', async () => {
      expect(
        phoneValue,
        `Telefon alanında giriş maskesi yok: değer "${phoneValue}" olarak kaldı (resources/scripts/admin/views/customers/Create.vue:89-99 sade BaseInput, v-maska / mask direktifi yok).`
      ).toBe('(555) 000-0000');
      expect(billingPhoneValue).toBe('(555) 000-0000');
    });
  });

});
