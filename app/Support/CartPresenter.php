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
     *     purchases_enabled: bool
     * }
     */
    public function for(User $user): array
    {
        $cartItems = $user->cartItems()->with(['product', 'editionPiece'])->get();

        $lines = $cartItems->map(fn (CartItem $item): array => $this->line($item, $user))->values();

        $payableCents = $cartItems
            ->filter(fn (CartItem $item): bool => $this->problem($item, $user) === null)
            ->sum(fn (CartItem $item): int => $item->product->amountInCents() * $item->quantity);

        $total = number_format($payableCents / 100, 2, '.', '');

        return [
            'lines' => $lines->all(),
            'total' => $total,
            'display_total' => Money::format($total),
            'can_checkout' => $lines->isNotEmpty()
                && $lines->every(fn (array $line): bool => $line['problem'] === null)
                && StorefrontGates::purchasesEnabled(),
            'purchases_enabled' => StorefrontGates::purchasesEnabled(),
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
            'edition' => $this->pickedEdition($item, $user),
            'edition_lost' => $item->edition_piece_id !== null && $this->pickedEdition($item, $user) === null,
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

    /**
     * The number the member picked, while they can still have it. A number that
     * was taken or let go in the meantime is no longer shown as chosen.
     *
     * @return array{piece_id: int, label: string}|null
     */
    private function pickedEdition(CartItem $item, User $user): ?array
    {
        $piece = $item->editionPiece;

        if ($piece === null || ! $this->availability->pieceIsChoosable($user, $item->product, $piece->id)) {
            return null;
        }

        return ['piece_id' => $piece->id, 'label' => (string) $piece->edition_number];
    }

    private function problem(CartItem $item, User $user): ?string
    {
        return $this->availability->problem($item->product, $item->quantity, $user);
    }
}
