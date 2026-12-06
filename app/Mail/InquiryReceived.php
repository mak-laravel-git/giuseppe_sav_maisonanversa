<?php

namespace App\Mail;

use App\Enums\InquiryType;
use App\Models\Inquiry;
use App\Support\BrandsMaisonMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * The notification to the House's own mailbox. The team reads Dutch, so this mail
 * is always Dutch whatever language the visitor wrote in; the visitor's language
 * is shown in the body so the team knows which language to answer in.
 */
class InquiryReceived extends Mailable implements ShouldQueue
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public const LOCALE = 'nl';

    public function __construct(public Inquiry $inquiry)
    {
        $this->locale(self::LOCALE);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->mailSubject(),
            replyTo: [new Address($this->inquiry->email, $this->singleLine($this->inquiry->name))],
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.inquiry-received',
            with: $this->maisonBrandData(withHomeCta: false),
        );
    }

    /**
     * A "Write to us" message reads "Contact — Mijn bestelling — Marie Dupont" in
     * the House's mailbox, so the sender and the subject can be told apart at a
     * glance.
     */
    private function mailSubject(): string
    {
        if ($this->inquiry->type === InquiryType::Contact && $this->inquiry->topic !== null) {
            return implode(' — ', [
                InquiryType::Contact->subject(),
                __($this->inquiry->topic->label(), [], self::LOCALE),
                Str::limit($this->singleLine($this->inquiry->name), 60, '…'),
            ]);
        }

        return $this->inquiry->subject
            ?: __('New :type request', [
                'type' => $this->inquiry->type->value,
            ]);
    }

    /**
     * Header values must never carry a line break, whatever the visitor typed.
     */
    private function singleLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
