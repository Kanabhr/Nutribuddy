<?php

namespace App\Exports\Invoices;

use App\Models\CreditNote;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CreditNotesSheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    public function __construct(private readonly Collection $creditNotes) {}

    public function array(): array
    {
        $rows = [[
            'Credit note number', 'Credit note date', 'Against invoice', 'Invoice date', 'Order number', 'Customer name',
            'Customer GST', 'Place of supply', 'Credit value', 'Taxable value', 'Integrated tax amount',
            'Central tax amount', 'State tax amount', 'Reason',
        ]];

        foreach ($this->creditNotes as $note) {
            /** @var CreditNote $note */
            $order = $note->order;
            $rows[] = [
                $note->credit_note_number,
                $note->issued_at->format('Y-m-d'),
                $note->invoice_number,
                $order->invoice_date?->format('Y-m-d'),
                $order->order_number,
                $order->customer_name,
                $order->customer_gstin ?: 'URP',
                $order->shipping_state ?: ($order->billing_state ?: 'India'),
                $note->amount,
                $note->taxable_value,
                $note->igst,
                $note->cgst,
                $note->sgst,
                $note->reason,
            ];
        }

        return $rows;
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    public function title(): string
    {
        return 'Credit Notes';
    }
}
