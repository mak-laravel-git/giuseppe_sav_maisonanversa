<?php

namespace App\Console\Commands\Checkout;

use App\Enums\OrderStatus;
use App\Models\GuestCart;
use App\Models\GuestOrderClaim;
use App\Services\Checkout\GuestBagMerger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('checkout:purge-expired-guest-bags')]
#[Description('Remove guest bags that were not used for 30 days, give their numbers back and drop old unused account links')]
class PurgeExpiredGuestBags extends Command
{
    /** Days an expired, unused account link is kept before it is deleted. */
    private const STALE_CLAIM_DAYS = 60;

    public function handle(GuestBagMerger $bags): int
    {
        $purged = 0;

        GuestCart::query()
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->each(function (GuestCart $bag) use ($bags, &$purged): void {
                // A bag with an unpaid order is still paying; that order's own hold
                // ends it first.
                if ($bag->orders()->where('status', OrderStatus::Incomplete)->exists()) {
                    return;
                }

                $bags->discard($bag);
                $bag->delete();
                $purged++;
            });

        $claims = GuestOrderClaim::query()
            ->whereNull('used_at')
            ->where('expires_at', '<', now()->subDays(self::STALE_CLAIM_DAYS))
            ->delete();

        $this->info("Purged {$purged} expired guest bags and {$claims} old account links.");

        return self::SUCCESS;
    }
}
