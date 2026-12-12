<?php

use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Models\CartItem;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Checkout\ProductCheckout;
use App\Services\Edition\LimitedEditionLedger;
use App\Services\Stripe\CheckoutSessionExpirer;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Arr;
use Mockery\MockInterface;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

/** Starts a real cart checkout (Stripe faked) and returns the unpaid order. */
function unpaidOrder(array $cart): Order
{
    $user = actingAsCheckoutUser();

    foreach ($cart as $line) {
        CartItem::factory()->for($user)->for($line['product'])->create($line['attributes'] ?? []);
    }

    test()->mock(ProductCheckout::class, function (MockInterface $mock): void {
        $mock->shouldReceive('create')->andReturn(['url' => 'https://checkout.stripe.com/c/pay/u', 'session_id' => 'cs_test_unpaid']);
    });

    test()->post(localized('maison.cart.checkout'), Arr::except(checkoutPayload(), ['edition_piece_id']))->assertSessionHasNoErrors();

    return Order::query()->latest('id')->firstOrFail();
}

test('an order not paid in time is cancelled and its stock goes back', function () {
    $product = Product::factory()->create(['stock_quantity' => 5]);
    $order = unpaidOrder([['product' => $product, 'attributes' => ['quantity' => 2]]]);
    expect($product->fresh()->stock_quantity)->toBe(3);

    $this->travel(40)->minutes();
    $this->artisan('checkout:release-unpaid-orders')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Canceled)
        ->and($product->fresh()->stock_quantity)->toBe(5);
});

test('the stock of a chosen option goes back to that option', function () {
    $product = Product::factory()->create(['stock_quantity' => 50]);
    $variant = ProductVariant::factory()->for($product)->create(['stock_quantity' => 4]);
    unpaidOrder([['product' => $product, 'attributes' => ['quantity' => 3, 'product_variant_id' => $variant->id]]]);
    expect($variant->fresh()->stock_quantity)->toBe(1);

    $this->travel(40)->minutes();
    $this->artisan('checkout:release-unpaid-orders')->assertSuccessful();

    expect($variant->fresh()->stock_quantity)->toBe(4)
        ->and($product->fresh()->stock_quantity)->toBe(50);
});

test('a held edition number goes back on sale', function () {
    $limited = Product::factory()->limitedEdition(6)->create(['amount' => '120.00']);
    app(LimitedEditionLedger::class)->sync($limited);
    $piece = EditionPiece::query()->where('product_id', $limited->id)->orderBy('id')->firstOrFail();
    $order = unpaidOrder([['product' => $limited, 'attributes' => ['edition_piece_id' => $piece->id]]]);
    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Reserved);

    $this->travel(40)->minutes();
    $this->artisan('checkout:release-unpaid-orders')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Canceled)
        ->and($piece->fresh()->status)->toBe(EditionPieceStatus::Available);
});

test('a recent order and a paid order are left alone', function () {
    $product = Product::factory()->create(['stock_quantity' => 5]);
    $recent = unpaidOrder([['product' => $product]]);

    $this->travel(10)->minutes();
    $this->artisan('checkout:release-unpaid-orders')->assertSuccessful();

    expect($recent->fresh()->status)->toBe(OrderStatus::Incomplete)
        ->and($product->fresh()->stock_quantity)->toBe(4);

    $recent->forceFill(['status' => OrderStatus::Paid])->save();
    $this->travel(60)->minutes();
    $this->artisan('checkout:release-unpaid-orders')->assertSuccessful();

    expect($recent->fresh()->status)->toBe(OrderStatus::Paid)
        ->and($product->fresh()->stock_quantity)->toBe(4);
});

test('an order whose stripe session can still be paid keeps its stock', function () {
    $product = Product::factory()->create(['stock_quantity' => 5]);
    $order = unpaidOrder([['product' => $product]]);

    $this->mock(CheckoutSessionExpirer::class, fn (MockInterface $mock) => $mock->shouldReceive('expireAndConfirm')->andReturn(false));

    $this->travel(40)->minutes();
    $this->artisan('checkout:release-unpaid-orders')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Incomplete)
        ->and($product->fresh()->stock_quantity)->toBe(4);
});
