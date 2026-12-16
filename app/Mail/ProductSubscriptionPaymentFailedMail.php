<?php

namespace App\Mail;

use App\Models\ProductSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProductSubscriptionPaymentFailedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public ProductSubscription $subscription,
        public string $reason = 'AutoPay debit could not be processed.'
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Action Required: AutoPay Payment Failed ({$this->subscription->subscription_ref})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.product-subscriptions.payment-failed',
            with: [
                'subscription' => $this->subscription,
                'user' => $this->subscription->user,
                'product' => $this->subscription->product,
                'reason' => $this->reason,
            ],
        );
    }
}
