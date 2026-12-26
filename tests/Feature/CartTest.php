<?php

use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Enums\PriceVisibility;
use App\Jobs\Orders\SendOrderPaidAdminMail;
use App\Jobs\Orders\SendOrderPaidBuyerMail;
use App\Jobs\SyncOrderToBrevo;
use App\Models\CartItem;
use App\Models\CommerceSetting;
use App\Models\EditionPiece;
use App\Models\FoundingCircleRegisterEntry;
use App\Models\GuestCart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Checkout\ProductCheckout;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\LimitedEditionLedger;
use App\Services\Stripe\CheckoutSessionExpirer;
use App\Support\Vat;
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

test('a limited edition needs a chosen number to go in the bag and is always one line', function () {
    actingAsCheckoutUser();
    $product = secondLimitedProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'quantity' => 3])
        ->assertSessionHasErrors('cart');
    expect(CartItem::query()->count())->toBe(0);

    $piece = pieceOf($product, 2);
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'quantity' => 3, 'edition_piece_id' => $piece->id]);
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id]);

    expect(CartItem::query()->sole()->quantity)->toBe(1);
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

test('a visitor without an account has a guest bag and staff have no bag', function () {
    $product = cartProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertRedirect();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->post(localized('maison.cart.store'), ['product_id' => $product->id])
        ->assertForbidden();

    expect(CartItem::query()->count())->toBe(1)
        ->and(CartItem::query()->sole())->user_id->toBeNull()->guest_cart_id->toBe(GuestCart::query()->sole()->id);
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

test('coming back from the payment page keeps the numbers in the bag, held for the bag time', function () {
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $piece = pieceOf($founding, 12);
    $accessory = cartProduct(['stock_quantity' => 5]);
    putInCart($user, $accessory, 2);
    $this->post(localized('maison.cart.store'), ['product_id' => $founding->id, 'edition_piece_id' => $piece->id])
        ->assertSessionHasNoErrors();
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();
    CommerceSetting::current()->update(['cart_hold_minutes' => 10]);
    $this->freezeSecond();

    $cancelUrl = localized('maison.checkout.cancel', ['session_id' => 'cs_test_cart']);
    $this->get($cancelUrl)->assertOk()->assertInertia(fn ($page) => $page->where('cartCount', 2));

    expect(Order::query()->sole()->status)->toBe(OrderStatus::Canceled)
        ->and($accessory->fresh()->stock_quantity)->toBe(5)
        ->and($piece->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBeNull()->reserved_by_user_id->toBe($user->id)
        ->and($piece->fresh()->reserved_until->equalTo(now()->addMinutes(10)))->toBeTrue();

    // Opening the link again does not stretch the hold.
    $this->travel(11)->minutes();
    $this->get($cancelUrl)->assertInertia(fn ($page) => $page->where('cartCount', 1));

    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Available);
});

test('coming back does not hold a number that is no longer in the bag', function () {
    $user = actingAsCheckoutUser();
    $piece = pieceOf(Product::founding(), 12);
    $this->post(localized('maison.cart.store'), ['product_id' => $piece->product_id, 'edition_piece_id' => $piece->id]);
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();
    $user->cartItems()->delete();

    $this->get(localized('maison.checkout.cancel', ['session_id' => 'cs_test_cart']))->assertOk();

    expect($piece->fresh())->status->toBe(EditionPieceStatus::Available)->reserved_by_user_id->toBeNull();
});

test('coming back keeps the number when Stripe reports the expired session first', function () {
    $user = actingAsCheckoutUser();
    $piece = pieceOf(Product::founding(), 12);
    $this->post(localized('maison.cart.store'), ['product_id' => $piece->product_id, 'edition_piece_id' => $piece->id]);
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();
    $this->mock(CheckoutSessionExpirer::class, function (MockInterface $mock): void {
        $mock->shouldReceive('expireAndConfirm')->andReturnUsing(function (string $sessionId): bool {
            app(OrderFulfillment::class)->markExpiredBySessionId($sessionId);

            return true;
        });
    });

    $this->get(localized('maison.checkout.cancel', ['session_id' => 'cs_test_cart']))
        ->assertInertia(fn ($page) => $page->where('cartCount', 1));

    expect($piece->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBeNull()->reserved_by_user_id->toBe($user->id);
});

test('coming back leaves an order alone while its payment can still go through', function () {
    actingAsCheckoutUser();
    $piece = pieceOf(Product::founding(), 12);
    $this->post(localized('maison.cart.store'), ['product_id' => $piece->product_id, 'edition_piece_id' => $piece->id]);
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();
    $this->mock(CheckoutSessionExpirer::class, fn (MockInterface $mock) => $mock->shouldReceive('expireAndConfirm')->andReturnFalse());

    $this->get(localized('maison.checkout.cancel', ['session_id' => 'cs_test_cart']))
        ->assertInertia(fn ($page) => $page->where('cartCount', 1));

    $order = Order::query()->sole();
    expect($order->status)->toBe(OrderStatus::Incomplete)
        ->and($piece->fresh()->order_id)->toBe($order->id);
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

test('the cart page shows a visitor an empty bag and is closed to staff', function () {
    $this->get(localized('maison.cart.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('cart.lines', 0)->where('cart.can_checkout', false));

    $this->actingAs(User::factory()->admin()->create())
        ->get(localized('maison.cart.index'))
        ->assertForbidden();
});

test('the header carries the number of lines in the bag, none for a visitor and nothing for staff', function () {
    $user = actingAsCheckoutUser();
    putInCart($user, cartProduct());
    putInCart($user, cartProduct());

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page->where('cartCount', 2));

    auth()->logout();
    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->where('cartCount', 0));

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
        ->and($piece->fresh()->status)->toBe(EditionPieceStatus::Reserved)
        ->and($piece->fresh()->reserved_by_user_id)->toBe($user->id);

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

test('a number that someone else took leaves the bag and says so', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 3);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);
    $piece->update(['status' => EditionPieceStatus::Allocated]);

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page
            ->has('cart.lines', 0)
            ->has('cart.notices', 1));

    expect($user->cartItems()->count())->toBe(0);
});

test('a number is held for the dashboard hold time from the moment it is in the bag', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 6);
    CommerceSetting::current()->update(['cart_hold_minutes' => 7]);

    $this->freezeSecond();
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id])
        ->assertSessionHasNoErrors();

    expect($piece->fresh()->reserved_until->equalTo(now()->addMinutes(7)))->toBeTrue();

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page
            ->where('cart.lines.0.hold_expires_at', now()->addMinutes(7)->toIso8601String())
            ->where('cart.lines.0.edition.number', 'Nº '.$limited->formatEditionDigits(6)));
});

