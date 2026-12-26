<?php

use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Enums\RoleEnum;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBundleItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Checkout\OrderInventory;
use App\Services\Checkout\ProductCheckout;
use App\Support\OrderPresenter;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Arr;
use Mockery\MockInterface;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function bundleStripe(): void
{
    test()->mock(ProductCheckout::class, function (MockInterface $mock): void {
        $mock->shouldReceive('create')->andReturn(['url' => 'https://checkout.stripe.com/c/pay/bundle', 'session_id' => 'cs_test_bundle']);
    });
}

test('a set is only as available as its children allow', function () {
    [$set, $bag, $strap] = bundleWithChildren();

    expect($set->stockOnHand())->toBe(2);

    $strap->update(['stock_quantity' => 1]);
    expect($set->fresh()->stockOnHand())->toBe(0);
});

test('buying a set reduces each child stock and cancel restores them', function () {
    actingAsCheckoutUser();
    [$set, $bag, $strap] = bundleWithChildren();
    bundleStripe();

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.checkout'), Arr::except(checkoutPayload(), ['edition_piece_id', 'product_id']))
        ->assertSessionHasNoErrors();

    expect($bag->fresh()->stock_quantity)->toBe(4)
        ->and($strap->fresh()->stock_quantity)->toBe(2)
        ->and(Order::query()->sole()->items()->sole()->bundle_snapshot)->toHaveCount(2);

    app(OrderFulfillment::class)->markCanceledBySessionId('cs_test_bundle');

    expect($bag->fresh()->stock_quantity)->toBe(5)
        ->and($strap->fresh()->stock_quantity)->toBe(4)
        ->and(Order::query()->sole()->status)->toBe(OrderStatus::Canceled);
});

test('admin can save set contents and must fix a child option', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();

    $child = Product::factory()->create(['stock_quantity' => 3]);
    $small = ProductVariant::factory()->for($child)->create(['name' => 'Klein', 'stock_quantity' => 2]);
    $set = Product::factory()->bundle()->create();

    $this->actingAs($admin)
        ->from(route('admin.products.edit', ['locale' => 'nl', 'product' => $set->id]))
        ->put(route('admin.products.bundle-items.update', ['locale' => 'nl', 'product' => $set->id]), [
            'items' => [
                ['child_product_id' => $child->id, 'quantity' => 1],
            ],
        ])
        ->assertSessionHasErrors('items.0.product_variant_id');

    $this->actingAs($admin)
        ->put(route('admin.products.bundle-items.update', ['locale' => 'nl', 'product' => $set->id]), [
            'items' => [
                ['child_product_id' => $child->id, 'product_variant_id' => $small->id, 'quantity' => 1],
            ],
        ])
        ->assertSessionHasNoErrors();

    expect($set->fresh()->bundleItems()->sole()->product_variant_id)->toBe($small->id)
        ->and($set->fresh()->stockOnHand())->toBe(2);
});

test('a limited edition cannot be a set child', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();

    $limited = Product::factory()->limitedEdition()->create();
    $set = Product::factory()->bundle()->create();

    $this->actingAs($admin)
        ->from(route('admin.products.edit', ['locale' => 'nl', 'product' => $set->id]))
        ->put(route('admin.products.bundle-items.update', ['locale' => 'nl', 'product' => $set->id]), [
            'items' => [
                ['child_product_id' => $limited->id, 'quantity' => 1],
            ],
        ])
        ->assertSessionHasErrors('items.0.child_product_id');
});

test('an empty set cannot go in the bag', function () {
    actingAsCheckoutUser();
    $set = Product::factory()->bundle()->create();

    expect($set->isPurchasableBy(auth()->user()))->toBeFalse()
        ->and($set->stockOnHand())->toBe(0);

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])
        ->assertSessionHasErrors('cart');

    expect(CartItem::query()->count())->toBe(0);
});

test('a set in the bag shows how many products it contains', function () {
    actingAsCheckoutUser();
    [$set] = bundleWithChildren();

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])
        ->assertSessionHasNoErrors();

    $expected = trans_choice(':count product in set|:count products in set', 2, ['count' => 2]);

    $this->get(localized('maison.cart.index'))->assertInertia(fn ($page) => $page
        ->where('cart.lines.0.product.id', $set->id)
        ->where('cart.lines.0.subtitle', fn (string $subtitle): bool => str_contains($subtitle, $expected))
    );
});

