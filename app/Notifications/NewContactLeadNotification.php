<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

class NewContactLeadNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    private $lead;

    /**
     * Create a new notification instance.
     */
    public function __construct($lead)
    {
        $this->lead = $lead;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'New Contact Lead',
            'message' => $this->lead->name . ' has submitted a new contact inquiry.',
            'lead_id' => $this->lead->id,
            'action_url' => route('admin.ecommerce.contact-leads.index', [], false),
        ];
    }
}
