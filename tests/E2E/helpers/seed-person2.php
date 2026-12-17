<?php
/**
 * Deterministic SQLite Database Seeder for Playwright UI & System Tests (Person 2 - Customers & Estimates)
 * Usage: php seed-person2.php <scenario>
 * Outputs JSON metadata (IDs, numbers, credentials) to stdout.
 */

require __DIR__ . '/../../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Carbon\Carbon;
use Crater\Models\CompanySetting;
use Crater\Models\Currency;
use Crater\Models\Customer;
use Crater\Models\Estimate;
use Crater\Models\Invoice;
use Crater\Models\Item;
use Crater\Models\Payment;
use Crater\Models\PaymentMethod;
use Crater\Models\TaxType;
use Crater\Models\User;
use Illuminate\Support\Facades\Artisan;
use Silber\Bouncer\BouncerFacade;
use Vinkla\Hashids\Facades\Hashids;

$scenario = $argv[1] ?? 'base';

// Clear laravel.log for clean mail/log inspection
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

CompanySetting::setSettings([
    'currency' => (string) $usd->id,
    'carbon_date_format' => 'Y-m-d',
    'moment_date_format' => 'YYYY-MM-DD',
    'fiscal_year' => '1-12',
    'estimate_convert_action' => 'no_action',
], $company->id);

BouncerFacade::scope()->to($company->id);

$result = [
    'scenario' => $scenario,
    'company_id' => $company->id,
    'company_slug' => $company->slug,
    'admin' => [
        'email' => 'admin@craterapp.com',
        'password' => 'crater@123',
    ],
];

function createCustomer($company, $currency, $name, $email, $portalPassword = null)
{
    $data = [
        'name' => $name,
        'email' => $email,
        'phone' => '+905551112233',
        'company_id' => $company->id,
        'currency_id' => $currency->id,
        'creator_id' => 1,
        'enable_portal' => $portalPassword !== null,
    ];
    if ($portalPassword !== null) {
        $data['password'] = $portalPassword;
    }

    return Customer::create($data);
}

function createInvoice($company, $customer, $currency, $number, $seq, $amountCents, $status = Invoice::STATUS_SENT)
{
    $date = Carbon::now()->format('Y-m-d');
    $invoice = Invoice::create([
        'invoice_date' => $date,
        'due_date' => Carbon::parse($date)->addDays(15)->format('Y-m-d'),
        'invoice_number' => $number,
        'sequence_number' => $seq,
        'customer_sequence_number' => $seq,
        'reference_number' => $number,
        'template_name' => 'invoice1',
        'status' => $status,
        'paid_status' => Invoice::STATUS_UNPAID,
        'sent' => $status !== Invoice::STATUS_DRAFT,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
        'company_id' => $company->id,
        'customer_id' => $customer->id,
        'currency_id' => $currency->id,
        'exchange_rate' => 1,
        'sub_total' => $amountCents,
        'total' => $amountCents,
        'due_amount' => $amountCents,
        'discount_type' => 'fixed',
        'discount_val' => 0,
        'discount' => 0,
        'tax' => 0,
        'base_discount_val' => 0,
        'base_sub_total' => $amountCents,
        'base_total' => $amountCents,
        'base_tax' => 0,
        'base_due_amount' => $amountCents,
        'creator_id' => 1,
    ]);
    $invoice->unique_hash = Hashids::connection(Invoice::class)->encode($invoice->id);
    $invoice->save();

    $invoice->items()->create([
        'name' => 'Consulting Service',
        'description' => 'Customer QA Consulting',
        'company_id' => $company->id,
        'quantity' => 1,
        'price' => $amountCents,
        'discount_type' => 'fixed',
        'discount_val' => 0,
        'discount' => 0,
        'tax' => 0,
        'total' => $amountCents,
        'exchange_rate' => 1,
        'base_price' => $amountCents,
        'base_discount_val' => 0,
        'base_tax' => 0,
        'base_total' => $amountCents,
    ]);

    return $invoice;
}

