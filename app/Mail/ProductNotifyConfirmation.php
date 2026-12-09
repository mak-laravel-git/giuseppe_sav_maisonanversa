<?php

namespace App\Mail;

use App\Models\ProductNotifyRequest;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class ProductNotifyConfirmation extends Mailable implements ShouldQueue
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public ProductNotifyRequest $notifyRequest)
    {
        $this->locale(MailLocale::resolve($notifyRequest->locale));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('We will let you know'),
        );
    }

    public function content(): Content
    {
        $locale = MailLocale::resolve($this->notifyRequest->locale);

        return new Content(
            html: 'emails.product-notify-confirmation',
            with: [
                ...$this->maisonBrandData($locale),
                'productName' => $this->notifyRequest->product->translated('name', $locale),
                'unsubscribeUrl' => URL::signedRoute('maison.products.notify.unsubscribe', [
                    'locale' => $locale,
                    'notifyRequest' => $this->notifyRequest->id,
                ]),
            ],
        );
    }
}
