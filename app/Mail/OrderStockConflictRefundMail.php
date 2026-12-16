<?php

namespace App\Mail;

use App\Models\CheckoutIntent;
use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStockConflictRefundMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public CheckoutIntent $intent,
        public Payment $refundPayment
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Automatic Refund Initiated — Item Sold Out (Ref: '.($this->intent->gateway_order_ref ?: $this->intent->uuid).')',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.stock-conflict-refund',
            with: [
                'intent' => $this->intent,
                'payment' => $this->refundPayment,
                'customerName' => $this->intent->user?->name ?: 'Customer',
                'amount' => (float) $this->refundPayment->amount,
                'reference' => (string) ($this->intent->gateway_order_ref ?: $this->intent->uuid),
            ],
        );
    }
}
