<?php
/**
 * Deterministic SQLite Database Seeder for Playwright UI & System Tests (Person 1)
 * Usage: php seed-person1.php <scenario>
 * Outputs JSON metadata (IDs, numbers, credentials) to stdout.
 */

require __DIR__ . '/../../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Carbon\Carbon;
use Crater\Models\Address;
use Crater\Models\CompanySetting;
use Crater\Models\Country;
use Crater\Models\Currency;
use Crater\Models\Customer;
use Crater\Models\Invoice;
use Crater\Models\Item;
use Crater\Models\PaymentMethod;
use Crater\Models\RecurringInvoice;
use Crater\Models\TaxType;
use Crater\Models\User;
use Illuminate\Support\Facades\Artisan;
use Silber\Bouncer\BouncerFacade;
use Vinkla\Hashids\Facades\Hashids;

$scenario = $argv[1] ?? 'base';

// Clear laravel.log for clean inspection
$logPath = storage_path('logs/laravel.log');
if (file_exists($logPath)) {
    file_put_contents($logPath, '');
}

// Fresh SQLite migrate + seed + DemoSeeder
Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

$admin = User::find(1);
$company = $admin->companies()->first();
$usd = Currency::where('code', 'USD')->first();
$eur = Currency::where('code', 'EUR')->first();
$try = Currency::where('code', 'TRY')->first();

// Base company settings (USD default, clean date format, no disk PDF cache)
CompanySetting::setSettings([
    'currency' => (string) $usd->id,
    'carbon_date_format' => 'Y-m-d',
    'moment_date_format' => 'YYYY-MM-DD',
    'fiscal_year' => '1-12',
    'tax_per_item' => 'NO',
    'discount_per_item' => 'NO',
    'save_pdf_to_disk' => 'NO',
    'invoice_email_attachment' => 'NO',
], $company->id);

BouncerFacade::scope()->to($company->id);

$result = [
    'scenario' => $scenario,
    'company_id' => $company->id,
    'admin' => [
        'email' => 'admin@craterapp.com',
        'password' => 'crater@123',
    ],
];

function createCustomer($company, $currency, $name, $email, $withBillingAddress = false)
{
    $customer = Customer::create([
        'name' => $name,
        'contact_name' => $name,
        'email' => $email,
        'phone' => '+905551112233',
        'company_id' => $company->id,
        'currency_id' => $currency->id,
        'creator_id' => 1,
    ]);

    if ($withBillingAddress) {
        $country = Country::where('code', 'TR')->first() ?? Country::first();
        Address::create([
            'name' => $name . ' Merkez',
            'address_street_1' => 'Bagdat Caddesi No 42',
            'city' => 'Kadikoy',
            'state' => 'Istanbul',
            'zip' => '34710',
            'country_id' => $country->id,
            'type' => Address::BILLING_TYPE,
            'customer_id' => $customer->id,
        ]);
    }

    return $customer;
}

function createInvoiceRecord(
    $company,
    $customer,
    $currency,
    $number,
    $seq,
    $amountCents,
    $status = Invoice::STATUS_SENT,
    $paidStatus = Invoice::STATUS_UNPAID,
    $dueAmountCents = null,
    $invoiceDate = null,
    $dueDate = null,
    $discountType = 'fixed',
    $discount = 0,
    $discountVal = 0,
    $taxCents = 0,
    $subTotalCents = null
) {
    $invoiceDate = $invoiceDate ?? Carbon::now()->format('Y-m-d');
    $dueDate = $dueDate ?? Carbon::parse($invoiceDate)->addDays(15)->format('Y-m-d');
    $dueAmountCents = $dueAmountCents ?? $amountCents;
    $subTotalCents = $subTotalCents ?? $amountCents;

    $invoice = Invoice::create([
        'invoice_date' => $invoiceDate,
        'due_date' => $dueDate,
        'invoice_number' => $number,
        'sequence_number' => $seq,
        'customer_sequence_number' => $seq,
        'reference_number' => $number,
        'template_name' => 'invoice1',
        'status' => $status,
        'paid_status' => $paidStatus,
        'sent' => in_array($status, [Invoice::STATUS_SENT, Invoice::STATUS_VIEWED, Invoice::STATUS_COMPLETED]),
        'viewed' => $status === Invoice::STATUS_VIEWED,
        'overdue' => false,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
        'company_id' => $company->id,
        'customer_id' => $customer->id,
        'currency_id' => $currency->id,
        'exchange_rate' => 1.0,
        'sub_total' => $subTotalCents,
        'total' => $amountCents,
        'due_amount' => $dueAmountCents,
        'discount_type' => $discountType,
        'discount_val' => $discountVal,
        'discount' => $discount,
        'tax' => $taxCents,
        'base_discount_val' => $discountVal,
        'base_sub_total' => $subTotalCents,
        'base_total' => $amountCents,
        'base_tax' => $taxCents,
        'base_due_amount' => $dueAmountCents,
        'creator_id' => 1,
    ]);

    $invoice->unique_hash = Hashids::connection(Invoice::class)->encode($invoice->id);
    $invoice->save();

    $invoice->items()->create([
        'name' => 'Yazilim Danismanligi',
        'description' => 'QA Test Hizmeti',
        'company_id' => $company->id,
        'quantity' => 1,
        'price' => $subTotalCents,
        'discount_type' => 'fixed',
        'discount_val' => 0,
        'discount' => 0,
        'tax' => 0,
        'total' => $subTotalCents,
        'exchange_rate' => 1.0,
        'base_price' => $subTotalCents,
        'base_discount_val' => 0,
        'base_tax' => 0,
        'base_total' => $subTotalCents,
    ]);

    return $invoice;
}

