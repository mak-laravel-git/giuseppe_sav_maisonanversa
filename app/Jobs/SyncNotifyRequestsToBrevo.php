<?php

namespace App\Jobs;

use App\Contracts\BrevoContacts;
use App\Models\ProductNotifyRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Brings one address's place on the Brevo waiting list in step with its "notify
 * me" signups: on the list while it has any, off it once the last is withdrawn.
 * It reads the signups when it runs, so running it late or twice is harmless.
 */
class SyncNotifyRequestsToBrevo implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 60, 120];

    public function __construct(public string $email) {}

    public function handle(BrevoContacts $brevo): void
    {
        $requests = ProductNotifyRequest::query()
            ->with('product')
            ->where('email', $this->email)
            ->latest('consent_at')
            ->latest('id')
            ->get();

        if ($requests->isEmpty()) {
            $brevo->removeWaitlistContact($this->email);

            return;
        }

        $productNames = $requests
            ->map(fn (ProductNotifyRequest $notifyRequest): string => $notifyRequest->product->defaultLocaleName())
            ->unique()
            ->values()
            ->all();

        $brevo->upsertWaitlistContact($this->email, $requests->first()->locale, $productNames);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to sync a notify request to Brevo.', [
            'email' => $this->email,
            'error' => $exception?->getMessage(),
        ]);
    }
}
