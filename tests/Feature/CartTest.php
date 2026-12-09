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

test('an order holds one edition number, so two limited editions are not paid for together', function () {
    $user = actingAsCheckoutUser();
    $founding = Product::founding();
    $second = secondLimitedProduct();
    putInCart($user, $founding);
    putInCart($user, $second);
    fakeCartStripe();

    $this->post(localized('maison.cart.checkout'), cartDetails([
        'edition_pieces' => [$founding->id => pieceOf($founding, 12)->id, $second->id => pieceOf($second, 3)->id],
    ]))->assertSessionHasErrors('cart');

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
