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
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminNewOrderNotification extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public Order $order)
    {
        $this->locale(MailLocale::resolve(null));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('New order — :reference', [
                'reference' => $this->order->reference(),
            ]),
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing('product', 'items.product');

        return new Content(
            html: 'emails.orders.admin-new-order',
            with: $this->maisonBrandData(withHomeCta: false),
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to send order paid admin mail.', [
            'order_id' => $this->order->id,
            'error' => $exception?->getMessage(),
        ]);
    }
}
