<?php

namespace App\Mail\Returns;

use App\Enums\ReturnStatus;
use App\Models\OrderReturn;
use App\Support\BrandsMaisonMail;
use App\Support\MailLocale;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the team that the customer cancelled a return or sent the parcel.
 */
class AdminReturnUpdateMail extends Mailable
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public OrderReturn $orderReturn)
    {
        $this->locale(MailLocale::resolve(null));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->heading().' · '.$this->orderReturn->number,
        );
    }

    public function content(): Content
    {
        $this->orderReturn->loadMissing('order', 'user');

        return new Content(
            html: 'emails.returns.a2-admin-update',
            with: [
                ...$this->maisonBrandData(withHomeCta: false),
                'heading' => $this->heading(),
                'adminUrl' => route('admin.returns.show', [
                    'locale' => MailLocale::resolve(null),
                    'orderReturn' => $this->orderReturn->id,
                ]),
            ],
        );
    }

    private function heading(): string
    {
        return $this->orderReturn->status === ReturnStatus::Cancelled
            ? __('Return cancelled by customer')
            : __('Return parcel is on its way');
    }
}
