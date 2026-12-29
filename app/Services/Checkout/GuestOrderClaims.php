<?php

namespace App\Services\Checkout;

use App\Models\GuestOrderClaim;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\User;
use App\Services\FoundingCircle\FoundingCircleRegistrar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Lets the buyer of a guest order bring it into an account.
 *
 * The link carries a random 256-bit secret; only its hash is kept. It works once,
 * for a limited time, and only for the email the order was paid with: whoever can
 * read that mailbox may attach the paid guest orders of that email to an account
 * with that email, and nobody else can.
 */
class GuestOrderClaims
{
    /** Days a link stays valid. */
    public const LIFETIME_DAYS = 30;

    public function __construct(private FoundingCircleRegistrar $registrar) {}

    /**
     * A new link for the order, replacing any earlier unused one. Null when the
     * order already belongs to a member.
     *
     * @return string The secret for the link, shown only here.
     */
    public function issue(Order $order): ?string
    {
        if ($order->user_id !== null) {
            return null;
        }

        $token = bin2hex(random_bytes(32));

        GuestOrderClaim::query()->updateOrCreate(
            ['order_id' => $order->id],
            [
                'email' => Str::lower((string) $order->email),
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(self::LIFETIME_DAYS),
                'used_at' => null,
            ],
        );

        return $token;
    }

    /**
     * The link's claim while it can still be used.
     */
    public function find(string $token): ?GuestOrderClaim
    {
        if (strlen($token) !== 64 || ! ctype_xdigit($token)) {
            return null;
        }

        return GuestOrderClaim::query()
            ->with('order')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /**
     * Adds the paid guest orders of the claim's email to the member's account and
     * spends the link. The member's email must be the one the order was paid with.
     *
     * @return int Orders added.
     *
     * @throws RuntimeException when the link is spent or the email differs
     */
    public function attach(GuestOrderClaim $claim, User $user): int
    {
        if (Str::lower((string) $user->email) !== $claim->email) {
            throw new RuntimeException('The account email is not the email of the order.');
        }

        $attached = DB::transaction(function () use ($claim, $user) {
            $locked = GuestOrderClaim::query()->whereKey($claim->id)->lockForUpdate()->first();

            if ($locked === null || $locked->used_at !== null || $locked->expires_at->isPast()) {
                throw new RuntimeException('The link is no longer valid.');
            }

            $orders = Order::query()
                ->whereNull('user_id')
                ->whereRaw('LOWER(email) = ?', [$locked->email])
                ->lockForUpdate()
                ->get()
                ->filter(fn (Order $order): bool => $order->status->isFulfillment());

            foreach ($orders as $order) {
                $order->forceFill(['user_id' => $user->id])->save();
            }

            // A return the buyer started as a guest comes along with its order.
            OrderReturn::query()
                ->whereIn('order_id', $orders->pluck('id'))
                ->whereNull('user_id')
                ->update(['user_id' => $user->id]);

            GuestOrderClaim::query()
                ->whereIn('order_id', $orders->pluck('id')->push($locked->order_id))
                ->update(['used_at' => now()]);

            return $orders;
        });

        $this->inscribeFounding($attached);

        return $attached->count();
    }

    /**
     * A founding number bought as a guest earns its Founding Circle place once the
     * buyer has an account. A place that cannot be given (the member already has
     * one) is logged for staff and does not undo the claim.
     *
     * @param  iterable<int, Order>  $orders
     */
    private function inscribeFounding(iterable $orders): void
    {
        foreach ($orders as $order) {
            $order->loadMissing('product', 'user');

            if ($order->product?->slug !== Product::FOUNDING_SLUG || $order->edition_number === null) {
                continue;
            }

            try {
                $this->registrar->inscribeFromOrder($order);
            } catch (Throwable $exception) {
                Log::warning('Founding Circle place could not be given after a guest order was claimed.', [
                    'order_id' => $order->id,
                    'user_id' => $order->user_id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }
}
