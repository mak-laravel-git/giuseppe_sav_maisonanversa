<?php

namespace App\Jobs;

use App\Mail\GuestAccountInvitation;
use App\Models\Order;
use App\Services\Checkout\GuestOrderClaims;
use App\Support\TransactionalMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mails the buyer of a guest order the link to open an account. The secret is made
 * here and goes straight into the mail, never into the queue.
 */
class SendGuestAccountInvitation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public Order $order) {}

    public function handle(GuestOrderClaims $claims): void
    {
        $order = $this->order->fresh();

        if ($order === null || $order->user_id !== null || ! $order->status->isFulfillment()) {
            return;
        }

        $token = $claims->issue($order);

        if ($token === null) {
            return;
        }

        TransactionalMail::to($order->email)->send(new GuestAccountInvitation($order, $token));
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to send the guest account invitation.', [
            'order_id' => $this->order->id,
            'error' => $exception?->getMessage(),
        ]);
    }
}
