<?php

namespace App\Services\Stripe;

use Laravel\Cashier\Cashier;
use Throwable;

class CheckoutSessionExpirer
{
    /**
     * Best-effort expire an open Stripe Checkout session so a late payment cannot complete.
     */
    public function expire(?string $sessionId): void
    {
        if (! filled($sessionId) || ! filled(config('cashier.secret'))) {
            return;
        }

        try {
            Cashier::stripe()->checkout->sessions->expire($sessionId);
        } catch (Throwable) {
            // Session may already be expired, completed, or unreachable.
        }
    }

    /**
     * Expire a session and say whether it can no longer be paid. False when it
     * was already completed, or Stripe could not tell us.
     */
    public function expireAndConfirm(?string $sessionId): bool
    {
        if (! filled($sessionId) || ! filled(config('cashier.secret'))) {
            return true;
        }

        try {
            Cashier::stripe()->checkout->sessions->expire($sessionId);

            return true;
        } catch (Throwable) {
            try {
                return Cashier::stripe()->checkout->sessions->retrieve($sessionId)->status === 'expired';
            } catch (Throwable) {
                return false;
            }
        }
    }
}
