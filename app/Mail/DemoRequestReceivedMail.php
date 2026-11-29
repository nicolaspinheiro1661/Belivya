<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the Belivya sales inbox (SALES_EMAIL) that a clinic asked for a
 * demonstration. Data captured as scalars at queue time.
 */
class DemoRequestReceivedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $leadName,
        public string $clinicName,
        public string $email,
        public string $phone,
        public ?string $city,
        public ?string $professionals,
        public ?string $leadMessage,
        public string $adminUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Novo pedido de demonstração: '.$this->clinicName);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.sales.demo-request');
    }
}
