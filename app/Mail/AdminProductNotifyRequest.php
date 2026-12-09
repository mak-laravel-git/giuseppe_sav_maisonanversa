<?php

namespace App\Mail;

use App\Models\ProductNotifyRequest;
use App\Services\AdminMail\NotificationRecipients;
use App\Support\BrandsMaisonMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Team mail: somebody asked to hear when a coming soon product is available. */
class AdminProductNotifyRequest extends Mailable implements ShouldQueue
{
    use BrandsMaisonMail, Queueable, SerializesModels;

    public function __construct(public ProductNotifyRequest $notifyRequest)
    {
        $this->locale(NotificationRecipients::LOCALE);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('New Notify Me signup — :product', [
                'product' => $this->notifyRequest->product->translated('name', NotificationRecipients::LOCALE),
            ]),
        );
    }

    public function content(): Content
    {
        $product = $this->notifyRequest->product;

        return new Content(
            html: 'emails.admin-product-notify-request',
            with: [
                ...$this->maisonBrandData(withHomeCta: false),
                'productName' => $product->translated('name', NotificationRecipients::LOCALE),
                'email' => $this->notifyRequest->email,
                'isMember' => $this->notifyRequest->user_id !== null,
                'waitingCount' => $product->notifyRequests()->waiting()->count(),
                'listUrl' => route('admin.products.notify-requests.index', [
                    'locale' => config('maison.default_locale'),
                    'product' => $product,
                ]),
            ],
        );
    }
}
