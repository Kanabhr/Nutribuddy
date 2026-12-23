<?php

namespace App\Observers;

use App\Models\Payment;
use App\Services\Ecommerce\CreditNoteService;

class RefundPaymentObserver
{
    public function __construct(private readonly CreditNoteService $creditNotes) {}

    /** Every refund route (gateway, manual COD, cancelled order) ends in a settled refund payment. */
    public function saved(Payment $payment): void
    {
        $this->creditNotes->issueForRefundPayment($payment);
    }
}
