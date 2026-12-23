<?php

namespace App\Services\Ecommerce;

use App\Models\CreditNote;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Services\PricingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Issues one GST credit note per settled refund, against the order's original invoice. */
class CreditNoteService
{
    public const SETTLED = ['refunded', 'success', 'paid'];

    public function __construct(private readonly InvoiceNumberService $numbers) {}

    public function issueForRefundPayment(Payment $payment): ?CreditNote
    {
        if ($payment->transaction_type !== 'refund' || ! $payment->order_id || ! in_array($payment->status, self::SETTLED, true)) {
            return null;
        }

        $return = $payment->order_return_id ? OrderReturn::find($payment->order_return_id) : null;
        $order = Order::find($payment->order_id);

        return $order
            ? $this->issue($order, (float) $payment->amount, $return ? 'return:'.$return->id : 'payment:'.$payment->id, $return)
            : null;
    }

    public function issueForReturn(OrderReturn $return): ?CreditNote
    {
        return $return->order
            ? $this->issue($return->order, (float) $return->refund_amount, 'return:'.$return->id, $return)
            : null;
    }

    private function issue(Order $order, float $amount, string $sourceKey, ?OrderReturn $return): ?CreditNote
    {
        // Without an invoice there was no taxable supply to reverse.
        if ($amount <= 0 || blank($order->invoice_number)) {
            return null;
        }

        return DB::transaction(function () use ($order, $amount, $sourceKey, $return): CreditNote {
            Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if ($existing = CreditNote::where('source_key', $sourceKey)->first()) {
                return $existing;
            }

            $lines = $this->taxLines($order, $amount, $return);
            $tax = round($lines->sum('tax'), 2);
            $interState = $this->isInterState($order);
            $cgst = $interState ? 0.0 : round($tax / 2, 2);
            $issuedAt = now();

            return CreditNote::create([
                'credit_note_number' => $this->numbers->generateNextCreditNoteNumber($issuedAt),
                'order_id' => $order->id,
                'order_return_id' => $return?->id,
                'source_key' => $sourceKey,
                'invoice_number' => $order->invoice_number,
                'amount' => $amount,
                'taxable_value' => round($amount - $tax, 2),
                'cgst' => $cgst,
                'sgst' => $interState ? 0.0 : round($tax - $cgst, 2),
                'igst' => $interState ? $tax : 0.0,
                'tax_lines' => $lines->values()->all(),
                'reason' => $return ? 'Goods returned (Return #'.$return->return_number.')' : 'Refund against order #'.$order->order_number,
                'issued_at' => $issuedAt,
            ]);
        });
    }

    /**
     * Split a GST-inclusive refund by HSN and rate: returned goods first, then whatever is left
     * (shipping, COD fee) at the rate the order charged on those. Totals always add up to the refund.
     *
     * @return Collection<int, array{hsn: string, rate: float, taxable: float, tax: float}>
     */
    private function taxLines(Order $order, float $amount, ?OrderReturn $return): Collection
    {
        $order->loadMissing('items.product');
        $returnedQty = $return?->items()->pluck('quantity', 'order_item_id') ?? collect();

        $all = $order->items->map(function ($item) use ($returnedQty): array {
            $tax = (float) $item->tax_amount;
            $net = data_get($item->item_snapshot, 'net_taxable_value');
            $taxable = $net !== null ? (float) $net : (float) $item->unit_price * (int) $item->quantity;
            $share = $returnedQty->isEmpty() ? 1.0 : min(1.0, (int) $returnedQty->get($item->id, 0) / max(1, (int) $item->quantity));

            return [
                'hsn' => (string) (data_get($item->item_snapshot, 'hsn_code') ?: ($item->product?->hsn_code ?: '210690')),
                'rate' => (float) $item->tax_percent,
                'gross' => $taxable + $tax,
                'tax' => $tax,
                'share' => $share,
            ];
        });

        $goodsGross = $all->sum(fn (array $l): float => $l['gross'] * $l['share']);
        $goodsAmount = min($amount, round($goodsGross, 2));
        $scale = $goodsGross > 0 ? $goodsAmount / $goodsGross : 0.0;

        $lines = $all->filter(fn (array $l): bool => $l['gross'] * $l['share'] > 0)
            ->groupBy(fn (array $l): string => $l['hsn'].'|'.$l['rate'])
            ->map(function (Collection $group) use ($scale): array {
                $tax = round($group->sum(fn (array $l): float => $l['tax'] * $l['share']) * $scale, 2);
                $gross = $group->sum(fn (array $l): float => $l['gross'] * $l['share']) * $scale;

                return ['hsn' => $group->first()['hsn'], 'rate' => $group->first()['rate'], 'taxable' => round($gross - $tax, 2), 'tax' => $tax];
            });

        $rest = round($amount - $goodsAmount, 2);
        if ($rest > 0) {
            $otherGross = (float) $order->grand_total - $all->sum('gross');
            $otherTax = (float) $order->tax_total - $all->sum('tax');
            $ratio = $otherGross > 0.01 && $otherTax > 0 ? min(1.0, $otherTax / $otherGross) : 0.0;
            $tax = round($rest * $ratio, 2);
            $lines->push([
                'hsn' => 'Shipping / other',
                'rate' => $ratio > 0 && $ratio < 1 ? round($ratio / (1 - $ratio) * 100, 2) : 0.0,
                'taxable' => round($rest - $tax, 2),
                'tax' => $tax,
            ]);
        }

        return $lines;
    }

    private function isInterState(Order $order): bool
    {
        if ((float) $order->igst_total > 0) {
            return true;
        }
        if ((float) $order->cgst_total > 0 || (float) $order->sgst_total > 0) {
            return false;
        }

        return ! PricingService::isSameState($order->shipping_state ?: $order->billing_state, InvoiceCompanyProfile::resolve()['sellerState']);
    }
}
