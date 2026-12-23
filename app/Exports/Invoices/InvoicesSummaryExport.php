<?php

namespace App\Exports\Invoices;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class InvoicesSummaryExport implements WithMultipleSheets
{
    public function __construct(
        private readonly Collection $orders,
        private readonly array $filters = [],
        private readonly ?Collection $creditNotes = null
    ) {}

    public function sheets(): array
    {
        return [
            // Cancelled-before-payment invoices stay in the register at zero value but are not sales.
            new InvoicesSummarySheet($this->orders->reject(fn ($order) => $order->is_void_invoice)->values(), $this->filters),
            new InvoicesRegisterSheet($this->orders),
            new CreditNotesSheet($this->creditNotes ?? collect()),
        ];
    }
}
