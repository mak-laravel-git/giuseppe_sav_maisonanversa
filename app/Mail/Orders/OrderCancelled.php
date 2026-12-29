<?php

namespace App\Mail\Orders;

use App\Models\Order;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderCancelled extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public Order $order)
    {
        $this->locale(MailLocale::resolve($order->locale));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Your order :reference has been cancelled', [
                'reference' => $this->order->reference(),
            ]),
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing('items.product');

        return new Content(
            html: 'emails.orders.cancelled',
            with: [
                ...$this->maisonBrandData($this->order->locale),
                'orderUrl' => route('member.orders.show', [
                    'locale' => MailLocale::resolve($this->order->locale),
                    'order' => $this->order->id,
                ]),
            ],
        );
    }
}
