<?php

namespace App\Mail;

use App\Models\ProductSubscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ProductSubscriptionActivatedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public ProductSubscription $subscription)
    {
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $productName = $this->subscription->product?->name ?? 'NutriBuddy Product';

        return new Envelope(
            subject: "AutoPay Activated: {$productName} ({$this->subscription->subscription_ref})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.product-subscriptions.activated',
            with: [
                'subscription' => $this->subscription,
                'user' => $this->subscription->user,
                'product' => $this->subscription->product,
                'variant' => $this->subscription->variant,
            ],
        );
    }
}
