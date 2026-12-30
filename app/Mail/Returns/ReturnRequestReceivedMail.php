<?php

namespace App\Mail\Returns;

use App\Models\OrderReturn;
use App\Services\Returns\GuestReturnLink;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use App\Support\ReturnAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReturnRequestReceivedMail extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public OrderReturn $orderReturn)
    {
        $this->locale(MailLocale::resolve($orderReturn->order?->locale ?? $orderReturn->user?->locale));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Your return request · :rma', ['rma' => $this->orderReturn->number]),
        );
    }

    public function content(): Content
    {
        $this->orderReturn->loadMissing('order', 'user', 'items.product', 'items.orderItem', 'items.editionPiece');
        $locale = MailLocale::resolve($this->orderReturn->order?->locale);
        $returnUrl = $this->orderReturn->user_id === null
            ? app(GuestReturnLink::class)->showUrl($this->orderReturn, $locale)
            : route('member.returns.show', [
                'locale' => $locale,
                'orderReturn' => $this->orderReturn->id,
            ]);

        return new Content(
            html: 'emails.returns.r1-request-received',
            with: [
                ...$this->maisonBrandData($this->orderReturn->order?->locale),
                'returnUrl' => $returnUrl,
                'returnAddress' => ReturnAddress::resolve(),
                'shipWithinDays' => (int) config('maison.returns.ship_within_days'),
                'refundDueDays' => (int) config('maison.returns.refund_due_days'),
            ],
        );
    }
}
