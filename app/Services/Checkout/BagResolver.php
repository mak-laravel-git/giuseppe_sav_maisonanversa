<?php

namespace App\Services\Checkout;

use App\Contracts\BagOwner;
use Illuminate\Http\Request;

/**
 * Whose bag this request is about: the signed-in member's, or the guest bag of a
 * visitor without an account. Staff have no bag.
 */
class BagResolver
{
    public function __construct(private GuestBags $guests) {}

    /**
     * The bag that exists for this request, or null when there is none yet.
     */
    public function for(Request $request): ?BagOwner
    {
        $user = $request->user();

        if ($user !== null) {
            return $user->isCustomer() ? $user : null;
        }

        return $this->guests->find($request);
    }

    /**
     * The bag for this request, opening a guest bag when a visitor has none. Staff
     * get none.
     */
    public function open(Request $request): ?BagOwner
    {
        $user = $request->user();

        if ($user !== null) {
            return $user->isCustomer() ? $user : null;
        }

        return $this->guests->open($request);
    }
}
