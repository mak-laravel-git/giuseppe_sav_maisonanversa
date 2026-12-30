<?php

namespace App\Mail\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusEvent;
use App\Services\Returns\GuestReturnLink;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use App\Support\Money;
use App\Support\OrderPresenter;
use App\Support\RefundSummary;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStatusUpdated extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public string $statusLabel;

    public function __construct(
        public Order $order,
        public OrderStatusEvent $event,
    ) {
        $this->locale(MailLocale::resolve($order->locale));
        $this->statusLabel = app(OrderPresenter::class)->statusLabel($event->status);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('Order update — :reference', [
                'reference' => $this->order->reference(),
            ]),
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing('product', 'items.product', 'latestPayment');
        // Built again here: only now is the buyer's own language in use.
        $this->statusLabel = app(OrderPresenter::class)->statusLabel($this->event->status);
        $locale = MailLocale::resolve($this->order->locale);
        $showReturns = $this->event->status === OrderStatus::Delivered
            || $this->order->status === OrderStatus::Delivered;
        $returnsUrl = null;

        if ($showReturns) {
            $returnsUrl = app(GuestReturnLink::class)->createUrl($this->order, $locale)
                ?? ($this->order->user_id
                    ? route('member.orders', ['locale' => $locale])
                    : route('maison.returns', ['locale' => $locale]));
        }

        return new Content(
            html: 'emails.orders.status-updated',
            with: [
                ...$this->maisonBrandData($this->order->locale),
                'statusLabel' => $this->statusLabel,
                'returnsUrl' => $returnsUrl,
                'tracking' => $this->event->status === OrderStatus::Shipped ? $this->order->tracking($locale) : null,
                'refundedAmount' => $this->refundedAmount(),
            ],
        );
    }

    /**
     * What this refund paid back: all of it, less what returns had paid back before.
     */
    private function refundedAmount(): ?string
    {
        if ($this->event->status !== OrderStatus::Refunded) {
            return null;
        }

        $byReturns = Money::toCents((string) $this->order->returns()->sum('refund_amount'));
        $cents = RefundSummary::refundedCents($this->order) - $byReturns;

        return $cents > 0 ? Money::displayCents($cents) : null;
    }
}
