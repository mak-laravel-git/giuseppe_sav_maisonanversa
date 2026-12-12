<?php

namespace App\Console\Commands\Checkout;

use App\Services\Checkout\OrderFulfillment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('checkout:release-unpaid-orders')]
#[Description('Cancel orders that were not paid in time and put their stock and edition numbers back on sale')]
class ReleaseUnpaidOrders extends Command
{
    public function handle(OrderFulfillment $fulfillment): int
    {
        $released = $fulfillment->releaseUnpaidOrders();

        $this->info("Released {$released} unpaid orders.");

        return self::SUCCESS;
    }
}
