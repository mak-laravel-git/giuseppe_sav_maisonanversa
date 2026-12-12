<?php

namespace App\Services\Checkout;

use App\Models\GuestCart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * Finds, opens and closes the bag of a visitor without an account.
 *
 * The device keeps a random 256-bit secret in an HttpOnly, SameSite=Lax cookie
 * (Secure on https). The database keeps only its SHA-256 hash, so a leaked copy
 * of the table opens no bag. A bag is opened only when something is put in it,
 * and a visitor can open only a limited number an hour, so bots cannot fill the
 * table. The cookie is needed to hold the bag at all, so it is not a tracking
 * cookie and needs no consent.
 */
class GuestBags
{
    public const COOKIE = 'maison_bag';

    /** A secret is 32 random bytes in hex. */
    private const TOKEN_LENGTH = 64;

    /** A bag is renewed on use, but written at most this often. */
    private const RENEW_AFTER_HOURS = 6;

    /**
     * The visitor's bag, or null when they have none or it has expired.
     */
    public function find(Request $request): ?GuestCart
    {
        $token = $request->cookie(self::COOKIE);

        if (! is_string($token) || strlen($token) !== self::TOKEN_LENGTH || ! ctype_xdigit($token)) {
            return null;
        }

        $cart = GuestCart::query()
            ->where('token_hash', GuestCart::hashToken($token))
            ->where('expires_at', '>', now())
            ->first();

        if ($cart === null) {
            return null;
        }

        if ($cart->last_seen_at === null || $cart->last_seen_at->lt(now()->subHours(self::RENEW_AFTER_HOURS))) {
            $cart->forceFill([
                'last_seen_at' => now(),
                'expires_at' => now()->addDays(GuestCart::LIFETIME_DAYS),
            ])->save();

            Cookie::queue($this->cookie($request, $token));
        }

        return $cart;
    }

    /**
     * The visitor's bag, opened now when they have none.
     *
     * @throws ValidationException when this visitor has opened too many bags
     */
    public function open(Request $request): GuestCart
    {
        $existing = $this->find($request);

        if ($existing !== null) {
            return $existing;
        }

        $key = 'guest-bag:'.$request->ip();
        $limit = (int) config('maison.checkout.guest_bags_per_hour', 10);

        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw ValidationException::withMessages([
                'cart' => __('Too many attempts. Please try again later.'),
            ]);
        }

        RateLimiter::hit($key, 3600);

        $token = bin2hex(random_bytes(self::TOKEN_LENGTH / 2));

        $cart = GuestCart::query()->create([
            'token_hash' => GuestCart::hashToken($token),
            'last_seen_at' => now(),
            'expires_at' => now()->addDays(GuestCart::LIFETIME_DAYS),
        ]);

        Cookie::queue($this->cookie($request, $token));

        return $cart;
    }

    /** Tells the browser to forget its bag. */
    public function forget(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    private function cookie(Request $request, string $token): SymfonyCookie
    {
        return Cookie::make(
            name: self::COOKIE,
            value: $token,
            minutes: GuestCart::LIFETIME_DAYS * 24 * 60,
            path: '/',
            domain: null,
            secure: $request->isSecure(),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }
}