test('the hold time is fifteen minutes unless the dashboard says otherwise', function () {
    actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 1);

    $this->freezeSecond();
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);

    expect($piece->fresh()->reserved_until->equalTo(now()->addMinutes(15)))->toBeTrue();
});

test('a held number shows as reserved to other visitors and is not theirs to take', function () {
    actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 2);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);

    $this->actingAs(User::factory()->create())
        ->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id])
        ->assertSessionHasErrors('cart');
});

test('a number whose hold ran out is let go and its line leaves the bag', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 4);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);

    $this->travel(16)->minutes();

    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page
            ->where('cartCount', 0)
            ->has('bag.lines', 0)
            ->has('bag.notices', 1));

    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and($piece->fresh()->reserved_by_user_id)->toBeNull()
        ->and($user->cartItems()->count())->toBe(0);
});

test('taking a number out of the bag gives it back to the register', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 5);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);

    $this->delete(localized('maison.cart.destroy', ['cartItem' => $user->cartItems()->sole()->id]))
        ->assertSessionHasNoErrors();

    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and($piece->fresh()->reserved_until)->toBeNull();
});

test('every page carries the bag for the panel; a visitor gets an empty one and staff none', function () {
    $user = actingAsCheckoutUser();
    putInCart($user, cartProduct(['stock_quantity' => 4]), 2);

    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page
            ->where('cartCount', 1)
            ->where('bag.lines.0.quantity', 2)
            ->where('bag.shipping_included', true)
            ->where('bag.gift.is_gift', false));

    auth()->logout();
    $this->get(localized('maison.products'))->assertInertia(fn ($page) => $page->has('bag.lines', 0));

    $this->actingAs(User::factory()->admin()->create())
        ->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->where('bag', null));
});

test('nothing goes in the bag while purchases are switched off', function () {
    actingAsCheckoutUser();
    $product = cartProduct();
    CommerceSetting::current()->update(['purchases_enabled' => false]);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])->assertSessionHasErrors('cart');

    expect(CartItem::query()->count())->toBe(0);
});

test('the bag keeps a gift choice and card message, and the order carries them', function () {
    $user = actingAsCheckoutUser();
    putInCart($user, cartProduct());
    fakeCartStripe();

    $this->put(localized('maison.cart.gift'), ['is_gift' => true, 'message' => 'Voor jou, met liefde.'])
        ->assertSessionHasNoErrors();

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page
            ->where('cart.gift.is_gift', true)
            ->where('cart.gift.message', 'Voor jou, met liefde.')
            ->where('cart.gift.max_length', 250));

    $this->post(localized('maison.cart.checkout'), cartDetails())->assertRedirect();

    $order = Order::query()->sole();

    expect($order->gift_wrap)->toBeTrue()
        ->and($order->gift_message)->toBe('Voor jou, met liefde.');
});

