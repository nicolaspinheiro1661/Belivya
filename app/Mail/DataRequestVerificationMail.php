<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Asks the requester to confirm a data request by email, so only the owner
 * of the address can obtain or delete data linked to it. Everything is
 * captured as scalars at queue time (no tenant-scoped models in workers).
 */
class DataRequestVerificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $requesterName,
        public string $clinicName,
        public string $requestLabel,
        public string $verificationUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Confirm your data request to :clinic', ['clinic' => $this->clinicName]),
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.privacy.verify-request');
    }
}
