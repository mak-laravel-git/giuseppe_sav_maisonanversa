<?php

use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Enums\PriceVisibility;
use App\Jobs\Orders\SendOrderPaidAdminMail;
use App\Jobs\Orders\SendOrderPaidBuyerMail;
use App\Jobs\SyncOrderToBrevo;
use App\Models\CartItem;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Checkout\ProductCheckout;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\LimitedEditionLedger;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Mockery\MockInterface;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function cartProduct(array $attributes = []): Product
{
    return Product::factory()->create(['stock_quantity' => 5, ...$attributes]);
}

function secondLimitedProduct(int $total = 6): Product
{
    $product = Product::factory()->limitedEdition($total)->create(['amount' => '120.00']);
    app(LimitedEditionLedger::class)->sync($product);

    return $product;
}

function pieceOf(Product $product, int $number): EditionPiece
{
    return EditionPiece::query()
        ->where('product_id', $product->id)
        ->where('edition_number', $product->formatEditionLabel($number))
        ->firstOrFail();
}

function putInCart(User $user, Product $product, int $quantity = 1): CartItem
{
    return CartItem::factory()->for($user)->for($product)->create(['quantity' => $quantity]);
}

/** @param array<string, mixed> $overrides */
function cartDetails(array $overrides = []): array
{
    return [...Arr::except(checkoutPayload(), ['edition_piece_id']), ...$overrides];
}

/**
 * @param  list<array{url: string, session_id: string}>  $sessions  One per checkout.
 */
function fakeCartStripe(array $sessions = [['url' => 'https://checkout.stripe.com/c/pay/cart', 'session_id' => 'cs_test_cart']]): void
{
    test()->mock(ProductCheckout::class, function (MockInterface $mock) use ($sessions): void {
        $mock->shouldReceive('create')->andReturnValues($sessions);
    });
}

test('a member puts a stock product in the cart and nothing is held for it', function () {
    $user = actingAsCheckoutUser();
    $product = cartProduct(['stock_quantity' => 3]);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'quantity' => 2])
        ->assertSessionHasNoErrors();

    expect(CartItem::query()->sole())->user_id->toBe($user->id)->quantity->toBe(2)
        ->and($product->fresh()->stock_quantity)->toBe(3);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasNoErrors();
    expect(CartItem::query()->sole()->quantity)->toBe(3);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasErrors('cart');
    expect(CartItem::query()->sole()->quantity)->toBe(3);
});

test('a limited edition is one line and keeps no number until checkout', function () {
    actingAsCheckoutUser();
    $product = secondLimitedProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'quantity' => 3]);
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id]);

    expect(CartItem::query()->sole()->quantity)->toBe(1)
        ->and(EditionPiece::query()->where('product_id', $product->id)->where('status', '!=', EditionPieceStatus::Available)->count())->toBe(0);
});

test('a product that cannot be bought does not go in the cart', function (array $attributes) {
    actingAsCheckoutUser();
    $product = cartProduct($attributes);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasErrors();

    expect(CartItem::query()->count())->toBe(0);
})->with([
    'coming soon' => [['status' => 'coming_soon']],
    'archived' => [['status' => 'archived']],
    'unpublished' => [['is_published' => false]],
    'price on request' => [['price_visibility' => PriceVisibility::Hidden]],
    'sold out' => [['stock_quantity' => 0]],
]);

test('only a signed-in member has a cart', function () {
    $product = cartProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertRedirect();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->post(localized('maison.cart.store'), ['product_id' => $product->id])
        ->assertForbidden();

    expect(CartItem::query()->count())->toBe(0);
});

