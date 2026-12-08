<?php

namespace App\Jobs\Returns;

use App\Enums\NotificationEmailType;
use App\Mail\Returns\AdminReturnRequestMail;
use App\Models\OrderReturn;
use App\Services\AdminMail\NotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendReturnAdminRequestMail implements ShouldQueue
{
    use Queueable;

    public function __construct(public OrderReturn $orderReturn) {}

    public function handle(NotificationRecipients $recipients): void
    {
        $recipients->queue(
            NotificationEmailType::Returns,
            fn (): AdminReturnRequestMail => new AdminReturnRequestMail($this->orderReturn),
        );
    }
}