test('a gift card message is at most 250 characters and goes when the gift is unticked', function () {
    $user = actingAsCheckoutUser();

    $this->put(localized('maison.cart.gift'), ['is_gift' => true, 'message' => str_repeat('a', 251)])
        ->assertSessionHasErrors('message');

    $this->put(localized('maison.cart.gift'), ['is_gift' => true, 'message' => str_repeat('a', 250)])
        ->assertSessionHasNoErrors();
    $this->put(localized('maison.cart.gift'), ['is_gift' => false, 'message' => 'left over'])
        ->assertSessionHasNoErrors();

    expect($user->cartGift()->sole())->is_gift->toBeFalse()->message->toBeNull();
});

test('an order without a gift choice carries no gift', function () {
    $user = actingAsCheckoutUser();
    putInCart($user, cartProduct());
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails(['gift_wrap' => true, 'gift_message' => 'sneaky']))
        ->assertRedirect();

    expect(Order::query()->sole())->gift_wrap->toBeFalse()->gift_message->toBeNull();
});

test('the bag suggests up to two products to complete the ritual', function () {
    $user = actingAsCheckoutUser();
    $onSale = cartProduct(['name' => 'Heritage Bag']);
    $comingSoon = cartProduct(['name' => 'Leather Set', 'status' => 'coming_soon']);
    $hiddenPrice = cartProduct(['name' => 'Secret', 'price_visibility' => PriceVisibility::Hidden]);
    $soldOut = cartProduct(['name' => 'Gone', 'stock_quantity' => 0]);
    $third = cartProduct(['name' => 'Third']);
    $main = cartProduct([
        'name' => 'Racket',
        'ritual_product_ids' => [$hiddenPrice->id, $soldOut->id, $onSale->id, $comingSoon->id, $third->id],
    ]);
    putInCart($user, $main);

    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page
            ->has('bag.ritual', 2)
            ->where('bag.ritual.0.id', $onSale->id)
            ->where('bag.ritual.0.kind', 'available')
            ->where('bag.ritual.1.id', $comingSoon->id)
            ->where('bag.ritual.1.kind', 'coming_soon'));
});

test('a product already in the bag is not suggested again', function () {
    $user = actingAsCheckoutUser();
    $suggested = cartProduct();
    putInCart($user, cartProduct(['ritual_product_ids' => [$suggested->id]]));
    putInCart($user, $suggested);

    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->has('bag.ritual', 0));
});

test('a price that changed since the product went in the bag is reported once', function () {
    actingAsCheckoutUser();
    $product = cartProduct(['amount' => '40.00']);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id]);
    $product->update(['amount' => '45.00']);

    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page
            ->has('bag.notices', 1)
            ->where('bag.lines.0.unit_amount', '45.00'));

    $this->get(localized('maison.products'))
        ->assertInertia(fn ($page) => $page->has('bag.notices', 0));
});

test('going to pay holds a number for the payment window even when the bag hold is shorter', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $piece = pieceOf($limited, 2);
    CommerceSetting::current()->update(['cart_hold_minutes' => 2]);
    fakeCartStripe();

    $this->freezeSecond();
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);
    expect($piece->fresh()->reserved_until->equalTo(now()->addMinutes(2)))->toBeTrue();

    $this->post(localized('maison.cart.checkout'), cartDetails())->assertRedirect();

    expect($piece->fresh()->reserved_until->equalTo(now()->addMinutes(15)))->toBeTrue();
});

test('the checkout page shows the VAT inside the total at the rate set in the site settings', function () {
    actingAsCheckoutUser();
    SiteSetting::current()->update(['vat_rate' => '21.00']);
    $product = cartProduct(['amount' => '121.00']);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'quantity' => 2]);

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page
            ->where('cart.total', '242.00')
            ->where('cart.vat.rate', '21.00')
            ->where('cart.vat.amount', '42.00'));

    SiteSetting::current()->update(['vat_rate' => '6.00']);

    $this->get(localized('maison.cart.index'))
        ->assertInertia(fn ($page) => $page->where('cart.vat.amount', '13.70'));
});