test('a member changes and removes their own lines and nobody else\'s', function () {
    $user = actingAsCheckoutUser();
    $line = putInCart($user, cartProduct(['stock_quantity' => 4]));
    $strangers = putInCart(User::factory()->create(), cartProduct());

    $this->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['quantity' => 3])
        ->assertSessionHasNoErrors();
    expect($line->fresh()->quantity)->toBe(3);

    $this->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['quantity' => 9])
        ->assertSessionHasErrors('quantity');
    expect($line->fresh()->quantity)->toBe(3);

    $this->patch(localized('maison.cart.update', ['cartItem' => $strangers->id]), ['quantity' => 2])->assertNotFound();
    $this->delete(localized('maison.cart.destroy', ['cartItem' => $strangers->id]))->assertNotFound();
    expect($strangers->fresh()->quantity)->toBe(1);

    $this->delete(localized('maison.cart.destroy', ['cartItem' => $line->id]))->assertRedirect();
    $this->assertModelMissing($line);
});

test('checking out holds every line at once and opens one payment', function () {
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $accessory = cartProduct(['stock_quantity' => 5]);
    $other = cartProduct(['stock_quantity' => 4, 'amount' => '10.50']);
    putInCart($user, $accessory, 2);
    putInCart($user, $other);
    putInCart($user, $founding);
    $foundingPiece = pieceOf($founding, 12);
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails([
        'edition_pieces' => [$founding->id => $foundingPiece->id],
    ]))->assertRedirect('https://checkout.stripe.com/c/pay/cart');

    $order = Order::query()->sole();

    expect($order)
        ->product_id->toBe($founding->id)
        ->status->toBe(OrderStatus::Incomplete)
        ->amount->toBe('459.48')
        ->edition_piece_id->toBe($foundingPiece->id)
        ->stripe_checkout_session_id->toBe('cs_test_cart')
        ->and($order->items)->toHaveCount(3)
        ->and($order->items->firstWhere('product_id', $founding->id))
        ->quantity->toBe(1)->unit_amount->toBe('249.00')->edition_piece_id->toBe($foundingPiece->id)
        ->and($order->items->firstWhere('product_id', $accessory->id))
        ->quantity->toBe(2)->unit_amount->toBe('99.99')
        ->and($order->items->firstWhere('product_id', $other->id))
        ->quantity->toBe(1)->unit_amount->toBe('10.50')
        ->and($order->payments()->sole()->amount)->toBe('459.48')
        ->and($foundingPiece->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBe($order->id)
        ->and($accessory->fresh()->stock_quantity)->toBe(3)
        ->and($other->fresh()->stock_quantity)->toBe(3)
        ->and($user->cartItems()->count())->toBe(3);
});

function twoEditionCart(): array
{
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $second = secondLimitedProduct();
    $accessory = cartProduct(['stock_quantity' => 5]);
    putInCart($user, $second);
    putInCart($user, $accessory);
    putInCart($user, $founding);
    fakeCartStripe();

    test()->post(localized('maison.cart.checkout'), cartDetails([
        'edition_pieces' => [$founding->id => pieceOf($founding, 12)->id, $second->id => pieceOf($second, 3)->id],
    ]))->assertSessionHasNoErrors();

    return [$user, $founding, $second, $accessory, Order::query()->sole()];
}

function payOrder(Order $order): void
{
    app(OrderFulfillment::class)->markPaidFromSession((object) [
        'id' => 'cs_test_cart',
        'payment_status' => 'paid',
        'payment_intent' => 'pi_test_cart',
        'metadata' => ['order_id' => (string) $order->id, 'payment_id' => (string) $order->payments()->value('id')],
    ]);
}

test('two limited editions are held together, each on its own line', function () {
    [, $founding, $second, $accessory, $order] = twoEditionCart();

    expect($order->product_id)->toBe($founding->id)
        ->and($order->items)->toHaveCount(3)
        ->and($order->items->firstWhere('product_id', $founding->id)->edition_piece_id)->toBe(pieceOf($founding, 12)->id)
        ->and($order->items->firstWhere('product_id', $second->id)->edition_piece_id)->toBe(pieceOf($second, 3)->id)
        ->and(pieceOf($founding, 12))->status->toBe(EditionPieceStatus::Reserved)->order_id->toBe($order->id)
        ->and(pieceOf($second, 3))->status->toBe(EditionPieceStatus::Reserved)->order_id->toBe($order->id)
        ->and($accessory->fresh()->stock_quantity)->toBe(4);
});

