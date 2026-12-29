<?php

namespace App\Jobs\Returns;

use App\Enums\NotificationEmailType;
use App\Mail\Returns\AdminReturnUpdateMail;
use App\Models\OrderReturn;
use App\Services\AdminMail\NotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendReturnAdminUpdateMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public OrderReturn $orderReturn) {}

    public function handle(NotificationRecipients $recipients): void
    {
        $recipients->queue(
            NotificationEmailType::Returns,
            fn (): AdminReturnUpdateMail => new AdminReturnUpdateMail($this->orderReturn),
        );
    }
}
