<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\RoleEnum;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Returns\ReturnEligibility;
use App\Services\Returns\ReturnService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Queue;
use Stripe\Service\RefundService;
use Stripe\StripeClient;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    config(['cashier.secret' => 'sk_test_fake']);
});

function fakeBundleStripeRefund(?string $id = 're_bundle_1'): void
{
    $refunds = Mockery::mock(RefundService::class);
    $refunds->shouldReceive('create')
        ->andReturn((object) ['id' => $id]);

    $stripe = Mockery::mock(StripeClient::class);
    $stripe->refunds = $refunds;
    app()->bind(StripeClient::class, fn () => $stripe);
}

/**
 * @return array{user: User, order: Order, set: Product, bag: Product, strap: Product, itemId: int}
 */
function deliveredBundleOrder(): array
{
    [$set, $bag, $strap] = bundleWithChildren();

    $user = User::factory()->create();
    $order = Order::factory()->forUser($user)->paid()->create([
        'product_id' => $set->id,
        'amount' => '90.00',
        'status' => OrderStatus::Delivered,
        'shipped_at' => now()->subDays(4),
        'delivered_at' => now()->subDays(2),
        'delivered_on' => now()->subDays(2)->toDateString(),
        'stripe_payment_intent_id' => 'pi_bundle_return',
    ]);

    $item = $order->items()->where('product_id', $set->id)->sole();
    $item->update([
        'quantity' => 1,
        'unit_amount' => '90.00',
        'bundle_snapshot' => [
            ['product_id' => $bag->id, 'product_variant_id' => null, 'quantity' => 1, 'name' => 'Bag'],
            ['product_id' => $strap->id, 'product_variant_id' => null, 'quantity' => 2, 'name' => 'Strap'],
        ],
    ]);

    Payment::factory()->create([
        'order_id' => $order->id,
        'status' => PaymentStatus::Paid,
        'stripe_payment_intent_id' => 'pi_bundle_return',
        'amount' => '90.00',
    ]);

    $bag->update(['stock_quantity' => 4]);
    $strap->update(['stock_quantity' => 2]);

    return [
        'user' => $user,
        'order' => $order->fresh(),
        'set' => $set,
        'bag' => $bag->fresh(),
        'strap' => $strap->fresh(),
        'itemId' => $item->id,
    ];
}

test('a customer can return one child of a set and admin sets the refund amount', function () {
    Queue::fake();
    fakeBundleStripeRefund('re_bundle_child');

    [
        'user' => $user,
        'order' => $order,
        'bag' => $bag,
        'strap' => $strap,
        'itemId' => $itemId,
    ] = deliveredBundleOrder();

    $return = app(ReturnService::class)->request(
        $order,
        $user,
        null,
        null,
        true,
        [],
        [],
        [$itemId => [$bag->id.':0' => 1]],
    );

    expect($return->status)->toBe(ReturnStatus::Requested)
        ->and($return->expected_refund_amount)->toBeNull()
        ->and($return->items)->toHaveCount(1)
        ->and($return->items->first()->bundle_child_product_id)->toBe($bag->id)
        ->and($return->items->first()->quantity)->toBe(1);

    $children = app(ReturnEligibility::class)->returnableBundleChildren($order);

    expect($children[$itemId.':'.$bag->id.':0'] ?? 0)->toBe(0)
        ->and($children[$itemId.':'.$strap->id.':0'] ?? 0)->toBe(2);

    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::ADMIN->value);

    app(ReturnService::class)->approve($return->fresh(), $admin, '25.00');
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'BUNDLE-1');
    app(ReturnService::class)->markReceived($return->fresh(), $admin);
    app(ReturnService::class)->refundFull($return->fresh(), $admin);

    expect($return->fresh()->status)->toBe(ReturnStatus::Refunded)
        ->and((string) $return->fresh()->refund_amount)->toBe('25.00')
        ->and($bag->fresh()->stock_quantity)->toBe(5)
        ->and($strap->fresh()->stock_quantity)->toBe(2)
        ->and($order->items()->sole()->fresh()->released_quantity)->toBe(0);
});

test('returning every set child marks the line released', function () {
    Queue::fake();
    fakeBundleStripeRefund('re_bundle_all');

    [
        'user' => $user,
        'order' => $order,
        'bag' => $bag,
        'strap' => $strap,
        'itemId' => $itemId,
    ] = deliveredBundleOrder();

    $return = app(ReturnService::class)->request(
        $order,
        $user,
        null,
        null,
        true,
        [],
        [],
        [
            $itemId => [
                $bag->id.':0' => 1,
                $strap->id.':0' => 2,
            ],
        ],
    );

    $admin = User::factory()->admin()->create();
    app(ReturnService::class)->approve($return->fresh(), $admin, '90.00');
    app(ReturnService::class)->addTracking($return->fresh(), $user, 'Bpost', 'BUNDLE-ALL');
    app(ReturnService::class)->markReceived($return->fresh(), $admin);
    app(ReturnService::class)->refundFull($return->fresh(), $admin);

    expect($order->items()->sole()->fresh()->released_quantity)->toBe(1)
        ->and($bag->fresh()->stock_quantity)->toBe(5)
        ->and($strap->fresh()->stock_quantity)->toBe(4)
        ->and($order->fresh()->status)->toBe(OrderStatus::Refunded);
});
