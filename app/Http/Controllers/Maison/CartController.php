<?php

namespace App\Http\Controllers\Maison;

use App\Contracts\BagOwner;
use App\Exceptions\EditionUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Maison\CartCheckoutRequest;
use App\Http\Requests\Maison\StoreCartItemRequest;
use App\Http\Requests\Maison\UpdateCartGiftRequest;
use App\Http\Requests\Maison\UpdateCartItemRequest;
use App\Models\CartItem;
use App\Models\GuestCart;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Checkout\BagResolver;
use App\Services\Checkout\CartAvailability;
use App\Services\Checkout\CartCheckout;
use App\Services\Edition\EditionAllocator;
use App\Support\CartPresenter;
use App\Support\StorefrontGates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * A member's bag. A limited edition's number is held for them from the moment it
 * goes in, for the hold time and no longer. Everything else holds nothing until
 * they check out.
 */
class CartController extends Controller
{
    public function __construct(private BagResolver $bags) {}

    /**
     * The checkout page: the bag's lines once more, the delivery details and the
     * way to payment.
     */
    public function index(Request $request, string $locale, CartPresenter $presenter): Response
    {
        $owner = $this->bags->for($request);

        abort_if($owner === null && $request->user() !== null, 403);

        return Inertia::render('maison/cart', [
            'cart' => $owner !== null ? $presenter->for($owner) : $presenter->empty(),
        ]);
    }