test('an order line remembers the VAT of the day and a later rate does not change it', function () {
    SiteSetting::current()->update(['vat_rate' => '21.00']);
    $line = OrderItem::factory()->create(['unit_amount' => '121.00', 'quantity' => 3]);

    expect($line->fresh())->vat_rate->toBe('21.00')->vat_amount->toBe('63.00');

    SiteSetting::current()->update(['vat_rate' => '6.00']);
    $line->update(['released_quantity' => 1]);

    expect($line->fresh())->vat_rate->toBe('21.00')->vat_amount->toBe('63.00');

    $line->update(['quantity' => 1]);

    expect($line->fresh()->vat_amount)->toBe('21.00');
});

test('VAT inside a price is rounded half up to the cent and never negative', function () {
    expect(Vat::includedInCents(12100, '21.00'))->toBe(2100)
        ->and(Vat::includedInCents(999, '21.00'))->toBe(173)
        ->and(Vat::includedInCents(1000, '0.00'))->toBe(0)
        ->and(Vat::includedInCents(-500, '21.00'))->toBe(0)
        ->and(Vat::forLine('4.99', 3, '6.00'))->toBe('0.85');
});

test('a member holds several numbers of the same edition, each on its own line', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $two = pieceOf($limited, 2);
    $four = pieceOf($limited, 4);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $two->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $four->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $two->id])->assertSessionHasNoErrors();

    expect(CartItem::query()->where('user_id', $user->id)->count())->toBe(2)
        ->and($two->fresh())->status->toBe(EditionPieceStatus::Reserved)->reserved_by_user_id->toBe($user->id)
        ->and($four->fresh())->status->toBe(EditionPieceStatus::Reserved)->reserved_by_user_id->toBe($user->id);

    $this->delete(localized('maison.cart.destroy', ['cartItem' => CartItem::query()->where('edition_piece_id', $two->id)->value('id')]));

    expect($two->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and($four->fresh()->status)->toBe(EditionPieceStatus::Reserved);
});

test('a limited edition needs a number every time it is put in the bag', function () {
    actingAsCheckoutUser();
    $limited = secondLimitedProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id])->assertSessionHasErrors('cart');

    expect(CartItem::query()->count())->toBe(0);
});

test('changing the number of a line lets the old number go and keeps the others', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $two = pieceOf($limited, 2);
    $four = pieceOf($limited, 4);
    $five = pieceOf($limited, 5);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $two->id]);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $four->id]);
    $line = CartItem::query()->where('edition_piece_id', $two->id)->sole();

    $this->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['edition_piece_id' => $five->id])->assertSessionHasNoErrors();

    expect($line->fresh()->edition_piece_id)->toBe($five->id)
        ->and($two->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and($four->fresh()->status)->toBe(EditionPieceStatus::Reserved)
        ->and($five->fresh())->status->toBe(EditionPieceStatus::Reserved)->reserved_by_user_id->toBe($user->id);

    $this->patch(localized('maison.cart.update', ['cartItem' => $line->id]), ['edition_piece_id' => $four->id])->assertSessionHasErrors('edition_piece_id');

    expect($line->fresh()->edition_piece_id)->toBe($five->id)
        ->and($five->fresh()->status)->toBe(EditionPieceStatus::Reserved);
});

test('several numbers of one edition are held, paid and numbered one item each', function () {
    Bus::fake([SendOrderPaidBuyerMail::class, SendOrderPaidAdminMail::class, SyncOrderToBrevo::class]);
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $limited->forceFill(['stripe_price_id' => 'price_limited'])->save();
    $two = pieceOf($limited, 2);
    $four = pieceOf($limited, 4);
    $five = pieceOf($limited, 5);
    $accessory = cartProduct(['stock_quantity' => 5]);

    foreach ([$two, $four, $five] as $piece) {
        $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $piece->id]);
    }
    putInCart($user, $accessory);
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();
    $order = Order::query()->sole();

    expect($order->items)->toHaveCount(4)
        ->and($order->items->where('product_id', $limited->id)->pluck('edition_piece_id')->sort()->values()->all())
        ->toBe(collect([$two, $four, $five])->pluck('id')->sort()->values()->all())
        ->and($two->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBe($order->id)
        ->and($four->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBe($order->id)
        ->and($five->fresh())->status->toBe(EditionPieceStatus::Reserved)->order_id->toBe($order->id);

    payOrder($order);

    $paid = $order->fresh()->items()->where('product_id', $limited->id)->get();

    expect($paid->pluck('edition_number')->sort()->values()->all())->toBe([2, 4, 5])
        ->and($two->fresh()->status)->toBe(EditionPieceStatus::Allocated)
        ->and($four->fresh()->status)->toBe(EditionPieceStatus::Allocated)
        ->and($five->fresh()->status)->toBe(EditionPieceStatus::Allocated)
        ->and(CartItem::query()->where('user_id', $user->id)->count())->toBe(0);
});

