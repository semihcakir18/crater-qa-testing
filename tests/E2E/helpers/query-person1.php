<?php
/**
 * Read live SQLite database state & invoke Artisan commands for Person 1 Playwright System Tests
 * Usage: php query-person1.php <entity> [arg]
 */

require __DIR__ . '/../../../vendor/autoload.php';

$app = require_once __DIR__ . '/../../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Crater\Models\EmailLog;
use Crater\Models\Invoice;
use Crater\Models\RecurringInvoice;
use Illuminate\Support\Facades\Artisan;

$entity = $argv[1] ?? '';
$arg = $argv[2] ?? null;

switch ($entity) {
    case 'invoice':
        $inv = Invoice::with(['items', 'taxes'])->find($arg);
        echo json_encode($inv ? [
            'id' => $inv->id,
            'invoice_number' => $inv->invoice_number,
            'status' => $inv->status,
            'paid_status' => $inv->paid_status,
            'sent' => (bool) $inv->sent,
            'viewed' => (bool) $inv->viewed,
            'overdue' => (bool) $inv->overdue,
            'sub_total' => (int) $inv->sub_total,
            'discount_val' => (int) $inv->discount_val,
            'tax' => (int) $inv->tax,
            'total' => (int) $inv->total,
            'due_amount' => (int) $inv->due_amount,
            'unique_hash' => $inv->unique_hash,
            'items_count' => $inv->items->count(),
            'taxes_count' => $inv->taxes->count(),
        ] : null);
        break;

    case 'latest_email_log':
        $log = EmailLog::where('mailable_id', $arg)->latest('id')->first();
        echo json_encode($log ? [
            'id' => $log->id,
            'token' => $log->token,
            'to' => $log->to,
            'subject' => $log->subject,
        ] : null);
        break;

    case 'run_check_overdue':
        ob_start();
        $exitCode = Artisan::call('check:invoices:status');
        $printed = ob_get_clean();
        $artisanOut = trim(Artisan::output());
        echo json_encode([
            'exit_code' => $exitCode,
            'output' => trim($printed . "\n" . $artisanOut),
        ]);
        break;

    case 'run_recurring_check':
        try {
            $exitCode = Artisan::call('recurring:check');
            echo json_encode([
                'exit_code' => $exitCode,
                'output' => trim(Artisan::output()),
                'error' => null,
            ]);
        } catch (\Throwable $e) {
            echo json_encode([
                'exit_code' => 1,
                'output' => '',
                'error' => $e->getMessage(),
            ]);
        }
        break;

    case 'recurring_generated_count':
        $count = Invoice::where('recurring_invoice_id', $arg)->count();
        $rec = RecurringInvoice::find($arg);
        echo json_encode([
            'recurring_invoice_id' => (int) $arg,
            'generated_count' => $count,
            'status' => $rec ? $rec->status : null,
        ]);
        break;
}