test('order presenter and packing composition use the frozen set snapshot', function () {
    [$set, $bag, $strap] = bundleWithChildren();

    $order = Order::factory()->create(['product_id' => $set->id]);
    $item = $order->items()->where('product_id', $set->id)->sole();
    $item->update([
        'quantity' => 2,
        'unit_amount' => '90.00',
        'bundle_snapshot' => [
            ['product_id' => $bag->id, 'product_variant_id' => null, 'quantity' => 1, 'name' => 'Bag'],
            ['product_id' => $strap->id, 'product_variant_id' => null, 'quantity' => 2, 'name' => 'Strap'],
        ],
    ]);

    expect($item->fresh()->bundleComposition())->toBe([
        ['name' => 'Bag', 'quantity' => 2, 'sku' => null],
        ['name' => 'Strap', 'quantity' => 4, 'sku' => null],
    ]);

    $detail = app(OrderPresenter::class)->detail($order->fresh());

    expect($detail['items'][0]['bundle_contents'])->toBe([
        ['name' => 'Bag', 'quantity' => 2, 'sku' => null],
        ['name' => 'Strap', 'quantity' => 4, 'sku' => null],
    ]);
});

test('admin product show lists set composition', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();

    [$set, $bag, $strap] = bundleWithChildren();

    $this->actingAs($admin)
        ->get(route('admin.products.show', ['locale' => 'nl', 'product' => $set->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/products/show')
            ->where('product.type', ProductType::Bundle->value)
            ->has('product.bundle_composition', 2)
            ->where('product.bundle_composition.0.name', $bag->name)
            ->where('product.bundle_composition.0.quantity', 1)
            ->where('product.bundle_composition.1.name', $strap->name)
            ->where('product.bundle_composition.1.quantity', 2)
        );
});

test('a set child that leaves simple stock is dropped from every set', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();

    [$set, $bag] = bundleWithChildren();

    expect($set->bundleItems()->where('child_product_id', $bag->id)->exists())->toBeTrue();

    $this->actingAs($admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $bag->id]), [
            'name' => $bag->name,
            'slug' => $bag->slug,
            'type' => 'limited_edition',
            'status' => 'active',
            'sort_order' => 0,
            'amount' => $bag->amount,
            'price_visibility' => 'public',
            'edition_total' => 10,
            'edition_number_prefix' => '',
            'edition_number_postfix' => '',
            'archive_edition_numbers' => [],
            'is_published' => true,
            'grants_founding_circle' => false,
        ])
        ->assertSessionHasNoErrors();

    expect($set->fresh()->bundleItems()->where('child_product_id', $bag->id)->exists())->toBeFalse()
        ->and($bag->fresh()->isLimitedEdition())->toBeTrue();
});

test('a stale non-simple set child makes the set unsellable', function () {
    [$set, $bag] = bundleWithChildren();

    $bag->update(['type' => ProductType::LimitedEdition, 'stock_quantity' => null, 'edition_total' => 5]);

    expect($set->fresh()->stockOnHand())->toBe(0);
});

test('a set cannot be bought through the direct checkout CTA', function () {
    actingAsCheckoutUser();
    [$set] = bundleWithChildren();

    $this->post(localized('maison.checkout.store'), [
        ...Arr::except(checkoutPayload(), ['edition_piece_id']),
        'product_id' => $set->id,
    ])->assertSessionHasErrors('checkout');

    expect(Order::query()->count())->toBe(0)
        ->and($set->fresh()->stockOnHand())->toBe(2);
});

test('a set and a simple product can share one bag checkout', function () {
    actingAsCheckoutUser();
    [$set, $bag, $strap] = bundleWithChildren();
    $extra = Product::factory()->create(['amount' => '10.00', 'stock_quantity' => 3, 'stripe_price_id' => 'price_extra']);
    bundleStripe();

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $extra->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.checkout'), Arr::except(checkoutPayload(), ['edition_piece_id', 'product_id']))
        ->assertSessionHasNoErrors();

    $order = Order::query()->sole();

    expect($order->items)->toHaveCount(2)
        ->and($bag->fresh()->stock_quantity)->toBe(4)
        ->and($strap->fresh()->stock_quantity)->toBe(2)
        ->and($extra->fresh()->stock_quantity)->toBe(2)
        ->and($order->items->firstWhere('product_id', $set->id)->bundle_snapshot)->not->toBeEmpty();
});

