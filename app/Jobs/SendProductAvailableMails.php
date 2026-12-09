<?php

namespace App\Jobs;

use App\Enums\NotificationType;
use App\Mail\ProductAvailable;
use App\Models\Product;
use App\Models\ProductNotifyRequest;
use App\Support\MailLocale;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mails everybody still waiting for a product. A row is claimed before its mail
 * is queued, so running this twice never mails anybody twice.
 */
class SendProductAvailableMails implements ShouldQueue
{
    use Queueable;

    public function __construct(public Product $product) {}

    public function handle(): void
    {
        // The product may have been taken off sale after staff pressed the button.
        if (! $this->product->canAnnounceAvailability()) {
            return;
        }

        ProductNotifyRequest::query()
            ->where('product_id', $this->product->id)
            ->waiting()
            ->chunkById(200, function (Collection $notifyRequests): void {
                $notifyRequests->each(fn (ProductNotifyRequest $notifyRequest) => $this->mail($notifyRequest));
            });
    }

    private function mail(ProductNotifyRequest $notifyRequest): void
    {
        $claimed = ProductNotifyRequest::query()
            ->whereKey($notifyRequest->id)
            ->waiting()
            ->update(['notified_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        try {
            Mail::to($notifyRequest->email)->queue(new ProductAvailable($this->product, $notifyRequest->locale));
        } catch (Throwable $exception) {
            ProductNotifyRequest::query()->whereKey($notifyRequest->id)->update(['notified_at' => null]);

            throw $exception;
        }

        $this->notifyInApp($notifyRequest);
    }

    /**
     * A signed-in requester also gets the realtime notification. It never holds
     * the mail back: the mail is already queued.
     */
    private function notifyInApp(ProductNotifyRequest $notifyRequest): void
    {
        if ($notifyRequest->user_id === null) {
            return;
        }

        $locale = MailLocale::resolve($notifyRequest->locale);
        $name = $this->product->translated('name', $locale);

        try {
            notify_user(
                $notifyRequest->user_id,
                NotificationType::Success,
                __(':product is now available', ['product' => $name], $locale),
                __('You asked us to let you know. :product can be ordered now.', ['product' => $name], $locale),
                [
                    'link_url' => route('maison.products.show', ['locale' => $locale, 'product' => $this->product->slug]),
                    'link_label' => __('View the product', [], $locale),
                ],
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
