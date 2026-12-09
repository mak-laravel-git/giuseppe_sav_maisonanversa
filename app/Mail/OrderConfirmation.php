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

class OrderConfirmation extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        $this->locale(MailLocale::resolve($order->locale));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Order confirmed — :product', [
                'product' => $this->translatedProductName(),
            ]),
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing('product', 'items.product');

        $locale = MailLocale::resolve($this->order->locale);

        return new Content(
            html: 'emails.order-confirmation',
            with: [
                ...$this->maisonBrandData($this->order->locale),
                'listingUrl' => route('member.register-listing', ['locale' => $locale]),
                'returnsUrl' => route('maison.returns', ['locale' => $locale]),
            ],
        );
    }

    private function translatedProductName(): string
    {
        $this->order->loadMissing('product', 'items.product');

        $locale = MailLocale::resolve($this->order->locale);

        $name = $this->order->product?->translated('name', $locale) ?? __('Product');
        $others = $this->order->items->count() - 1;

        return $others > 0
            ? __(':product + :count more', ['product' => $name, 'count' => $others])
            : $name;
    }
}