test('paying numbers every limited edition on the order', function () {
    Bus::fake([SendOrderPaidBuyerMail::class, SendOrderPaidAdminMail::class, SyncOrderToBrevo::class]);
    [, $founding, $second, , $order] = twoEditionCart();

    payOrder($order);

    expect($order->fresh()->edition_number)->toBe(12)
        ->and($order->items()->where('product_id', $second->id)->sole()->edition_number)->toBe(3)
        ->and(pieceOf($founding, 12))->status->toBe(EditionPieceStatus::Allocated)->order_id->toBe($order->id)
        ->and(pieceOf($second, 3))->status->toBe(EditionPieceStatus::Allocated)->order_id->toBe($order->id);
});

test('giving up the payment frees every number and the stock', function () {
    [, $founding, $second, $accessory, $order] = twoEditionCart();

    app(OrderFulfillment::class)->markCanceledBySessionId('cs_test_cart');

    expect($order->fresh()->status)->toBe(OrderStatus::Canceled)
        ->and(pieceOf($founding, 12)->status)->toBe(EditionPieceStatus::Available)
        ->and(pieceOf($second, 3))->status->toBe(EditionPieceStatus::Available)->order_id->toBeNull()
        ->and($accessory->fresh()->stock_quantity)->toBe(5);
});

test('when one number\'s hold runs out the whole unpaid order is given back', function () {
    [, $founding, $second, $accessory, $order] = twoEditionCart();

    pieceOf($second, 3)->update(['reserved_until' => now()->subMinute()]);
    app(EditionAllocator::class)->releaseExpiredHolds();

    expect($order->fresh()->status)->toBe(OrderStatus::Canceled)
        ->and(pieceOf($founding, 12)->status)->toBe(EditionPieceStatus::Available)
        ->and(pieceOf($second, 3)->status)->toBe(EditionPieceStatus::Available)
        ->and($accessory->fresh()->stock_quantity)->toBe(5);
});

test('a number taken by somebody else from the second edition stops the checkout', function () {
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $second = secondLimitedProduct();
    putInCart($user, $founding);
    putInCart($user, $second);
    pieceOf($second, 3)->update(['status' => EditionPieceStatus::Allocated]);

    $this->post(localized('maison.cart.checkout'), cartDetails([
        'edition_pieces' => [$founding->id => pieceOf($founding, 12)->id, $second->id => pieceOf($second, 3)->id],
    ]))->assertSessionHasErrors("edition_pieces.{$second->id}");

    expect(Order::query()->count())->toBe(0)
        ->and(pieceOf($founding, 12)->status)->toBe(EditionPieceStatus::Available);
});

test('one line that cannot be had stops the checkout and holds nothing', function () {
    $user = actingAsCheckoutUser();
    $accessory = cartProduct(['stock_quantity' => 5]);
    $gone = cartProduct(['stock_quantity' => 5]);
    putInCart($user, $accessory);
    putInCart($user, $gone);
    $gone->update(['stock_quantity' => 0]);
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails())
        ->assertSessionHasErrors(["lines.{$gone->id}"]);

    expect(Order::query()->count())->toBe(0)
        ->and($accessory->fresh()->stock_quantity)->toBe(5);
});

test('a number taken by somebody else is reported and nothing else is held', function () {
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $accessory = cartProduct(['stock_quantity' => 5]);
    putInCart($user, $accessory);
    putInCart($user, $founding);
    $piece = pieceOf($founding, 20);
    $piece->update(['status' => EditionPieceStatus::Allocated]);
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails(['edition_pieces' => [$founding->id => $piece->id]]))
        ->assertSessionHasErrors(["edition_pieces.{$founding->id}"]);

    expect(Order::query()->count())->toBe(0)
        ->and($accessory->fresh()->stock_quantity)->toBe(5);
});

