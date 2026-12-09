<?php

namespace App\Mail;

use App\Models\Product;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Carries no price: the recipient may not be allowed to see it. */
class ProductAvailable extends Mailable implements ShouldQueue
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public Product $product, public string $mailLocale)
    {
        $this->mailLocale = MailLocale::resolve($mailLocale);
        $this->locale($this->mailLocale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __(':product is now available', ['product' => $this->product->translated('name', $this->mailLocale)]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.product-available',
            with: [
                ...$this->maisonBrandData($this->mailLocale),
                'productName' => $this->product->translated('name', $this->mailLocale),
                'productUrl' => route('maison.products.show', [
                    'locale' => $this->mailLocale,
                    'product' => $this->product->slug,
                ]),
            ],
        );
    }
}
