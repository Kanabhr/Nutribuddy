<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent synchronously for real-time customer profile email verification OTP confirmation.
 */
class EmailVerificationOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $otp,
        public string $targetEmail,
        public int $expiresMinutes = 10
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your NutriBuddy Email Verification Code: '.$this->otp,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.email-verification-otp',
            with: [
                'user' => $this->user,
                'otp' => $this->otp,
                'targetEmail' => $this->targetEmail,
                'expiresMinutes' => $this->expiresMinutes,
            ],
        );
    }
}
