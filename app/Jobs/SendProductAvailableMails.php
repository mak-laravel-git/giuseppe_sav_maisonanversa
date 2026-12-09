<?php

namespace App\Jobs;

use App\Mail\ProductAvailable;
use App\Models\Product;
use App\Models\ProductNotifyRequest;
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
    }
}
