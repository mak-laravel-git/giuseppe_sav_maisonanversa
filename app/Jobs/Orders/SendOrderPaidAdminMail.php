<?php

namespace App\Jobs\Orders;

use App\Enums\NotificationEmailType;
use App\Mail\Orders\AdminNewOrderNotification;
use App\Models\Order;
use App\Services\AdminMail\NotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendOrderPaidAdminMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public Order $order) {}

    public function handle(NotificationRecipients $recipients): void
    {
        $recipients->queue(
            NotificationEmailType::Orders,
            fn (): AdminNewOrderNotification => new AdminNewOrderNotification($this->order),
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Failed to send order paid admin mail.', [
            'order_id' => $this->order->id,
            'error' => $exception?->getMessage(),
        ]);
    }
}
