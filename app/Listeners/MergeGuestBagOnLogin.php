<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\Checkout\GuestBagMerger;
use App\Services\Checkout\GuestBags;
use Illuminate\Auth\Events\Login;

/**
 * A visitor who logs in or registers keeps what they put in their guest bag.
 */
class MergeGuestBagOnLogin
{
    public function __construct(
        private GuestBags $guests,
        private GuestBagMerger $merger,
    ) {}

    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user instanceof User) {
            return;
        }

        $guest = $this->guests->find(request());

        if ($guest === null) {
            return;
        }

        if ($user->isCustomer()) {
            $this->merger->merge($guest, $user);
        } else {
            $this->merger->discard($guest);
        }

        $this->guests->forget();
    }
}