/**
 * $items: [[name, quantity, priceCents], ...]
 * $discount: ['type' => 'fixed'|'percentage', 'value' => number, 'cents' => int]
 * $tax: ['type' => TaxType, 'percent' => float] | null
 */
function createEstimate($company, $customer, $currency, $number, $seq, $status, array $items, array $discount = null, array $tax = null, $expiryDate = null)
{
    $subTotal = 0;
    foreach ($items as $it) {
        $subTotal += (int) round($it[1] * $it[2]);
    }
    $discountCents = $discount ? (int) $discount['cents'] : 0;
    $taxCents = $tax ? (int) round(($subTotal - $discountCents) * $tax['percent'] / 100) : 0;
    $total = $subTotal - $discountCents + $taxCents;

    $estimate = Estimate::create([
        'estimate_date' => Carbon::now()->format('Y-m-d'),
        'expiry_date' => $expiryDate ?? Carbon::now()->addDays(30)->format('Y-m-d'),
        'estimate_number' => $number,
        'sequence_number' => $seq,
        'customer_sequence_number' => $seq,
        'reference_number' => 'REF-' . $number,
        'status' => $status,
        'tax_per_item' => 'NO',
        'discount_per_item' => 'NO',
        'notes' => 'Teklif notu: ' . $number,
        'discount_type' => $discount['type'] ?? 'fixed',
        'discount' => $discount['value'] ?? 0,
        'discount_val' => $discountCents,
        'sub_total' => $subTotal,
        'total' => $total,
        'tax' => $taxCents,
        'template_name' => 'estimate1',
        'company_id' => $company->id,
        'customer_id' => $customer->id,
        'currency_id' => $currency->id,
        'exchange_rate' => 1,
        'base_discount_val' => $discountCents,
        'base_sub_total' => $subTotal,
        'base_total' => $total,
        'base_tax' => $taxCents,
        'creator_id' => 1,
    ]);
    $estimate->unique_hash = Hashids::connection(Estimate::class)->encode($estimate->id);
    $estimate->save();

    foreach ($items as $it) {
        $lineTotal = (int) round($it[1] * $it[2]);
        $estimate->items()->create([
            'name' => $it[0],
            'description' => $it[0] . ' aciklamasi',
            'company_id' => $company->id,
            'quantity' => $it[1],
            'price' => $it[2],
            'discount_type' => 'fixed',
            'discount_val' => 0,
            'discount' => 0,
            'tax' => 0,
            'total' => $lineTotal,
            'exchange_rate' => 1,
            'base_price' => $it[2],
            'base_discount_val' => 0,
            'base_tax' => 0,
            'base_total' => $lineTotal,
        ]);
    }

    if ($tax) {
        $estimate->taxes()->create([
            'tax_type_id' => $tax['type']->id,
            'name' => $tax['type']->name,
            'amount' => $taxCents,
            'percent' => $tax['percent'],
            'compound_tax' => 0,
            'base_amount' => $taxCents,
            'exchange_rate' => 1,
            'currency_id' => $currency->id,
            'company_id' => $company->id,
        ]);
    }

    return $estimate;
}

