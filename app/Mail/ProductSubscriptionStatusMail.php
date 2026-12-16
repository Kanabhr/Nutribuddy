<?php

namespace App\Mail;

use App\Models\ProductSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProductSubscriptionStatusMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public ProductSubscription $subscription,
        public string $newStatus
    ) {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $label = ucfirst(strtolower($this->newStatus));

        return new Envelope(
            subject: "Subscription {$label}: ".($this->subscription->product?->name ?? 'NutriBuddy')." ({$this->subscription->subscription_ref})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.product-subscriptions.status-changed',
            with: [
                'subscription' => $this->subscription,
                'user' => $this->subscription->user,
                'product' => $this->subscription->product,
                'statusLabel' => ucfirst(strtolower($this->newStatus)),
            ],
        );
    }
}