test('a limited edition needs a chosen number to check out', function () {
    $user = actingAsCheckoutUser();
    $product = secondLimitedProduct();
    putInCart($user, $product);
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails())
        ->assertSessionHasErrors(["edition_pieces.{$product->id}"]);

    expect(Order::query()->count())->toBe(0);
});

test('an empty cart and paused sales do not check out', function () {
    $user = actingAsCheckoutUser();
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasErrors('cart');

    putInCart($user, cartProduct());
    config(['maison.checkout.enabled' => false]);

    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasErrors('checkout');
    expect(Order::query()->count())->toBe(0);
});

test('a paid cart order numbers the racket and empties the cart of what was bought', function () {
    Bus::fake([SendOrderPaidBuyerMail::class, SendOrderPaidAdminMail::class, SyncOrderToBrevo::class]);
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $accessory = cartProduct();
    $stays = cartProduct();
    putInCart($user, $accessory);
    putInCart($user, $founding);
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails([
        'edition_pieces' => [$founding->id => pieceOf($founding, 12)->id],
    ]));
    $order = Order::query()->sole();
    putInCart($user, $stays);

    app(OrderFulfillment::class)->markPaidFromSession((object) [
        'id' => 'cs_test_cart',
        'payment_status' => 'paid',
        'payment_intent' => 'pi_test_cart',
        'metadata' => ['order_id' => (string) $order->id, 'payment_id' => (string) $order->payments()->value('id')],
    ]);

    expect($order->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($order->fresh()->edition_number)->toBe(12)
        ->and($order->items()->where('product_id', $founding->id)->sole()->edition_number)->toBe(12)
        ->and(pieceOf($founding, 12)->status)->toBe(EditionPieceStatus::Allocated)
        ->and($user->cartItems()->pluck('product_id')->all())->toBe([$stays->id]);
});

test('giving up the payment gives every line back and keeps the cart', function () {
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $accessory = cartProduct(['stock_quantity' => 5]);
    putInCart($user, $accessory, 2);
    putInCart($user, $founding);
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails([
        'edition_pieces' => [$founding->id => pieceOf($founding, 12)->id],
    ]));

    app(OrderFulfillment::class)->markCanceledBySessionId('cs_test_cart');

    expect(Order::query()->sole()->status)->toBe(OrderStatus::Canceled)
        ->and($accessory->fresh()->stock_quantity)->toBe(5)
        ->and(pieceOf($founding, 12)->status)->toBe(EditionPieceStatus::Available)
        ->and($user->cartItems()->count())->toBe(2);
});

test('checking out again replaces the unpaid attempt instead of holding twice', function () {
    $user = actingAsCheckoutUser();
    $accessory = cartProduct(['stock_quantity' => 5]);
    putInCart($user, $accessory, 2);
    fakeCartStripe([
        ['url' => 'https://checkout.stripe.com/c/pay/one', 'session_id' => 'cs_test_one'],
        ['url' => 'https://checkout.stripe.com/c/pay/two', 'session_id' => 'cs_test_two'],
    ]);

    $this->post(localized('maison.cart.checkout'), cartDetails());
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertRedirect('https://checkout.stripe.com/c/pay/two');

    expect(Order::query()->where('status', OrderStatus::Incomplete)->count())->toBe(1)
        ->and(Order::query()->where('status', OrderStatus::Canceled)->count())->toBe(1)
        ->and($accessory->fresh()->stock_quantity)->toBe(3);
});

test('stripe is asked to charge every product with its quantity', function () {
    $user = User::factory()->create();
    $first = cartProduct(['stripe_price_id' => 'price_first', 'stock_quantity' => 5]);
    $second = cartProduct(['stripe_price_id' => 'price_second', 'stock_quantity' => 5]);
    $order = Order::factory()->create(['user_id' => $user->id, 'product_id' => $first->id]);
    $order->items()->sole()->update(['quantity' => 2]);
    $order->items()->create(['product_id' => $second->id, 'quantity' => 1, 'unit_amount' => $second->amount]);

    $lines = app(ProductCheckout::class)->lineItems($order->fresh(), $first);

    expect($lines)->toBe(['price_first' => 2, 'price_second' => 1]);
});

