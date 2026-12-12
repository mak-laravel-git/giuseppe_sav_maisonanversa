<?php

use App\Enums\RoleEnum;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductAddonLink;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

test('admin can link reusable simple add-ons to a product', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();

    $parent = Product::factory()->create();
    $addonA = Product::factory()->create(['name' => 'Dust bag']);
    $addonB = Product::factory()->create(['name' => 'Strap']);

    $this->actingAs($admin)
        ->put(route('admin.products.addons.update', ['locale' => 'nl', 'product' => $parent->id]), [
            'addons' => [
                ['addon_product_id' => $addonA->id],
                ['addon_product_id' => $addonB->id],
            ],
        ])
        ->assertSessionHasNoErrors();

    expect($parent->fresh()->addonLinks()->orderBy('position')->pluck('addon_product_id')->all())
        ->toBe([$addonA->id, $addonB->id]);

    $other = Product::factory()->create();
    $this->actingAs($admin)
        ->put(route('admin.products.addons.update', ['locale' => 'nl', 'product' => $other->id]), [
            'addons' => [
                ['addon_product_id' => $addonA->id],
            ],
        ])
        ->assertSessionHasNoErrors();

    expect(ProductAddonLink::query()->where('addon_product_id', $addonA->id)->count())->toBe(2);
});

test('selected add-ons become their own bag lines with the parent', function () {
    actingAsCheckoutUser();

    $parent = Product::factory()->create(['amount' => '100.00', 'stock_quantity' => 5]);
    $addon = Product::factory()->create(['amount' => '15.00', 'stock_quantity' => 3]);
    ProductAddonLink::factory()->create([
        'product_id' => $parent->id,
        'addon_product_id' => $addon->id,
    ]);

    $this->post(localized('maison.cart.store'), [
        'product_id' => $parent->id,
        'addon_product_ids' => [$addon->id],
    ])->assertSessionHasNoErrors();

    $lines = CartItem::query()->orderBy('product_id')->get();

    expect($lines)->toHaveCount(2)
        ->and($lines->pluck('product_id')->all())->toContain($parent->id, $addon->id);
});

test('an add-on not linked to the parent is rejected', function () {
    actingAsCheckoutUser();

    $parent = Product::factory()->create(['stock_quantity' => 5]);
    $foreign = Product::factory()->create(['stock_quantity' => 5]);

    $this->post(localized('maison.cart.store'), [
        'product_id' => $parent->id,
        'addon_product_ids' => [$foreign->id],
    ])->assertSessionHasErrors('addon_product_ids');
});

test('an add-on with options needs one chosen', function () {
    actingAsCheckoutUser();

    $parent = Product::factory()->create(['stock_quantity' => 5]);
    $addon = Product::factory()->create(['amount' => '15.00', 'stock_quantity' => 99]);
    $small = ProductVariant::factory()->for($addon)->create(['name' => 'S', 'stock_quantity' => 2]);
    ProductAddonLink::factory()->create([
        'product_id' => $parent->id,
        'addon_product_id' => $addon->id,
    ]);

    $this->post(localized('maison.cart.store'), [
        'product_id' => $parent->id,
        'addon_product_ids' => [$addon->id],
    ])->assertSessionHasErrors('cart');

    expect(CartItem::query()->count())->toBe(0);

    $this->post(localized('maison.cart.store'), [
        'product_id' => $parent->id,
        'addon_product_ids' => [$addon->id],
        'addon_variants' => [$addon->id => $small->id],
    ])->assertSessionHasNoErrors();

    expect(CartItem::query()->where('product_id', $addon->id)->sole()->product_variant_id)->toBe($small->id);
});

test('admin product show lists linked add-ons', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();

    $parent = Product::factory()->create(['name' => 'Racket case']);
    $addon = Product::factory()->create(['name' => 'Leather tag']);
    ProductAddonLink::factory()->create([
        'product_id' => $parent->id,
        'addon_product_id' => $addon->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.products.show', ['locale' => 'nl', 'product' => $parent->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/products/show')
            ->has('product.linked_addons', 1)
            ->where('product.linked_addons.0.id', $addon->id)
            ->where('product.linked_addons.0.name', 'Leather tag')
        );
});

test('product page shares linked add-ons', function () {
    $parent = Product::factory()->create();
    $addon = Product::factory()->create(['name' => 'Leather tag', 'amount' => '12.00', 'stock_quantity' => 4]);
    ProductAddonLink::factory()->create([
        'product_id' => $parent->id,
        'addon_product_id' => $addon->id,
    ]);

    $this->get(localized('maison.products.show', ['product' => $parent->slug]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('maison/products/show')
            ->where('product.addons.0.id', $addon->id)
            ->where('product.addons.0.name', 'Leather tag'));
});
