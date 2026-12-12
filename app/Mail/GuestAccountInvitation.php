<?php

namespace App\Mail;

use App\Models\Order;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GuestAccountInvitation extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public Order $order, private string $token)
    {
        $this->locale(MailLocale::resolve($order->locale));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Keep your order in your Maison Anversa account'),
        );
    }

    public function content(): Content
    {
        $locale = MailLocale::resolve($this->order->locale);

        return new Content(
            html: 'emails.guest-account-invitation',
            with: [
                ...$this->maisonBrandData($this->order->locale),
                'reference' => $this->order->reference(),
                'ctaUrl' => route('maison.claim.show', ['locale' => $locale, 'token' => $this->token]),
                'ctaLabel' => __('Open my account'),
            ],
        );
    }
}