test('the cart page lists the lines with today\'s prices and a total', function () {
    $user = actingAsCheckoutUser();
    $accessory = cartProduct(['amount' => '40.00', 'stock_quantity' => 5]);
    $limited = secondLimitedProduct();
    putInCart($user, $accessory, 2);
    putInCart($user, $limited);

    $this->get(localized('maison.cart.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('maison/cart')
            ->has('cart.lines', 2)
            ->where('cart.lines.0.quantity', 2)
            ->where('cart.lines.0.product.id', $accessory->id)
            ->where('cart.lines.1.is_limited', true)
            ->where('cart.total', '200.00')
            ->where('cart.can_checkout', true));
});

test('a line that can no longer be bought is flagged and blocks checkout', function () {
    $user = actingAsCheckoutUser();
    $product = cartProduct(['stock_quantity' => 5]);
    putInCart($user, $product, 3);
    $product->update(['stock_quantity' => 1]);

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page
            ->where('cart.lines.0.problem', fn ($problem) => $problem !== null)
            ->where('cart.can_checkout', false));
});

test('the cart page is for signed-in members only', function () {
    $this->get(localized('maison.cart.index'))->assertRedirect();

    $this->actingAs(User::factory()->admin()->create())
        ->get(localized('maison.cart.index'))
        ->assertForbidden();
});

test('the header carries the number of lines in the cart, and nothing for staff or guests', function () {
    $user = actingAsCheckoutUser();
    putInCart($user, cartProduct());
    putInCart($user, cartProduct());

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page->where('cartCount', 2));

    auth()->logout();
    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->where('cartCount', null));

    $this->actingAs(User::factory()->admin()->create())
        ->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->where('cartCount', null));
});

test('a limited edition goes in the cart with the number the member picked', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 4);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id])
        ->assertSessionHasNoErrors();

    expect($user->cartItems()->sole()->edition_piece_id)->toBe($piece->id)
        ->and($piece->fresh()->status)->toBe(EditionPieceStatus::Available);

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page
            ->where('cart.lines.0.edition.piece_id', $piece->id)
            ->where('cart.lines.0.edition.label', $piece->edition_number)
            ->where('cart.lines.0.edition_lost', false));
});

test('a number that is not for the member to have is refused', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $taken = pieceOf($limited, 2);
    $taken->update(['status' => EditionPieceStatus::Allocated]);
    $otherProductsPiece = pieceOf(secondLimitedProduct(), 1);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $taken->id])
        ->assertSessionHasErrors('cart');
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $otherProductsPiece->id])
        ->assertSessionHasErrors('cart');

    expect($user->cartItems()->count())->toBe(0);
});

test('the member can change the number of a limited edition already in the cart', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $line = putInCart($user, $limited);
    $line->update(['edition_piece_id' => pieceOf($limited, 1)->id]);
    $other = pieceOf($limited, 5);

    $this->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['edition_piece_id' => $other->id])
        ->assertSessionHasNoErrors();

    expect($line->fresh()->edition_piece_id)->toBe($other->id)
        ->and($line->fresh()->quantity)->toBe(1);
});

test('checkout takes the number saved on the cart line', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 3);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails())
        ->assertRedirect('https://checkout.stripe.com/c/pay/cart');

    expect(Order::query()->sole()->edition_piece_id)->toBe($piece->id)
        ->and($piece->fresh())->status->toBe(EditionPieceStatus::Reserved);
});

test('a saved number that someone else took must be chosen again', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 3);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);
    $piece->update(['status' => EditionPieceStatus::Allocated]);

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page
            ->where('cart.lines.0.edition', null)
            ->where('cart.lines.0.edition_lost', true));

    $this->post(localized('maison.cart.checkout'), cartDetails())
        ->assertSessionHasErrors("edition_pieces.{$limited->id}");
});
