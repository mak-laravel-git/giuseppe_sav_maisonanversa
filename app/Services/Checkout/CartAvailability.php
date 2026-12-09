<?php

namespace App\Services\Checkout;

use App\Enums\EditionPieceStatus;
use App\Models\EditionPiece;
use App\Models\Product;
use App\Models\User;
use App\Services\Edition\EditionInventory;

/**
 * Whether a product can go into a cart, and be paid for, right now. The cart page
 * and the checkout ask the same questions, so they never disagree.
 */
class CartAvailability
{
    public function __construct(private EditionInventory $inventory) {}

    /**
     * Most units of the product one cart line may hold: one for a limited edition,
     * otherwise what is in stock, up to the configured cap.
     */
    public function maxQuantity(Product $product): int
    {
        if ($product->isLimitedEdition()) {
            return 1;
        }

        return max(0, min((int) $product->stock_quantity, (int) config('maison.checkout.cart_max_quantity', 10)));
    }

    /**
     * Why the buyer cannot have this many of the product, or null when they can.
     * The text is already translated and safe to show.
     */
    public function problem(Product $product, int $quantity, ?User $user): ?string
    {
        if (! $product->isPurchasableBy($user)) {
            return __('This product is not available for checkout yet.');
        }

        if ($product->isLimitedEdition()) {
            return $this->limitedEditionIsOut($product, $user)
                ? __(':product is sold out.', ['product' => $product->translated('name')])
                : null;
        }

        $inStock = (int) $product->stock_quantity;

        if ($inStock < 1) {
            return __(':product is sold out.', ['product' => $product->translated('name')]);
        }

        if ($inStock < $quantity) {
            return __('Only :count of :product left.', [
                'count' => $inStock,
                'product' => $product->translated('name'),
            ]);
        }

        return null;
    }

    /**
     * An order holds one edition number, so only one limited edition can be paid
     * for at a time. Null when the products are fine together.
     *
     * @param  iterable<Product>  $products
     */
    public function limitedEditionConflict(iterable $products): ?string
    {
        $limited = collect($products)->filter(fn (Product $product): bool => $product->isLimitedEdition());

        return $limited->count() > 1
            ? __('Limited editions are bought one at a time. Remove one of them from your cart to continue.')
            : null;
    }

    /**
     * A number the buyer already holds does not count as gone: the pieces left for
     * everybody else may be none while the buyer still has theirs.
     */
    private function limitedEditionIsOut(Product $product, ?User $user): bool
    {
        if ($this->inventory->snapshot($product)['available'] > 0) {
            return false;
        }

        return $user === null || ! EditionPiece::query()
            ->where('product_id', $product->id)
            ->where('status', EditionPieceStatus::Reserved)
            ->where('reserved_by_user_id', $user->id)
            ->exists();
    }
}