test('paying for some numbers leaves another number of the edition in the bag', function () {
    Bus::fake([SendOrderPaidBuyerMail::class, SendOrderPaidAdminMail::class, SyncOrderToBrevo::class]);
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $two = pieceOf($limited, 2);
    $four = pieceOf($limited, 4);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $two->id]);
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();
    $order = Order::query()->sole();

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $four->id]);

    payOrder($order);

    expect(CartItem::query()->where('user_id', $user->id)->pluck('edition_piece_id')->all())->toBe([$four->id])
        ->and($four->fresh()->status)->toBe(EditionPieceStatus::Reserved);
});

test('giving up the payment frees every number of an edition bought several times', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $two = pieceOf($limited, 2);
    $four = pieceOf($limited, 4);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $two->id]);
    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $four->id]);
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();

    app(OrderFulfillment::class)->markCanceledBySessionId('cs_test_cart');

    expect($two->fresh())->status->toBe(EditionPieceStatus::Available)->order_id->toBeNull()
        ->and($four->fresh())->status->toBe(EditionPieceStatus::Available)->order_id->toBeNull();
});

test('the founding place goes to the lowest of several founding numbers and the rest are ordinary pieces', function () {
    Bus::fake([SendOrderPaidBuyerMail::class, SendOrderPaidAdminMail::class, SyncOrderToBrevo::class]);
    $user = actingAsCheckoutUser();
    $founding = Product::founding();

    foreach ([12, 7, 30] as $number) {
        $this->post(localized('maison.cart.store'), ['product_id' => $founding->id, 'edition_piece_id' => pieceOf($founding, $number)->id]);
    }
    fakeCartStripe();
    $this->post(localized('maison.cart.checkout'), cartDetails())->assertSessionHasNoErrors();
    $order = Order::query()->sole();

    payOrder($order);

    expect($order->fresh()->edition_number)->toBe(7)
        ->and($order->items()->pluck('edition_number')->sort()->values()->all())->toBe([7, 12, 30])
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(FoundingCircleRegisterEntry::query()->where('user_id', $user->id)->value('edition_number'))->toBe(7);
});

test('stripe charges several numbers of one edition as one price with a quantity', function () {
    $user = User::factory()->create();
    $limited = secondLimitedProduct();
    $limited->forceFill(['stripe_price_id' => 'price_limited'])->save();
    $other = cartProduct(['stripe_price_id' => 'price_other', 'stock_quantity' => 5]);
    $order = Order::factory()->create(['user_id' => $user->id, 'product_id' => $limited->id]);
    $order->items()->create(['product_id' => $limited->id, 'quantity' => 1, 'unit_amount' => $limited->amount]);
    $order->items()->create(['product_id' => $other->id, 'quantity' => 1, 'unit_amount' => $other->amount]);

    $lines = app(ProductCheckout::class)->lineItems($order->fresh(), $limited);

    expect($lines)->toBe(['price_limited' => 2, 'price_other' => 1]);
});

test('looking at another number in the picker never lets go of a number in the bag', function () {
    $user = actingAsCheckoutUser();
    $limited = secondLimitedProduct();
    $inBag = pieceOf($limited, 2);
    $browsed = pieceOf($limited, 3);
    $nextBrowsed = pieceOf($limited, 4);
    $allocator = app(EditionAllocator::class);

    $this->post(localized('maison.cart.store'), ['product_id' => $limited->id, 'edition_piece_id' => $inBag->id]);
    $allocator->holdForUser($user, $limited, $browsed->id);
    $allocator->holdForUser($user, $limited, $nextBrowsed->id);

    expect($inBag->fresh()->status)->toBe(EditionPieceStatus::Reserved)
        ->and($browsed->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and($nextBrowsed->fresh()->status)->toBe(EditionPieceStatus::Reserved);
});

test('a line says why its quantity cannot go up any further', function (int $stock, int $quantity, ?string $message) {
    $user = actingAsCheckoutUser();
    putInCart($user, cartProduct(['stock_quantity' => $stock]), $quantity);

    $this->get(localized('maison.cart.index'))->assertInertia(fn ($page) => $page
        ->where('cart.lines.0.limit_message', $message)
    );
})->with([
    'more in stock' => [3, 2, null],
    'all the stock in the bag' => [3, 3, 'Nog maar 3 beschikbaar.'],
    'stock ran below the bag' => [2, 3, null],
    'the order maximum' => [50, 10, 'Maximaal 10 per bestelling.'],
]);
