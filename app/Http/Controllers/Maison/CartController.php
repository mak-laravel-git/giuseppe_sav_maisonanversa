<?php

namespace App\Http\Controllers\Maison;

use App\Http\Controllers\Controller;
use App\Http\Requests\Maison\CartCheckoutRequest;
use App\Http\Requests\Maison\StoreCartItemRequest;
use App\Http\Requests\Maison\UpdateCartItemRequest;
use App\Models\CartItem;
use App\Models\Product;
use App\Services\Checkout\CartAvailability;
use App\Services\Checkout\CartCheckout;
use App\Support\CartPresenter;
use App\Support\StorefrontGates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * A member's cart. Putting something in it holds nothing back; stock and edition
 * numbers are taken when the member checks out.
 */
class CartController extends Controller
{
    public function index(Request $request, string $locale, CartPresenter $presenter): Response
    {
        return Inertia::render('maison/cart', [
            'cart' => $presenter->for($request->user()),
        ]);
    }

    public function store(StoreCartItemRequest $request, string $locale, CartAvailability $availability): RedirectResponse
    {
        $user = $request->user();
        $product = Product::query()->findOrFail($request->integer('product_id'));

        $existing = $user->cartItems()->where('product_id', $product->id)->first();
        $quantity = $product->isLimitedEdition()
            ? 1
            : ($existing?->quantity ?? 0) + $request->integer('quantity', 1);

        $problem = $availability->problem($product, $quantity, $user);

        if ($problem !== null) {
            throw ValidationException::withMessages(['cart' => $problem]);
        }

        if ($existing !== null && $product->isLimitedEdition()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('This is already in your cart.')]);

            return back();
        }

        $user->cartItems()->updateOrCreate(
            ['product_id' => $product->id],
            ['quantity' => $quantity],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Added to your cart.')]);

        return back();
    }

    public function update(UpdateCartItemRequest $request, string $locale, CartItem $cartItem, CartAvailability $availability): RedirectResponse
    {
        $this->ownCartItem($request, $cartItem);

        $quantity = $cartItem->product->isLimitedEdition() ? 1 : $request->integer('quantity');
        $problem = $availability->problem($cartItem->product, $quantity, $request->user());

        if ($problem !== null) {
            throw ValidationException::withMessages(['quantity' => $problem]);
        }

        $cartItem->update(['quantity' => $quantity]);

        return back();
    }

    public function destroy(Request $request, string $locale, CartItem $cartItem): RedirectResponse
    {
        $this->ownCartItem($request, $cartItem);

        $cartItem->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Removed from your cart.')]);

        return back();
    }

    /**
     * Takes stock and edition numbers for every line and opens one Stripe payment.
     */
    public function checkout(CartCheckoutRequest $request, string $locale, CartCheckout $cart): SymfonyResponse
    {
        if (! StorefrontGates::purchasesEnabled()) {
            throw ValidationException::withMessages([
                'checkout' => __('Reservations are temporarily paused. Please try again soon.'),
            ]);
        }

        $url = $cart->start(
            $request->user(),
            $request->cartItems(),
            $request->validated(),
            $locale,
            (array) $request->input('edition_pieces', []),
        );

        return Inertia::location($url);
    }

    /**
     * Somebody else's cart line is as good as missing.
     */
    private function ownCartItem(Request $request, CartItem $cartItem): void
    {
        abort_unless((int) $cartItem->user_id === (int) $request->user()->id, 404);
    }
}
