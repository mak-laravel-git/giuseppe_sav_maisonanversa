<?php

namespace App\Support;

use App\Models\CartItem;
use App\Models\User;
use App\Services\Checkout\CartAvailability;

/**
 * The cart page's props. Prices are always today's price and a line the member
 * cannot see the price of carries none, so a locked price never leaks here.
 */
class CartPresenter
{
    public function __construct(private CartAvailability $availability) {}

    /**
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     total: string,
     *     display_total: string,
     *     can_checkout: bool,
     *     purchases_enabled: bool,
     *     notice: string|null
     * }
     */
    public function for(User $user): array
    {
        $cartItems = $user->cartItems()->with('product')->get();

        $lines = $cartItems->map(fn (CartItem $item): array => $this->line($item, $user))->values();

        $payableCents = $cartItems
            ->filter(fn (CartItem $item): bool => $this->problem($item, $user) === null)
            ->sum(fn (CartItem $item): int => $item->product->amountInCents() * $item->quantity);

        $total = number_format($payableCents / 100, 2, '.', '');
        $notice = $this->availability->limitedEditionConflict($cartItems->map(fn (CartItem $item) => $item->product));

        return [
            'lines' => $lines->all(),
            'total' => $total,
            'display_total' => Money::format($total),
            'can_checkout' => $lines->isNotEmpty()
                && $notice === null
                && $lines->every(fn (array $line): bool => $line['problem'] === null)
                && StorefrontGates::purchasesEnabled(),
            'purchases_enabled' => StorefrontGates::purchasesEnabled(),
            'notice' => $notice,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(CartItem $item, User $user): array
    {
        $product = $item->product;
        $priceLock = $product->priceLockFor($user);
        $lineCents = $product->amountInCents() * $item->quantity;
        $lineAmount = number_format($lineCents / 100, 2, '.', '');

        return [
            'id' => $item->id,
            'quantity' => $item->quantity,
            'max_quantity' => $this->availability->maxQuantity($product),
            'is_limited' => $product->isLimitedEdition(),
            'problem' => $this->problem($item, $user),
            'price_lock' => $priceLock,
            'unit_amount' => $priceLock === null ? (string) $product->amount : '',
            'display_unit_amount' => $priceLock === null ? Money::format((string) $product->amount) : '',
            'display_line_amount' => $priceLock === null ? Money::format($lineAmount) : '',
            'product' => [
                'id' => $product->id,
                'slug' => $product->slug,
                'name' => $product->translated('name'),
                'cover_asset' => $product->resolvedGallery()[0] ?? null,
                'type' => $product->type->value,
            ],
        ];
    }

    private function problem(CartItem $item, User $user): ?string
    {
        return $this->availability->problem($item->product, $item->quantity, $user);
    }
}
