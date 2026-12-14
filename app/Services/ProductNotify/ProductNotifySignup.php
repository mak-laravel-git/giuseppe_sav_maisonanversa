<?php

namespace App\Services\ProductNotify;

use App\Enums\SubscriberSource;
use App\Jobs\SendProductNotifyRequestAlerts;
use App\Jobs\SyncNotifyRequestsToBrevo;
use App\Mail\ProductNotifyConfirmation;
use App\Models\Product;
use App\Models\ProductNotifyRequest;
use App\Services\Newsletter\HeritageLetterSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ProductNotifySignup
{
    public function __construct(private HeritageLetterSubscription $heritageLetter) {}

    /**
     * Signing up twice changes nothing and tells nobody. Somebody who was told
     * before, and asks again because the product is coming soon again, waits again.
     */
    public function signUp(Product $product, string $email, bool $joinHeritageLetter, Request $request, string $locale): ProductNotifyRequest
    {
        $email = Str::lower($email);
        $user = $request->user();

        $notifyRequest = ProductNotifyRequest::query()->firstOrCreate(
            ['product_id' => $product->id, 'email' => $email],
            [
                'user_id' => $user?->isCustomer() ? $user->id : null,
                'locale' => $locale,
                'consent_at' => now(),
                'consent_ip' => $request->ip(),
            ],
        );

        if ($notifyRequest->wasRecentlyCreated) {
            Mail::to($notifyRequest->email)->queue(new ProductNotifyConfirmation($notifyRequest));
            SendProductNotifyRequestAlerts::dispatch($notifyRequest)->afterCommit();
            SyncNotifyRequestsToBrevo::dispatch($notifyRequest->email)->afterCommit();
        } elseif ($notifyRequest->notified_at !== null) {
            $notifyRequest->update([
                'notified_at' => null,
                'locale' => $locale,
                'consent_at' => now(),
                'consent_ip' => $request->ip(),
            ]);
            SyncNotifyRequestsToBrevo::dispatch($notifyRequest->email)->afterCommit();
        }

        if ($joinHeritageLetter) {
            $this->heritageLetter->subscribe(
                ['email' => $email, 'source' => SubscriberSource::NotifyMe->value],
                $request,
                $locale,
            );
        }

        return $notifyRequest;
    }
}
