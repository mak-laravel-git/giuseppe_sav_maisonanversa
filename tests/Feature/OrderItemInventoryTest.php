<?php

use App\Enums\EditionPieceStatus;
use App\Enums\OrderStatus;
use App\Enums\RoleEnum;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ReturnItem;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Checkout\ProductCheckout;
use App\Services\Edition\EditionAllocator;
use App\Services\Stripe\CheckoutSessionExpirer;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

/** A second product on the order, whose unit has already left stock. */
function addStockItem(Order $order, int $stockLeft = 4, int $quantity = 1): Product
{
    $accessory = Product::factory()->create(['stock_quantity' => $stockLeft]);
    OrderItem::factory()->for($order)->for($accessory)->create(['quantity' => $quantity]);

    return $accessory;
}

test('an order carries one item that follows its edition number', function () {
    $order = Order::factory()->paid()->create();

    $piece = app(EditionAllocator::class)->allocate($order->fresh());

    expect($order->items()->sole())
        ->product_id->toBe($order->product_id)
        ->unit_amount->toBe($order->amount)
        ->edition_piece_id->toBe($piece->id)
        ->edition_number->toBe($piece->sequenceNumber())
        ->released_quantity->toBe(0);
});

test('stock goes back once however often an order is closed', function () {
    $product = Product::factory()->create(['stock_quantity' => 4]);
    $order = Order::factory()->create(['product_id' => $product->id]);
    $fulfillment = app(OrderFulfillment::class);

    $fulfillment->cancelIncomplete($order, 'Canceled.');
    $fulfillment->markRefunded($order->fresh());

    expect($product->fresh()->stock_quantity)->toBe(5)
        ->and($order->items()->sole()->released_quantity)->toBe(1);
});

test('closing an order gives back everything on it', function () {
    $order = Order::factory()->paid()->create();
    $piece = app(EditionAllocator::class)->allocate($order->fresh());
    $accessory = addStockItem($order, stockLeft: 4, quantity: 2);

    app(OrderFulfillment::class)->markRefunded($order->fresh());

    expect($accessory->fresh()->stock_quantity)->toBe(6)
        ->and($piece->fresh()->status)->toBe(EditionPieceStatus::Available)
        ->and($order->fresh()->edition_piece_id)->toBeNull()
        ->and($order->items()->first()->edition_piece_id)->toBeNull();
});

test('an expired number hold also returns the other products on the order', function () {
    $order = Order::factory()->create();
    $allocator = app(EditionAllocator::class);
    $piece = $allocator->hold($order);
    $accessory = addStockItem($order);
    $piece->update(['reserved_until' => now()->subMinute()]);

    $allocator->releaseExpiredHolds();

    expect($order->fresh()->status)->toBe(OrderStatus::Canceled)
        ->and($accessory->fresh()->stock_quantity)->toBe(5)
        ->and($piece->fresh()->status)->toBe(EditionPieceStatus::Available);
});

test('a new order taking over the number keeps it held and returns the old extras', function () {
    $buyer = User::factory()->create();
    $allocator = app(EditionAllocator::class);
    $abandoned = Order::factory()->create(['user_id' => $buyer->id]);
    $piece = $allocator->hold($abandoned);
    $accessory = addStockItem($abandoned);
    $retry = Order::factory()->create(['user_id' => $buyer->id]);

    $allocator->hold($retry, $piece->id);

    expect($abandoned->fresh()->status)->toBe(OrderStatus::Canceled)
        ->and($accessory->fresh()->stock_quantity)->toBe(5)
        ->and($piece->fresh())
        ->status->toBe(EditionPieceStatus::Reserved)
        ->order_id->toBe($retry->id)
        ->and($retry->items()->sole()->edition_piece_id)->toBe($piece->id)
        ->and($abandoned->items()->first()->edition_piece_id)->toBeNull();
});

test('an old order never frees a number that now belongs to another order', function () {
    $stale = Order::factory()->paid()->create();
    $piece = app(EditionAllocator::class)->allocate($stale->fresh());
    $owner = Order::factory()->paid()->create();
    $piece->update(['order_id' => $owner->id]);

    app(OrderFulfillment::class)->markRefunded($stale->fresh());

    expect($piece->fresh()->status)->toBe(EditionPieceStatus::Allocated);
});

test('checking out again closes the abandoned order and reserves one unit only', function (bool $sessionClosed, int $stockLeft, OrderStatus $oldStatus) {
    config(['cashier.secret' => 'sk_test_fake']);
    $user = actingAsCheckoutUser();
    $product = Product::factory()->create(['stock_quantity' => 2]);
    $this->mock(CheckoutSessionExpirer::class, function (MockInterface $mock) use ($sessionClosed) {
        $mock->shouldReceive('expireAndConfirm')->once()->with('cs_test_first')->andReturn($sessionClosed);
    });
    $this->mock(ProductCheckout::class, function (MockInterface $mock) {
        $mock->shouldReceive('create')->twice()->andReturn(
            ['url' => 'https://checkout.stripe.com/c/pay/first', 'session_id' => 'cs_test_first'],
            ['url' => 'https://checkout.stripe.com/c/pay/second', 'session_id' => 'cs_test_second'],
        );
    });
    $payload = checkoutPayload(['product_id' => $product->id]);

    $this->post(localized('maison.checkout.store'), $payload)->assertRedirect();
    $this->post(localized('maison.checkout.store'), $payload)->assertRedirect();

    expect($product->fresh()->stock_quantity)->toBe($stockLeft)
        ->and(Order::query()->where('user_id', $user->id)->orderBy('id')->first()->status)->toBe($oldStatus);
})->with([
    'the old session is closed' => [true, 1, OrderStatus::Canceled],
    'the old session may still be paid' => [false, 0, OrderStatus::Incomplete],
]);

test('a product that is on any order cannot be deleted', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    $accessory = addStockItem(Order::factory()->create());

    $this->actingAs($admin)
        ->delete(route('admin.products.destroy', ['product' => $accessory]))
        ->assertSessionHasErrors('product');

    $this->assertModelExists($accessory);
});

test('the backfill gives each older order and return its item', function () {
    $paid = Order::factory()->paid()->create();
    $canceled = Order::factory()->create(['status' => OrderStatus::Canceled]);
    $returnItem = ReturnItem::factory()->create(['product_id' => $paid->product_id]);
    $returnItem->orderReturn->update(['order_id' => $paid->id]);
    DB::table('order_items')->delete();
    $backfill = require database_path('migrations/2026_12_08_130253_backfill_order_items_from_orders.php');

    $backfill->up();
    $backfill->up();

    expect($paid->items()->sole())
        ->released_quantity->toBe(0)
        ->unit_amount->toBe($paid->amount)
        ->and($canceled->items()->sole()->released_quantity)->toBe(1)
        ->and($returnItem->fresh()->order_item_id)->toBe($paid->items()->sole()->id);
});