switch ($scenario) {
    case 'tc-cus-023':
    case 'tc-cus-032':
        // Bos musteri formu: ek veri gerekmez
        break;

    case 'tc-cus-024':
        $customer = createCustomer($company, $usd, 'Sekme Test Musterisi', 'sekme@musteri.test');
        $inv = createInvoice($company, $customer, $usd, 'INV-000001', 1, 120000);
        $est = createEstimate($company, $customer, $usd, 'EST-000001', 1, Estimate::STATUS_SENT, [['Analiz Hizmeti', 1, 80000]]);
        $result['customer_id'] = $customer->id;
        $result['customer_name'] = $customer->name;
        $result['invoice_number'] = $inv->invoice_number;
        $result['estimate_number'] = $est->estimate_number;
        break;

    case 'tc-cus-025':
        $customer = createCustomer($company, $usd, 'Sihirbaz Musterisi A.S.', 'sihirbaz@musteri.test');
        Item::create([
            'name' => 'Yazilim Danismanligi',
            'description' => 'Saatlik QA danismanligi',
            'price' => 150000,
            'company_id' => $company->id,
            'creator_id' => 1,
            'currency_id' => $usd->id,
        ]);
        $result['customer_id'] = $customer->id;
        $result['customer_name'] = $customer->name;
        $result['item_name'] = 'Yazilim Danismanligi';
        $result['item_price'] = 150000;
        break;

    case 'tc-cus-026':
    case 'tc-cus-027':
        $customer = createCustomer($company, $usd, 'Onizleme Musterisi Ltd', 'onizleme@musteri.test');
        $est = createEstimate($company, $customer, $usd, 'EST-000001', 1, Estimate::STATUS_SENT, [
            ['Kurulum Hizmeti', 1, 50000],
            ['Egitim Paketi', 2, 25000],
        ]);
        $result['customer_name'] = $customer->name;
        $result['estimate_id'] = $est->id;
        $result['estimate_number'] = $est->estimate_number;
        $result['estimate_hash'] = $est->unique_hash;
        break;

    case 'tc-cus-028':
        foreach (['Test Musterisi Alfa', 'Test Musterisi Beta', 'Gercek Musteri Gamma', 'Delta Holding'] as $i => $name) {
            createCustomer($company, $usd, $name, 'debounce' . $i . '@musteri.test');
        }
        $result['search_term'] = 'Test';
        $result['expected_matches'] = 2;
        break;

    case 'tc-cus-029':
        $portalCustomer = createCustomer($company, $usd, 'Portal Musterisi Ali', 'ali.portal@musteri.test', 'secret123');
        $otherCustomer = createCustomer($company, $usd, 'Diger Musteri Veli', 'veli.diger@musteri.test', 'secret456');
        $own1 = createInvoice($company, $portalCustomer, $usd, 'INV-ALI-001', 1, 110000);
        $own2 = createInvoice($company, $portalCustomer, $usd, 'INV-ALI-002', 2, 220000);
        $foreign1 = createInvoice($company, $otherCustomer, $usd, 'INV-VELI-001', 3, 990000);
        $foreign2 = createInvoice($company, $otherCustomer, $usd, 'INV-VELI-002', 4, 880000);
        $result['portal'] = ['email' => 'ali.portal@musteri.test', 'password' => 'secret123'];
        $result['customer_name'] = $portalCustomer->name;
        $result['own_invoices'] = [$own1->invoice_number, $own2->invoice_number];
        $result['foreign_invoices'] = [$foreign1->invoice_number, $foreign2->invoice_number];
        $result['foreign_invoice_id'] = $foreign1->id;
        break;

    case 'tc-cus-030':
    case 'tc-cus-038':
        $portalCustomer = createCustomer($company, $usd, 'Portal Teklif Musterisi', 'teklif.portal@musteri.test', 'secret123');
        $est = createEstimate($company, $portalCustomer, $usd, 'EST-000001', 1, Estimate::STATUS_SENT, [
            ['Web Sitesi Yenileme', 1, 300000],
        ]);
        $result['portal'] = ['email' => 'teklif.portal@musteri.test', 'password' => 'secret123'];
        $result['customer_name'] = $portalCustomer->name;
        $result['estimate_id'] = $est->id;
        $result['estimate_number'] = $est->estimate_number;
        break;

    case 'tc-cus-031':
        $customer = createCustomer($company, $usd, 'Silinecek Musteri Ltd', 'silinecek@musteri.test');
        $result['customer_id'] = $customer->id;
        $result['customer_name'] = $customer->name;
        break;

    case 'tc-cus-033':
        $customer = createCustomer($company, $usd, 'Yasam Dongusu Musterisi', 'lifecycle@musteri.test');
        $est = createEstimate($company, $customer, $usd, 'EST-000001', 1, Estimate::STATUS_DRAFT, [
            ['Mobil Uygulama MVP', 1, 450000],
        ]);
        $result['customer_name'] = $customer->name;
        $result['estimate_id'] = $est->id;
        $result['estimate_number'] = $est->estimate_number;
        break;

    case 'tc-cus-034':
    case 'tc-cus-035':
        $customer = createCustomer($company, $usd, 'Donusum Musterisi A.S.', 'donusum@musteri.test');
        $kdv = TaxType::create([
            'name' => 'KDV',
            'percent' => 18,
            'compound_tax' => 0,
            'company_id' => $company->id,
            'type' => 'GENERAL',
        ]);
        // 2 x 150.00 + 1 x 250.00 + 4 x 50.00 = 750.00 ; %10 iskonto = 75.00 ; KDV %18 (675.00) = 121.50 ; Toplam = 796.50
        $est = createEstimate(
            $company,
            $customer,
            $usd,
            'EST-000001',
            1,
            $scenario === 'tc-cus-035' ? Estimate::STATUS_ACCEPTED : Estimate::STATUS_SENT,
            [
                ['Sunucu Kurulumu', 2, 15000],
                ['Lisans Bedeli', 1, 25000],
                ['Destek Saati', 4, 5000],
            ],
            ['type' => 'percentage', 'value' => 10, 'cents' => 7500],
            ['type' => $kdv, 'percent' => 18]
        );
        $result['customer_id'] = $customer->id;
        $result['customer_name'] = $customer->name;
        $result['estimate_id'] = $est->id;
        $result['estimate_number'] = $est->estimate_number;
        $result['expected'] = [
            'sub_total' => 75000,
            'discount_val' => 7500,
            'tax' => 12150,
            'total' => 79650,
            'items' => 3,
        ];
        break;

    case 'tc-cus-036':
        $customer = createCustomer($company, $usd, 'Suresi Dolan Musteri', 'expired@musteri.test');
        $expiredEst = createEstimate($company, $customer, $usd, 'EST-000001', 1, Estimate::STATUS_SENT, [
            ['Gecmis Kampanya', 1, 60000],
        ], null, null, Carbon::yesterday()->format('Y-m-d'));
        $validEst = createEstimate($company, $customer, $usd, 'EST-000002', 2, Estimate::STATUS_SENT, [
            ['Gecerli Kampanya', 1, 70000],
        ], null, null, Carbon::now()->addDays(7)->format('Y-m-d'));
        $result['customer_name'] = $customer->name;
        $result['expired_estimate_id'] = $expiredEst->id;
        $result['expired_estimate_number'] = $expiredEst->estimate_number;
        $result['valid_estimate_id'] = $validEst->id;
        $result['valid_estimate_number'] = $validEst->estimate_number;
        break;

    case 'tc-cus-037':
        $customer = createCustomer($company, $usd, 'Arsiv Musterisi Ltd', 'arsiv@musteri.test');
        $inv1 = createInvoice($company, $customer, $usd, 'INV-ARSIV-001', 1, 150000);
        $inv2 = createInvoice($company, $customer, $usd, 'INV-ARSIV-002', 2, 50000);
        $inv2->subtractInvoicePayment(50000);
        $bank = PaymentMethod::where('company_id', $company->id)->first();
        $payment = Payment::create([
            'payment_date' => Carbon::now()->format('Y-m-d'),
            'payment_number' => 'PAY-000001',
            'sequence_number' => 1,
            'customer_sequence_number' => 1,
            'customer_id' => $customer->id,
            'invoice_id' => $inv2->id,
            'payment_method_id' => $bank->id,
            'amount' => 50000,
            'base_amount' => 50000,
            'exchange_rate' => 1,
            'currency_id' => $usd->id,
            'company_id' => $company->id,
            'creator_id' => 1,
        ]);
        $payment->unique_hash = Hashids::connection(Payment::class)->encode($payment->id);
        $payment->save();

        $result['customer_id'] = $customer->id;
        $result['customer_name'] = $customer->name;
        $result['invoice_ids'] = [$inv1->id, $inv2->id];
        $result['invoice_numbers'] = [$inv1->invoice_number, $inv2->invoice_number];
        $result['payment_id'] = $payment->id;
        break;
}

echo json_encode($result, JSON_PRETTY_PRINT);