test('cancel still restores the children from the snapshot after the set composition changes', function () {
    actingAsCheckoutUser();
    [$set, $bag, $strap] = bundleWithChildren();
    bundleStripe();

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.checkout'), Arr::except(checkoutPayload(), ['edition_piece_id', 'product_id']))
        ->assertSessionHasNoErrors();

    expect($bag->fresh()->stock_quantity)->toBe(4)->and($strap->fresh()->stock_quantity)->toBe(2);

    // Live composition no longer matches what was bought.
    $set->bundleItems()->where('child_product_id', $strap->id)->delete();
    $other = Product::factory()->create(['stock_quantity' => 9]);
    ProductBundleItem::factory()->create([
        'bundle_product_id' => $set->id,
        'child_product_id' => $other->id,
        'quantity' => 1,
        'position' => 1,
    ]);

    app(OrderFulfillment::class)->markCanceledBySessionId('cs_test_bundle');

    expect($bag->fresh()->stock_quantity)->toBe(5)
        ->and($strap->fresh()->stock_quantity)->toBe(4)
        ->and($other->fresh()->stock_quantity)->toBe(9);
});

test('releasing a set line restores children even if the product is no longer a set', function () {
    actingAsCheckoutUser();
    [$set, $bag, $strap] = bundleWithChildren();
    bundleStripe();

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.checkout'), Arr::except(checkoutPayload(), ['edition_piece_id', 'product_id']))
        ->assertSessionHasNoErrors();

    $order = Order::query()->sole();
    $item = $order->items()->sole();
    $snapshot = $item->bundle_snapshot;

    $set->update(['type' => ProductType::Simple, 'stock_quantity' => 0]);
    $set->bundleItems()->delete();

    app(OrderInventory::class)->releaseUnits($order, $item->fresh(), 1);

    expect($bag->fresh()->stock_quantity)->toBe(5)
        ->and($strap->fresh()->stock_quantity)->toBe(4)
        ->and($item->fresh()->released_quantity)->toBe(1)
        ->and($snapshot)->toHaveCount(2);
});

test('an unpaid set order gives child stock back after the unpaid window', function () {
    actingAsCheckoutUser();
    [$set, $bag, $strap] = bundleWithChildren();
    bundleStripe();

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.checkout'), Arr::except(checkoutPayload(), ['edition_piece_id', 'product_id']))
        ->assertSessionHasNoErrors();

    expect($bag->fresh()->stock_quantity)->toBe(4);

    $this->travel(40)->minutes();
    $this->artisan('checkout:release-unpaid-orders')->assertSuccessful();

    expect(Order::query()->sole()->status)->toBe(OrderStatus::Canceled)
        ->and($bag->fresh()->stock_quantity)->toBe(5)
        ->and($strap->fresh()->stock_quantity)->toBe(4);
});

test('a set in the bag lists the products it contains', function () {
    actingAsCheckoutUser();
    [$set] = bundleWithChildren();

    $this->post(localized('maison.cart.store'), ['product_id' => $set->id])
        ->assertSessionHasNoErrors();

    $contents = [
        ['name' => 'Bag', 'quantity' => 1],
        ['name' => 'Strap', 'quantity' => 2],
    ];

    $this->get(localized('maison.cart.index'))->assertInertia(fn ($page) => $page
        ->where('cart.lines.0.bundle_items', $contents)
        ->where('bag.lines.0.bundle_items', $contents)
    );
});

test('a set says how many are left once its children allow no more', function () {
    actingAsCheckoutUser();
    [$set] = bundleWithChildren();
    CartItem::query()->create(['user_id' => auth()->id(), 'product_id' => $set->id, 'quantity' => 2]);

    $this->get(localized('maison.cart.index'))->assertInertia(fn ($page) => $page
        ->where('cart.lines.0.limit_message', 'Nog maar 2 beschikbaar.')
    );
});
