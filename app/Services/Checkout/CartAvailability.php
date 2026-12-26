<?php

namespace App\Services\Checkout;

use App\Contracts\BagOwner;
use App\Enums\EditionPieceStatus;
use App\Models\EditionPiece;
use App\Models\Product;
use App\Models\ProductVariant;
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
    public function maxQuantity(Product $product, ?ProductVariant $variant = null): int
    {
        if ($product->isLimitedEdition()) {
            return 1;
        }

        return max(0, min($this->inStock($product, $variant), $this->cap()));
    }

    /**
     * Why the quantity cannot go up any further, or null while it can. Silent for
     * a limited edition, which has no quantity to raise, and when the line already
     * asks for more than there is: `problem()` explains that.
     */
    public function limitMessage(Product $product, int $quantity, ?ProductVariant $variant = null): ?string
    {
        if ($product->isLimitedEdition() || $quantity !== $this->maxQuantity($product, $variant)) {
            return null;
        }

        $inStock = $this->inStock($product, $variant);

        return $inStock > $this->cap()
            ? __('Maximum :count per order.', ['count' => $this->cap()])
            : __('Only :count available.', ['count' => $inStock]);
    }

    private function inStock(Product $product, ?ProductVariant $variant): int
    {
        if ($product->isBundle()) {
            return $product->stockOnHand();
        }

        return $variant !== null ? (int) $variant->stock_quantity : (int) $product->stock_quantity;
    }

    private function cap(): int
    {
        return (int) config('maison.checkout.cart_max_quantity', 10);
    }

    /**
     * Why the buyer cannot have this many of the product, or null when they can.
     * The text is already translated and safe to show.
     */
    public function problem(Product $product, int $quantity, ?BagOwner $owner, ?ProductVariant $variant = null): ?string
    {
        if (! $product->isPurchasableBy($owner?->asUser())) {
            return __('This product is not available for checkout yet.');
        }

        $variantProblem = $this->variantProblem($product, $variant);

        if ($variantProblem !== null) {
            return $variantProblem;
        }

        if ($product->isLimitedEdition()) {
            return $this->limitedEditionIsOut($product, $owner)
                ? __(':product is sold out.', ['product' => $product->translated('name')])
                : null;
        }

        if ($product->isBundle()) {
            if ($product->bundleItems()->doesntExist()) {
                return __(':product is sold out.', ['product' => $product->translated('name')]);
            }

            $inStock = $product->stockOnHand();
            $name = $product->translated('name');

            if ($inStock < 1) {
                return __(':product is sold out.', ['product' => $name]);
            }

            if ($inStock < $quantity) {
                return __('Only :count of :product left.', ['count' => $inStock, 'product' => $name]);
            }

            return null;
        }

        $inStock = $variant !== null ? (int) $variant->stock_quantity : (int) $product->stock_quantity;
        $name = $variant !== null
            ? $product->translated('name').' · '.$variant->label()
            : $product->translated('name');

        if ($inStock < 1) {
            return __(':product is sold out.', ['product' => $name]);
        }

        if ($inStock < $quantity) {
            return __('Only :count of :product left.', ['count' => $inStock, 'product' => $name]);
        }

        return null;
    }

    /**
     * A product with options needs one of its own options; a product without
     * options takes none.
     */
    private function variantProblem(Product $product, ?ProductVariant $variant): ?string
    {
        if ($variant !== null && (int) $variant->product_id !== (int) $product->id) {
            return __('Please choose an option.');
        }

        if ($product->hasVariants() && $variant === null) {
            return __('Please choose an option.');
        }

        if (! $product->hasVariants() && $variant !== null) {
            return __('Please choose an option.');
        }

        return null;
    }

    /**
     * Whether the buyer may have this edition number: it is for sale and either
     * free or already held by them.
     */
    public function pieceIsChoosable(BagOwner $owner, Product $product, int $pieceId): bool
    {
        if ($pieceId < 1) {
            return false;
        }

        $piece = EditionPiece::query()
            ->whereKey($pieceId)
            ->where('product_id', $product->id)
            ->first();

        return $piece !== null
            && ! $piece->isArchive()
            && ($piece->status === EditionPieceStatus::Available || $piece->isHeldBy($owner));
    }

    /**
     * A number the buyer already holds does not count as gone: the pieces left for
     * everybody else may be none while the buyer still has theirs.
     */
    private function limitedEditionIsOut(Product $product, ?BagOwner $owner): bool
    {
        if ($this->inventory->snapshot($product)['available'] > 0) {
            return false;
        }

        return $owner === null || ! EditionPiece::query()
            ->where('product_id', $product->id)
            ->where('status', EditionPieceStatus::Reserved)
            ->where($owner->holdColumn(), $owner->bagOwnerKey())
            ->exists();
    }
}
