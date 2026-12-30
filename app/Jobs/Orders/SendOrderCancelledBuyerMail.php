<?php

namespace App\Jobs\Orders;

use App\Mail\Orders\OrderCancelled;
use App\Models\Order;
use App\Support\MailLocale;
use App\Support\TransactionalMail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendOrderCancelledBuyerMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public Order $order) {}

    public function handle(): void
    {
        TransactionalMail::to($this->order->email)
            ->locale(MailLocale::resolve($this->order->locale))
            ->send(new OrderCancelled($this->order));
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to send order cancelled buyer mail.', [
            'order_id' => $this->order->id,
            'error' => $exception?->getMessage(),
        ]);
    }
}
