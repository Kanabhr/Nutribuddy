<?php

namespace App\Console\Commands;

use App\Models\CreditNote;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Ecommerce\CreditNoteService;
use App\Services\Ecommerce\InvoiceCompanyProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** NB-014: report old invoice problems. Only --fix changes data, and it never renumbers an issued invoice. */
class AuditInvoicesCommand extends Command
{
    protected $signature = 'invoices:audit {--fix : Correct refunded orders still marked paid and issue their missing credit notes}';

    protected $description = 'List invoice gaps, PAN mismatches, wrong refund statuses and missing credit notes';

    public function handle(CreditNoteService $creditNotes): int
    {
        $this->checkPan();
        $this->reportGaps();
        $this->reconcileRefunds($creditNotes, (bool) $this->option('fix'));

        return self::SUCCESS;
    }

    private function checkPan(): void
    {
        $gstin = (string) Setting::get('gst_number', '');
        $pan = strtoupper(trim((string) Setting::get('pan_number', '')));
        $expected = InvoiceCompanyProfile::panFromGstin($gstin);

        if ($gstin !== '' && $expected === null) {
            $this->warn("GSTIN {$gstin} is not in a valid format.");
        } elseif ($expected !== null && $pan !== $expected) {
            $this->warn('Saved PAN "'.$pan.'" does not match the GSTIN. Invoices now print '.$expected.'. Correct it in Company & Invoice settings.');
        } else {
            $this->info('PAN and GSTIN agree.');
        }
    }

    private function reportGaps(): void
    {
        $series = Order::query()->whereNotNull('invoice_number')->pluck('invoice_number')
            ->filter(fn (string $number) => preg_match('/^(.*\D)(\d+)$/', $number))
            ->mapToGroups(function (string $number): array {
                preg_match('/^(.*\D)(\d+)$/', $number, $match);

                return [$match[1] => (int) $match[2]];
            });

        foreach ($series as $prefix => $numbers) {
            $missing = array_values(array_diff(range($numbers->min(), min($numbers->max(), $numbers->min() + 100000)), $numbers->all()));
            $missing === []
                ? $this->info("Series {$prefix}: no missing numbers.")
                : $this->warn("Series {$prefix}: ".count($missing).' missing ('.implode(', ', array_slice($missing, 0, 30)).(count($missing) > 30 ? ', ...' : '').').');
        }

        $void = Order::query()->whereNotNull('invoice_number')->where('status', 'cancelled')
            ->whereNotIn('payment_status', ['paid', 'refunded', 'partially_refunded'])->orderBy('id')->pluck('invoice_number');
        if ($void->isNotEmpty()) {
            $this->line('Numbers used by cancelled, unpaid orders (now listed as CANCELLED): '.$void->implode(', '));
        }
    }

    private function reconcileRefunds(CreditNoteService $creditNotes, bool $fix): void
    {
        $rows = [];

        Order::query()->whereNotNull('invoice_number')
            ->where(fn ($q) => $q->whereHas('returns')->orWhereHas('payments', fn ($p) => $p->where('transaction_type', 'refund')))
            ->orderBy('id')
            ->chunkById(100, function ($orders) use (&$rows, $creditNotes, $fix): void {
                foreach ($orders as $order) {
                    $payments = Payment::where('order_id', $order->id)->where('transaction_type', 'refund')
                        ->whereIn('status', CreditNoteService::SETTLED)->get();
                    // Older COD refunds were closed on the return without a refund payment being recorded.
                    $returns = OrderReturn::where('order_id', $order->id)->where('refund_amount', '>', 0)
                        ->whereNotIn('id', $payments->pluck('order_return_id')->filter())
                        ->where(fn ($q) => $q->where('status', 'completed')
                            ->when(strtolower((string) $order->payment_method) === 'cod', fn ($c) => $c
                                ->orWhere(fn ($r) => $r->where('status', 'refund_processed')->whereNotNull('refund_arn'))))
                        ->get();

                    $refunded = round($payments->sum('amount') + $returns->sum('refund_amount'), 2);
                    if ($refunded <= 0) {
                        if ($order->invoice_status_label === 'REFUND PENDING') {
                            $rows[] = [$order->invoice_number, $order->order_number, 'Returned, but no completed refund found. Check by hand.'];
                        }

                        continue;
                    }

                    $status = $refunded >= (float) $order->grand_total - 0.01 ? 'refunded' : 'partially_refunded';
                    $wrongStatus = ! in_array($order->payment_status, [$status, 'refunded'], true);
                    $keys = $payments->toBase()->map(fn ($p) => $p->order_return_id ? 'return:'.$p->order_return_id : 'payment:'.$p->id)
                        ->merge($returns->toBase()->map(fn ($r) => 'return:'.$r->id));
                    $missing = $keys->diff(CreditNote::whereIn('source_key', $keys)->pluck('source_key'))->count();

                    if (! $wrongStatus && $missing === 0) {
                        continue;
                    }

                    $rows[] = [
                        $order->invoice_number,
                        $order->order_number,
                        collect([
                            $wrongStatus ? "status {$order->payment_status} -> {$status}" : null,
                            $missing > 0 ? "{$missing} credit note(s) missing" : null,
                        ])->filter()->implode('; '),
                    ];

                    if ($fix) {
                        DB::transaction(function () use ($order, $status, $wrongStatus, $payments, $returns, $creditNotes): void {
                            if ($wrongStatus) {
                                // Quiet: an old correction must not send customers a new refund message.
                                $order->forceFill(['payment_status' => $status])->saveQuietly();
                            }
                            $payments->each(fn ($payment) => $creditNotes->issueForRefundPayment($payment));
                            $returns->each(fn ($return) => $creditNotes->issueForReturn($return));
                        });
                    }
                }
            });

        if ($rows === []) {
            $this->info('Refund statuses and credit notes are correct.');

            return;
        }

        $this->table(['Invoice', 'Order', $fix ? 'Fixed' : 'Problem'], $rows);
        if (! $fix) {
            $this->line('Nothing was changed. Run again with --fix to correct statuses and issue credit notes.');
        }
    }
}
