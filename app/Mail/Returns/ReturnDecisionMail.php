<?php

namespace App\Mail\Returns;

use App\Enums\ReturnStatus;
use App\Models\OrderReturn;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use App\Support\RefundSummary;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReturnDecisionMail extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public OrderReturn $orderReturn)
    {
        $this->locale(MailLocale::resolve($orderReturn->order?->locale ?? $orderReturn->user?->locale));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('About your return · :rma', ['rma' => $this->orderReturn->number]),
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.returns.r4-decision',
            with: [
                ...$this->maisonBrandData($this->orderReturn->order?->locale),
                'refund' => RefundSummary::forReturn($this->orderReturn),
                'isPartial' => $this->orderReturn->status === ReturnStatus::PartiallyRefunded,
            ],
        );
    }
}