switch ($scenario) {
    case 'tc-inv-023':
    case 'tc-inv-024':
    case 'tc-inv-025':
    case 'tc-inv-028':
        $customer = createCustomer($company, $usd, 'Acme Teknoloji A.S.', 'acme@cratertest.local', true);
        Item::create([
            'name' => 'QA Test Danismanligi',
            'description' => 'Saatlik kalite danismanligi',
            'price' => 10000, // $100.00
            'company_id' => $company->id,
            'creator_id' => 1,
        ]);
        Item::create([
            'name' => 'Otomasyon Kurulumu',
            'description' => 'Playwright E2E kurulum',
            'price' => 15000, // $150.00
            'company_id' => $company->id,
            'creator_id' => 1,
        ]);
        $result['customer_id'] = $customer->id;
        $result['customer_name'] = $customer->name;
        break;

    case 'tc-inv-026':
        CompanySetting::setSettings([
            'tax_per_item' => 'YES',
        ], $company->id);
        $customer = createCustomer($company, $usd, 'Vergi Test Musterisi', 'vergi@cratertest.local', true);
        Item::create([
            'name' => 'Bulut Sunucu',
            'description' => 'Aylik sunucu hizmeti',
            'price' => 100000, // $1,000.00
            'company_id' => $company->id,
            'creator_id' => 1,
        ]);
        $kdv = TaxType::create([
            'name' => 'KDV',
            'percent' => 18,
            'compound_tax' => 0,
            'company_id' => $company->id,
        ]);
        $otv = TaxType::create([
            'name' => 'OTV',
            'percent' => 5,
            'compound_tax' => 0,
            'company_id' => $company->id,
        ]);
        $result['customer_id'] = $customer->id;
        $result['taxes'] = ['KDV' => $kdv->id, 'OTV' => $otv->id];
        break;

    case 'tc-inv-027':
        $eurCustomer = createCustomer($company, $eur, 'Avrupa Yazilim GmbH', 'avrupa@cratertest.local', true);
        $result['customer_id'] = $eurCustomer->id;
        $result['customer_name'] = $eurCustomer->name;
        $result['expected_city'] = 'Kadikoy';
        $result['expected_zip'] = '34710';
        break;

    case 'tc-inv-029':
    case 'tc-inv-032':
        $c1 = createCustomer($company, $usd, 'Alpha Musteri', 'alpha@cratertest.local', true);
        $c2 = createCustomer($company, $usd, 'Beta Musteri', 'beta@cratertest.local', true);
        $inv1 = createInvoiceRecord($company, $c1, $usd, 'INV-SRCH-001', 1, 25000, Invoice::STATUS_SENT, Invoice::STATUS_UNPAID);
        $inv2 = createInvoiceRecord($company, $c2, $usd, 'INV-TARGET-029', 2, 95000, Invoice::STATUS_SENT, Invoice::STATUS_UNPAID);
        $inv3 = createInvoiceRecord($company, $c1, $usd, 'INV-SRCH-003', 3, 15000, Invoice::STATUS_DRAFT, Invoice::STATUS_UNPAID);
        $result['target_number'] = $inv2->invoice_number;
        $result['other_number'] = $inv1->invoice_number;
        $result['invoice_ids'] = [$inv1->id, $inv2->id, $inv3->id];
        break;

    case 'tc-inv-030':
        $customer = createCustomer($company, $usd, 'PDF Indirme Musterisi', 'pdf@cratertest.local', true);
        $inv = createInvoiceRecord($company, $customer, $usd, 'INV-PDF-030', 1, 50000, Invoice::STATUS_SENT, Invoice::STATUS_UNPAID);
        $result['invoice_id'] = $inv->id;
        $result['invoice_number'] = $inv->invoice_number;
        $result['unique_hash'] = $inv->unique_hash;
        break;

    case 'tc-inv-031':
        $customer = createCustomer($company, $usd, 'Abonelik Musterisi', 'abone@cratertest.local', true);
        $result['customer_id'] = $customer->id;
        $result['customer_name'] = $customer->name;
        break;

    case 'tc-inv-033':
        $customer = createCustomer($company, $usd, 'Durum Makinesi Musterisi', 'stt@cratertest.local', true);
        $inv = createInvoiceRecord($company, $customer, $usd, 'INV-STT-033', 1, 80000, Invoice::STATUS_DRAFT, Invoice::STATUS_UNPAID);
        $result['invoice_id'] = $inv->id;
        $result['invoice_number'] = $inv->invoice_number;
        $result['customer_email'] = $customer->email;
        break;

    case 'tc-inv-034':
        $customer = createCustomer($company, $usd, 'Vade Takip Musterisi', 'vade@cratertest.local', true);
        $inv = createInvoiceRecord(
            $company,
            $customer,
            $usd,
            'INV-LATE-034',
            1,
            75000,
            Invoice::STATUS_SENT,
            Invoice::STATUS_UNPAID,
            75000,
            Carbon::now()->subDays(10)->format('Y-m-d'),
            Carbon::yesterday()->format('Y-m-d')
        );
        $result['invoice_id'] = $inv->id;
        $result['invoice_number'] = $inv->invoice_number;
        break;

    case 'tc-inv-035':
        $customer = createCustomer($company, $usd, 'Kismi Odeme Musterisi', 'kismi@cratertest.local', true);
        $inv = createInvoiceRecord($company, $customer, $usd, 'INV-PARTIAL-035', 1, 100000, Invoice::STATUS_SENT, Invoice::STATUS_UNPAID, 100000);
        $result['invoice_id'] = $inv->id;
        $result['invoice_number'] = $inv->invoice_number;
        break;

    case 'tc-inv-036':
        $customer = createCustomer($company, $usd, 'Kapanis Odeme Musterisi', 'kapanis@cratertest.local', true);
        // 1000.00 total invoice with 400.00 already paid => 600.00 remaining, PARTIALLY_PAID
        $inv = createInvoiceRecord($company, $customer, $usd, 'INV-CLOSE-036', 1, 100000, Invoice::STATUS_SENT, Invoice::STATUS_PARTIALLY_PAID, 60000);
        $result['invoice_id'] = $inv->id;
        $result['invoice_number'] = $inv->invoice_number;
        break;

    case 'tc-inv-037':
        $customer = createCustomer($company, $usd, 'Cron Tekrar Musterisi', 'cron@cratertest.local', true);
        $recurring = RecurringInvoice::create([
            'starts_at' => Carbon::yesterday()->format('Y-m-d H:i:s'),
            'next_invoice_at' => Carbon::now()->format('Y-m-d H:i:s'),
            'send_automatically' => false,
            'status' => RecurringInvoice::ACTIVE,
            'tax_per_item' => 'NO',
            'discount_per_item' => 'NO',
            'sub_total' => 45000,
            'total' => 45000,
            'tax' => 0,
            'due_amount' => 45000,
            'discount' => 0,
            'discount_val' => 0,
            'discount_type' => 'fixed',
            'template_name' => 'invoice1',
            'customer_id' => $customer->id,
            'company_id' => $company->id,
            'currency_id' => $usd->id,
            'creator_id' => 1,
            'frequency' => '* * * * *',
            'limit_by' => RecurringInvoice::COUNT,
            'limit_count' => 5,
            'exchange_rate' => 1,
        ]);
        $recurring->items()->create([
            'name' => 'Aylik SaaS Lisansi',
            'company_id' => $company->id,
            'quantity' => 1,
            'price' => 45000,
            'discount_type' => 'fixed',
            'discount_val' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => 45000,
            'exchange_rate' => 1,
            'base_price' => 45000,
            'base_discount_val' => 0,
            'base_tax' => 0,
            'base_total' => 45000,
        ]);
        $result['recurring_invoice_id'] = $recurring->id;
        $result['customer_name'] = $customer->name;
        break;

    case 'tc-inv-038':
        $customer = createCustomer($company, $usd, 'PDF Dogrulama A.S.', 'pdfverify@cratertest.local', true);
        $kdv = TaxType::create([
            'name' => 'KDV',
            'percent' => 18,
            'compound_tax' => 0,
            'company_id' => $company->id,
        ]);
        // Item 1: 2 * 150.00 = 300.00; Item 2: 3 * 100.00 = 300.00 => Subtotal: 600.00 (60000)
        // Discount: 10% = 60.00 (6000) => Discounted: 540.00 (54000)
        // Tax KDV 18% of 540.00 = 97.20 (9720)
        // Total = 540.00 + 97.20 = 637.20 (63720)
        $inv = Invoice::create([
            'invoice_date' => Carbon::now()->format('Y-m-d'),
            'due_date' => Carbon::now()->addDays(15)->format('Y-m-d'),
            'invoice_number' => 'INV-PDF-038',
            'sequence_number' => 1,
            'customer_sequence_number' => 1,
            'reference_number' => 'REF-038',
            'template_name' => 'invoice1',
            'status' => Invoice::STATUS_SENT,
            'paid_status' => Invoice::STATUS_UNPAID,
            'sent' => true,
            'overdue' => false,
            'tax_per_item' => 'NO',
            'discount_per_item' => 'NO',
            'company_id' => $company->id,
            'customer_id' => $customer->id,
            'currency_id' => $usd->id,
            'exchange_rate' => 1.0,
            'sub_total' => 60000,
            'discount_type' => 'percentage',
            'discount' => 10,
            'discount_val' => 6000,
            'tax' => 9720,
            'total' => 63720,
            'due_amount' => 63720,
            'base_sub_total' => 60000,
            'base_discount_val' => 6000,
            'base_tax' => 9720,
            'base_total' => 63720,
            'base_due_amount' => 63720,
            'creator_id' => 1,
        ]);
        $inv->unique_hash = Hashids::connection(Invoice::class)->encode($inv->id);
        $inv->save();

        $inv->items()->create([
            'name' => 'Guvenlik Denetimi',
            'description' => 'Penetrasyon testi',
            'company_id' => $company->id,
            'quantity' => 2,
            'price' => 15000,
            'discount_type' => 'fixed',
            'discount_val' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => 30000,
            'exchange_rate' => 1.0,
            'base_price' => 15000,
            'base_discount_val' => 0,
            'base_tax' => 0,
            'base_total' => 30000,
        ]);
        $inv->items()->create([
            'name' => 'Performans Testi',
            'description' => 'Yuk ve stres testi',
            'company_id' => $company->id,
            'quantity' => 3,
            'price' => 10000,
            'discount_type' => 'fixed',
            'discount_val' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => 30000,
            'exchange_rate' => 1.0,
            'base_price' => 10000,
            'base_discount_val' => 0,
            'base_tax' => 0,
            'base_total' => 30000,
        ]);
        $inv->taxes()->create([
            'tax_type_id' => $kdv->id,
            'name' => 'KDV',
            'percent' => 18,
            'compound_tax' => 0,
            'amount' => 9720,
            'base_amount' => 9720,
            'exchange_rate' => 1.0,
            'company_id' => $company->id,
            'currency_id' => $usd->id,
        ]);

        $result['invoice_id'] = $inv->id;
        $result['invoice_number'] = $inv->invoice_number;
        $result['unique_hash'] = $inv->unique_hash;
        $result['expected'] = [
            'sub_total' => 60000,
            'discount_val' => 6000,
            'tax' => 9720,
            'total' => 63720,
        ];
        break;
}

echo json_encode($result);
