<?php

namespace App\Mail\Returns;

use App\Models\OrderReturn;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use App\Support\RefundSummary;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReturnRefundIssuedMail extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public OrderReturn $orderReturn)
    {
        $this->locale(MailLocale::resolve($orderReturn->order?->locale ?? $orderReturn->user?->locale));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Your refund · :rma', ['rma' => $this->orderReturn->number]),
        );
    }

    public function content(): Content
    {
        $this->orderReturn->loadMissing('order.items', 'user', 'items.product', 'items.orderItem', 'items.editionPiece');

        return new Content(
            html: 'emails.returns.r3-refund-issued',
            with: [
                ...$this->maisonBrandData($this->orderReturn->order?->locale),
                'refund' => RefundSummary::forReturn($this->orderReturn),
            ],
        );
    }
}
