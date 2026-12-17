<?php
/**
 * Read live SQLite database state for Playwright System Test verification (Person 2)
 * Usage: php query-person2.php <entity> [id]
 */

require __DIR__ . '/../../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Crater\Models\Customer;
use Crater\Models\Estimate;
use Crater\Models\Invoice;
use Crater\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$entity = $argv[1] ?? '';
$id = $argv[2] ?? null;

switch ($entity) {
    case 'estimate':
        $est = Estimate::with(['items', 'taxes'])->find($id);
        echo json_encode($est ? [
            'id' => $est->id,
            'estimate_number' => $est->estimate_number,
            'status' => $est->status,
            'customer_id' => $est->customer_id,
            'sub_total' => (int) $est->sub_total,
            'discount_type' => $est->discount_type,
            'discount' => (float) $est->discount,
            'discount_val' => (int) $est->discount_val,
            'tax' => (int) $est->tax,
            'total' => (int) $est->total,
            'invoice_id' => Schema::hasColumn('estimates', 'invoice_id') ? $est->getAttribute('invoice_id') : '__COLUMN_MISSING__',
            'accepted_at' => Schema::hasColumn('estimates', 'accepted_at') ? $est->getAttribute('accepted_at') : '__COLUMN_MISSING__',
            'items' => $est->items->map->only(['name', 'quantity', 'price', 'total'])->values(),
            'taxes' => $est->taxes->map->only(['name', 'percent', 'amount'])->values(),
        ] : null);
        break;
    case 'latest_invoice':
        $inv = Invoice::with(['items', 'taxes'])->latest('id')->first();
        echo json_encode($inv ? [
            'id' => $inv->id,
            'invoice_number' => $inv->invoice_number,
            'status' => $inv->status,
            'customer_id' => $inv->customer_id,
            'sub_total' => (int) $inv->sub_total,
            'discount_type' => $inv->discount_type,
            'discount' => (float) $inv->discount,
            'discount_val' => (int) $inv->discount_val,
            'tax' => (int) $inv->tax,
            'total' => (int) $inv->total,
            'due_amount' => (int) $inv->due_amount,
            'items' => $inv->items->map->only(['name', 'quantity', 'price', 'total'])->values(),
            'taxes' => $inv->taxes->map->only(['name', 'percent', 'amount'])->values(),
        ] : null);
        break;
    case 'invoice_count':
        echo json_encode(['count' => Invoice::count()]);
        break;
    case 'customer_integrity':
        // id = customer id; checks orphaned / deleted related rows after customer deletion
        $customerExists = Customer::where('id', $id)->exists();
        $invoices = DB::table('invoices')->where('customer_id', $id)->get(['id', 'invoice_number', 'total']);
        $orphanInvoices = DB::table('invoices')
            ->leftJoin('customers', 'invoices.customer_id', '=', 'customers.id')
            ->whereNull('customers.id')
            ->count();
        echo json_encode([
            'customer_exists' => $customerExists,
            'customer_soft_deleted' => Schema::hasColumn('customers', 'deleted_at')
                ? DB::table('customers')->where('id', $id)->whereNotNull('deleted_at')->exists()
                : '__COLUMN_MISSING__',
            'invoice_count' => $invoices->count(),
            'invoices' => $invoices,
            'payment_count' => DB::table('payments')->where('customer_id', $id)->count(),
            'orphan_invoice_count' => $orphanInvoices,
            'total_invoice_rows' => DB::table('invoices')->count(),
        ]);
        break;
    case 'notifications':
        echo json_encode([
            'table_exists' => Schema::hasTable('notifications'),
            'total' => Schema::hasTable('notifications') ? DB::table('notifications')->count() : 0,
            'unread' => Schema::hasTable('notifications') ? DB::table('notifications')->whereNull('read_at')->count() : 0,
            'admin_unread' => Schema::hasTable('notifications')
                ? DB::table('notifications')->where('notifiable_id', 1)->whereNull('read_at')->count()
                : 0,
        ]);
        break;
    case 'customer':
        $c = Customer::with(['billingAddress', 'shippingAddress'])->find($id);
        echo json_encode($c ? [
            'id' => $c->id,
            'name' => $c->name,
            'phone' => $c->phone,
            'billing' => $c->billingAddress,
            'shipping' => $c->shippingAddress,
        ] : null);
        break;
    case 'latest_customer':
        $c = Customer::with(['billingAddress', 'shippingAddress'])->latest('id')->first();
        echo json_encode($c ? [
            'id' => $c->id,
            'name' => $c->name,
            'phone' => $c->phone,
            'billing' => $c->billingAddress,
            'shipping' => $c->shippingAddress,
        ] : null);
        break;
}
