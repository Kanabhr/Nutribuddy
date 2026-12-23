<?php

namespace App\Services\Ecommerce;

use App\Models\Order;
use App\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class InvoiceNumberService
{
    public const MAX_LENGTH = 15;

    /**
     * Get Indian Financial Year string (e.g. "2026-27") for the given date.
     * The financial year runs from 1st April to 31st March.
     */
    public function getFinancialYear(?CarbonInterface $date = null): string
    {
        $target = $date ? Carbon::instance($date) : now();
        $year = (int) $target->format('Y');
        $month = (int) $target->format('n');

        if ($month >= 4) {
            $startYear = $year;
            $endYear = ($year + 1) % 100;
        } else {
            $startYear = $year - 1;
            $endYear = $year % 100;
        }

        return sprintf('%04d-%02d', $startYear, $endYear);
    }

    /**
     * Enforce the maximum 15-character invoice number rule everywhere.
     */
    public static function clamp(?string $invoiceNumber): string
    {
        $clean = ltrim(trim((string) $invoiceNumber), '#');
        if ($clean === '') {
            return '';
        }

        return strlen($clean) > self::MAX_LENGTH
            ? substr($clean, 0, self::MAX_LENGTH)
            : $clean;
    }

    /**
     * Resolve an order's display invoice number, clamped to max 15 characters.
     */
    public static function formatForDisplay(?string $invoiceNumber, string $orderNumber = ''): string
    {
        if ($invoiceNumber !== null && trim($invoiceNumber) !== '') {
            return self::clamp($invoiceNumber);
        }

        $cleanOrder = preg_replace('/[^A-Za-z0-9-]/', '', trim($orderNumber)) ?: trim($orderNumber);
        $candidate = 'INV-'.$cleanOrder;
        if (strlen($candidate) <= self::MAX_LENGTH) {
            return $candidate;
        }

        return 'INV-'.substr($cleanOrder, -(self::MAX_LENGTH - 4));
    }

    /**
     * Format a diet subscription invoice number within 15 characters.
     */
    public static function formatDietSubscriptionNumber(int|string $id): string
    {
        return self::clamp('NB-DIET-'.$id);
    }

    /**
     * Preview what the next generated invoice number will look like.
     */
    public function previewNextInvoiceNumber(?CarbonInterface $date = null): string
    {
        return $this->buildCandidate($this->resolvePrefix($date), $this->resolveStartSequence($this->resolvePrefix($date)));
    }

    /**
     * Give an order its invoice number once the sale is real: prepaid when paid, COD when dispatched.
     * Unpaid, abandoned and cancelled orders never use up a number. Safe to call repeatedly.
     */
    public function assignIfDue(Order $order): bool
    {
        if (! self::isDue($order)) {
            return false;
        }

        return DB::transaction(function () use ($order): bool {
            $issuedAt = now();
            $number = $this->generateNextInvoiceNumber($issuedAt);

            // Query update: no model events, and it never replaces a number that is already there.
            $assigned = Order::query()->whereKey($order->getKey())->whereNull('invoice_number')
                ->update(['invoice_number' => $number, 'invoice_issued_at' => $issuedAt]) === 1;

            if ($assigned) {
                $order->forceFill(['invoice_number' => $number, 'invoice_issued_at' => $issuedAt])
                    ->syncOriginalAttributes(['invoice_number', 'invoice_issued_at']);
            }

            return $assigned;
        });
    }

    public static function isDue(Order $order): bool
    {
        if (filled($order->invoice_number) || $order->status === 'cancelled') {
            return false;
        }

        $isCod = in_array(strtolower((string) $order->payment_method), ['cod', 'cash_on_delivery'], true);

        return $order->payment_status === 'paid'
            || ($isCod && in_array($order->status, ['shipped', 'delivered'], true));
    }

    /**
     * Generate the next sequential invoice number (always <= 15 characters).
     * Uses configured invoice_prefix / invoice_next_number if set, otherwise NB/{FY}/{seq}.
     */
    public function generateNextInvoiceNumber(?CarbonInterface $date = null): string
    {
        $prefix = $this->resolvePrefix($date);

        return DB::transaction(function () use ($prefix, $date): string {
            $last = self::lockSequence($prefix);
            $nextSeq = max($last + 1, $this->resolveStartSequence($prefix));

            do {
                $candidate = $this->buildCandidate($prefix, $nextSeq);
                if ($candidate === '') {
                    $candidate = $this->buildCandidate('NB/'.$this->getCompactFinancialYear($date).'/', $nextSeq);
                }
                $nextSeq++;
            } while (Order::query()->where('invoice_number', $candidate)->exists());

            self::saveSequence($prefix, $nextSeq - 1);

            return $candidate;
        });
    }

    /** Credit notes have their own series, e.g. CN/26-27/0001. */
    public function generateNextCreditNoteNumber(?CarbonInterface $date = null): string
    {
        $prefix = 'CN/'.substr($this->getFinancialYear($date), 2).'/';

        return DB::transaction(function () use ($prefix): string {
            $next = self::lockSequence($prefix) + 1;
            self::saveSequence($prefix, $next);

            return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        });
    }

    /** Hold the series until the surrounding transaction ends; a rollback gives the number back. */
    private static function lockSequence(string $prefix): int
    {
        // Upsert, not insertOrIgnore: ignoring a duplicate takes a shared lock in MySQL, and two payments
        // then upgrading it to an exclusive one deadlock each other.
        if (DB::table('document_sequences')->where('prefix', $prefix)->doesntExist()) {
            DB::table('document_sequences')->upsert(
                [['prefix' => $prefix, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]],
                ['prefix'],
                ['updated_at']
            );
        }

        return (int) DB::table('document_sequences')->where('prefix', $prefix)->lockForUpdate()->value('last_number');
    }

    private static function saveSequence(string $prefix, int $number): void
    {
        DB::table('document_sequences')->where('prefix', $prefix)->update(['last_number' => $number, 'updated_at' => now()]);
    }

    private function resolvePrefix(?CarbonInterface $date = null): string
    {
        $custom = strtoupper(trim((string) Setting::get('invoice_prefix', '')));
        $custom = preg_replace('/[^A-Z0-9\/-]/', '', $custom) ?? '';
        if ($custom !== '') {
            return substr($custom, 0, self::MAX_LENGTH - 1);
        }

        $fy = $this->getFinancialYear($date);

        return "NB/{$fy}/";
    }

    private function getCompactFinancialYear(?CarbonInterface $date = null): string
    {
        $fy = $this->getFinancialYear($date);

        return substr($fy, 2, 2).substr($fy, 5, 2);
    }

    private function resolveStartSequence(string $prefix): int
    {
        $query = Order::query()
            ->where('invoice_number', 'like', "{$prefix}%")
            ->orderByRaw('LENGTH(invoice_number) DESC, invoice_number DESC');

        $latest = $query->value('invoice_number');

        $nextFromDb = 1;
        if ($latest && preg_match('/(\d+)$/', $latest, $matches)) {
            $nextFromDb = ((int) $matches[1]) + 1;
        }

        $nextFromSequence = ((int) DB::table('document_sequences')->where('prefix', $prefix)->value('last_number')) + 1;
        $configuredNext = (int) Setting::get('invoice_next_number', 0);

        return max($nextFromDb, $nextFromSequence, $configuredNext > 0 ? $configuredNext : 1);
    }

    private function buildCandidate(string $prefix, int $seq): string
    {
        $seqStr = (string) $seq;
        $remaining = self::MAX_LENGTH - strlen($prefix);

        if ($remaining <= 0) {
            $trimPrefix = substr($prefix, 0, max(0, self::MAX_LENGTH - strlen($seqStr)));

            return substr($trimPrefix.$seqStr, 0, self::MAX_LENGTH);
        }

        $padWidth = min(4, $remaining);
        $formattedSeq = str_pad($seqStr, $padWidth, '0', STR_PAD_LEFT);

        if (strlen($prefix.$formattedSeq) > self::MAX_LENGTH) {
            // Compact FY separator if sequence outgrows 4 digits in default NB/YYYY-YY/ format
            $compactPrefix = str_replace('-', '', $prefix);
            $available = self::MAX_LENGTH - strlen($formattedSeq);
            $prefix = substr($compactPrefix, 0, max(0, $available));
        }

        return substr($prefix.$formattedSeq, 0, self::MAX_LENGTH);
    }
}