    public function store(StoreCartItemRequest $request, string $locale, CartAvailability $availability, EditionAllocator $allocator): RedirectResponse
    {
        $this->guardPurchasesOpen();

        $product = Product::query()->findOrFail($request->integer('product_id'));
        $owner = $this->bagToFill($request);

        $pieceId = $product->isLimitedEdition() ? $request->integer('edition_piece_id') : 0;
        $variant = $this->chosenVariant($product, $request->integer('product_variant_id'));

        if ($product->isLimitedEdition() && $pieceId === 0) {
            throw ValidationException::withMessages(['cart' => __('Please choose an available edition number.')]);
        }

        // Resolve add-ons before writing any line, so a missing option cannot leave
        // the parent in the bag alone.
        $addonLines = $this->resolvedAddonLines($request, $product, $owner, $availability);

        DB::transaction(function () use ($owner, $product, $request, $variant, $pieceId, $availability, $allocator, $addonLines): void {
            $this->putInBag(
                $owner,
                $product,
                $request->integer('quantity', 1),
                $variant,
                $pieceId,
                $availability,
                $allocator,
            );

            foreach ($addonLines as $line) {
                $this->putInBag($owner, $line['product'], 1, $line['variant'], 0, $availability, null);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Added to your bag.')]);

        return back();
    }

    /**
     * Optional extras chosen on the product page. Validated fully before the parent
     * line is written so a bad add-on choice cannot partially fill the bag.
     *
     * @return list<array{product: Product, variant: ProductVariant|null}>
     */
    private function resolvedAddonLines(
        StoreCartItemRequest $request,
        Product $parent,
        BagOwner $owner,
        CartAvailability $availability,
    ): array {
        $addonIds = array_values(array_unique(array_map(intval(...), $request->input('addon_product_ids', []))));

        if ($addonIds === []) {
            return [];
        }

        $allowed = $parent->addonLinks()->pluck('addon_product_id')->map(fn ($id): int => (int) $id)->all();
        $variantsByAddon = $request->input('addon_variants', []);
        $lines = [];

        foreach ($addonIds as $addonId) {
            if (! in_array($addonId, $allowed, true)) {
                throw ValidationException::withMessages([
                    'addon_product_ids' => __('That add-on is not offered with this product.'),
                ]);
            }

            $addon = Product::query()->find($addonId);

            if ($addon === null || ! $addon->isSimple()) {
                throw ValidationException::withMessages([
                    'addon_product_ids' => __('That add-on is not available.'),
                ]);
            }

            $variantId = is_array($variantsByAddon) ? (int) ($variantsByAddon[(string) $addonId] ?? $variantsByAddon[$addonId] ?? 0) : 0;
            $variant = $this->chosenVariant($addon, $variantId);

            $problem = $availability->problem($addon, 1, $owner, $variant);

            if ($problem !== null) {
                throw ValidationException::withMessages(['cart' => $problem]);
            }

            $lines[] = ['product' => $addon, 'variant' => $variant];
        }

        return $lines;
    }

    /**
     * Puts one product line in the bag (or raises quantity when it is already there).
     */
    private function putInBag(
        BagOwner $owner,
        Product $product,
        int $addQuantity,
        ?ProductVariant $variant,
        int $pieceId,
        CartAvailability $availability,
        ?EditionAllocator $allocator,
    ): void {
        $lineKey = $pieceId > 0 ? $pieceId : -1 * (int) $variant?->id;

        $existing = $owner->cartItems()
            ->where('product_id', $product->id)
            ->where('line_key', $lineKey)
            ->first();

        $quantity = $product->isLimitedEdition()
            ? 1
            : ($existing?->quantity ?? 0) + max(1, $addQuantity);

        $problem = $availability->problem($product, $quantity, $owner, $variant);

        if ($problem !== null) {
            throw ValidationException::withMessages(['cart' => $problem]);
        }

        if ($existing !== null && $product->isLimitedEdition()) {
            return;
        }

        if ($pieceId > 0 && $allocator !== null) {
            $this->holdNumber($allocator, $owner, $product, $pieceId, 'cart');
        }

        $owner->cartItems()->updateOrCreate(
            ['product_id' => $product->id, 'line_key' => $lineKey],
            [
                'quantity' => $quantity,
                'seen_unit_amount' => $variant?->unitAmount() ?? $product->amount,
                'product_variant_id' => $variant?->id,
            ] + ($pieceId > 0 ? ['edition_piece_id' => $pieceId] : []),
        );
    }

    public function update(UpdateCartItemRequest $request, string $locale, CartItem $cartItem, CartAvailability $availability, EditionAllocator $allocator): RedirectResponse
    {
        $owner = $this->ownCartItem($request, $cartItem);

        $product = $cartItem->product;
        $quantity = $product->isLimitedEdition() ? 1 : ($request->has('quantity') ? $request->integer('quantity') : $cartItem->quantity);
        $problem = $availability->problem($product, $quantity, $owner, $cartItem->variant);

        if ($problem !== null) {
            throw ValidationException::withMessages(['quantity' => $problem]);
        }

        $attributes = ['quantity' => $quantity];

        if ($product->isLimitedEdition() && $request->has('edition_piece_id')) {
            $pieceId = $request->integer('edition_piece_id');
            $previousPieceId = $cartItem->edition_piece_id;

            if ($pieceId !== (int) $previousPieceId) {
                $taken = $owner->cartItems()
                    ->where('product_id', $product->id)
                    ->where('line_key', $pieceId)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages(['edition_piece_id' => __('This is already in your bag.')]);
                }

                $this->holdNumber($allocator, $owner, $product, $pieceId, 'edition_piece_id');

                if ($previousPieceId !== null) {
                    $allocator->releaseHoldOf($owner, (int) $previousPieceId);
                }
            }

            $attributes['edition_piece_id'] = $pieceId;
        }

        $cartItem->update($attributes);

        return back();
    }

    public function destroy(Request $request, string $locale, CartItem $cartItem, EditionAllocator $allocator): RedirectResponse
    {
        $owner = $this->ownCartItem($request, $cartItem);

        if ($cartItem->edition_piece_id !== null) {
            $allocator->releaseHoldOf($owner, (int) $cartItem->edition_piece_id);
        }

        $cartItem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed from your bag.')]);

        return back();
    }

    /**
     * Saves whether the bag is a gift and what the handwritten card says.
     */
    public function gift(UpdateCartGiftRequest $request, string $locale): RedirectResponse
    {
        $isGift = $request->boolean('is_gift');
        $message = $isGift ? trim((string) $request->input('message', '')) : '';

        $this->ownerOrFail($request)->cartGift()->updateOrCreate([], [
            'is_gift' => $isGift,
            'message' => $message !== '' ? $message : null,
        ]);

        return back();
    }

    /**
     * Takes stock and edition numbers for every line and opens one Stripe payment.
     */
    public function checkout(CartCheckoutRequest $request, string $locale, CartCheckout $cart): SymfonyResponse
    {
        $this->guardPurchasesOpen('checkout');

        $owner = $this->ownerOrFail($request);
        $gift = $owner->cartGift;

        $url = $cart->start(
            $owner,
            $request->cartItems(),
            [
                ...$request->validated(),
                'gift_wrap' => (bool) $gift?->is_gift,
                'gift_message' => $gift?->is_gift ? $gift->message : null,
            ],
            $locale,
            (array) $request->input('edition_pieces', []),
        );

        return Inertia::location($url);
    }

    /**
     * The option the request names, which must belong to the product. A product
     * with options needs one; a product without takes none.
     *
     * @throws ValidationException
     */
    private function chosenVariant(Product $product, int $variantId): ?ProductVariant
    {
        if ($variantId === 0) {
            return null;
        }

        return ProductVariant::query()
            ->whereKey($variantId)
            ->where('product_id', $product->id)
            ->first()
            ?? throw ValidationException::withMessages(['cart' => __('Please choose an option.')]);
    }

    /**
     * @throws ValidationException
     */
    private function guardPurchasesOpen(string $field = 'cart'): void
    {
        if (! StorefrontGates::purchasesEnabled()) {
            throw ValidationException::withMessages([
                $field => __('Reservations are temporarily paused. Please try again soon.'),
            ]);
        }
    }

    /**
     * Holds the number for the member, or says it can no longer be had.
     *
     * @throws ValidationException
     */
    private function holdNumber(EditionAllocator $allocator, BagOwner $owner, Product $product, int $pieceId, string $field): void
    {
        $allocator->releaseExpiredHolds();

        try {
            $allocator->holdForUser($owner, $product, $pieceId, keepOthers: true);
        } catch (EditionUnavailableException) {
            throw ValidationException::withMessages([
                $field => __('This edition number is no longer available. Please choose another.'),
            ]);
        }
    }

    /**
     * The bag a put-in-bag request goes to: the member's, or a guest bag opened
     * now. A guest bag stops growing at the configured number of lines.
     *
     * @throws ValidationException
     */
    private function bagToFill(Request $request): BagOwner
    {
        $owner = $this->bags->open($request);

        abort_if($owner === null, 403);

        $cap = (int) config('maison.checkout.guest_bag_max_lines', 25);

        if ($owner instanceof GuestCart && $owner->cartItems()->count() >= $cap) {
            throw ValidationException::withMessages([
                'cart' => __('Your bag is full. Please check out or log in to add more.'),
            ]);
        }

        return $owner;
    }

    /**
     * The bag that must already exist for this request.
     */
    private function ownerOrFail(Request $request): BagOwner
    {
        $owner = $this->bags->for($request);

        abort_if($owner === null, $request->user() !== null ? 403 : 404);

        return $owner;
    }

    /**
     * Somebody else's cart line is as good as missing.
     */
    private function ownCartItem(Request $request, CartItem $cartItem): BagOwner
    {
        $owner = $this->ownerOrFail($request);

        abort_unless(
            $cartItem->getAttribute($owner->bagOwnerColumn()) !== null
                && (int) $cartItem->getAttribute($owner->bagOwnerColumn()) === $owner->bagOwnerKey(),
            404,
        );

        return $owner;
    }
}
