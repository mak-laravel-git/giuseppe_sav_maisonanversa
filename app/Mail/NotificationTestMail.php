<?php

namespace App\Mail;

use App\Support\BrandsMaisonMail;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NotificationTestMail extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Maison Anversa test email'));
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.notification-test',
            with: $this->maisonBrandData(withHomeCta: false),
        );
    }
}
