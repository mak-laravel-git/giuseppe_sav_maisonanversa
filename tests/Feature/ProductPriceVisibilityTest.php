<?php

use App\Enums\PriceVisibility;
use App\Enums\ProductType;
use App\Enums\RoleEnum;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\ProductCheckout;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

function priceViewer(string $type): ?User
{
    if ($type === 'guest') {
        return null;
    }

    if ($type === 'staff') {
        return User::factory()->admin()->create();
    }

    $user = User::factory()->create();

    if ($type === 'circle') {
        $user->assignRole(RoleEnum::FOUNDING_CIRCLE->value);
    }

    return $user;
}

test('the price lock depends on the visibility level and the viewer', function (PriceVisibility $visibility, string $viewer, ?string $lock) {
    $product = Product::factory()->create(['price_visibility' => $visibility]);

    expect($product->priceLockFor(priceViewer($viewer)))->toBe($lock);
})->with([
    'public, guest' => [PriceVisibility::Public, 'guest', null],
    'members, guest' => [PriceVisibility::Members, 'guest', 'login'],
    'members, member' => [PriceVisibility::Members, 'member', null],
    'circle only, guest' => [PriceVisibility::FoundingCircle, 'guest', 'founding_circle'],
    'circle only, member' => [PriceVisibility::FoundingCircle, 'member', 'founding_circle'],
    'circle only, circle member' => [PriceVisibility::FoundingCircle, 'circle', null],
    'hidden, circle member' => [PriceVisibility::Hidden, 'circle', 'on_request'],
    'hidden, staff' => [PriceVisibility::Hidden, 'staff', null],
    'no price, circle member' => [PriceVisibility::NoPrice, 'circle', 'no_price'],
    'no price, staff' => [PriceVisibility::NoPrice, 'staff', null],
]);

test('a locked price is nowhere in the product page a guest receives', function () {
    $product = Product::factory()->create([
        'price_visibility' => PriceVisibility::Members,
        'amount' => '987.65',
    ]);

    $this->get(localized('maison.products.show', ['product' => $product->slug]))
        ->assertOk()
        ->assertDontSee('987.65')
        ->assertDontSee('987,65')
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.amount', '')
            ->where('product.price_lock', 'login')
            ->where('productCheckout.amount', '')
            ->where('productCheckout.displayAmount', '')
            ->where('productCheckout.priceLock', 'login'));
});

test('a product with its price switched off sends no amount and no "on request" notice', function () {
    $product = Product::factory()->create([
        'price_visibility' => PriceVisibility::NoPrice,
        'amount' => '987.65',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(localized('maison.products.show', ['product' => $product->slug]))
        ->assertOk()
        ->assertDontSee('987.65')
        ->assertDontSee('987,65')
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.amount', '')
            ->where('product.price_lock', 'no_price')
            ->where('productCheckout.amount', '')
            ->where('productCheckout.priceLock', 'no_price'));
});

test('a member sees a members-only price on the product page', function () {
    $product = Product::factory()->create([
        'price_visibility' => PriceVisibility::Members,
        'amount' => '987.65',
    ]);

    $this->actingAs(User::factory()->create())
        ->get(localized('maison.products.show', ['product' => $product->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.amount', '987.65')
            ->where('productCheckout.priceLock', null));
});

test('the catalog and the shared checkout context hide a hidden founding price', function () {
    Product::founding()->update([
        'price_visibility' => PriceVisibility::Hidden,
        'amount' => '987.65',
    ]);

    $this->get(localized('maison.products'))
        ->assertDontSee('987.65')
        ->assertDontSee('987,65')
        ->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.amount', '')
            ->where('products.data.0.display_amount', '')
            ->where('products.data.0.price_lock', 'on_request'));

    $this->get(localized('maison.home'))
        ->assertDontSee('987.65')
        ->assertDontSee('987,65')
        ->assertInertia(fn (Assert $page) => $page
            ->where('checkout.amount', '')
            ->where('checkout.priceLock', 'on_request'));
});

test('checkout rejects a buyer who may not see the price', function (PriceVisibility $visibility) {
    actingAsCheckoutUser();
    $product = Product::factory()->create(['price_visibility' => $visibility]);

    $this->post(localized('maison.checkout.store'), checkoutPayload([
        'product_id' => $product->id,
        'edition_piece_id' => null,
    ]))->assertSessionHasErrors('product_id');

    expect(Order::query()->count())->toBe(0);
})->with([
    'circle only' => PriceVisibility::FoundingCircle,
    'hidden' => PriceVisibility::Hidden,
    'no price' => PriceVisibility::NoPrice,
]);

test('a member can check out a members-only product', function () {
    config(['cashier.secret' => 'sk_test_fake']);
    actingAsCheckoutUser();
    $product = Product::factory()->create(['price_visibility' => PriceVisibility::Members]);
    $this->mock(ProductCheckout::class, function (MockInterface $mock) {
        $mock->shouldReceive('create')->once()->andReturn([
            'url' => 'https://checkout.stripe.com/c/pay/test_members',
            'session_id' => 'cs_test_members',
        ]);
    });

    $this->post(localized('maison.checkout.store'), checkoutPayload([
        'product_id' => $product->id,
        'edition_piece_id' => null,
    ]))->assertRedirect('https://checkout.stripe.com/c/pay/test_members');
});

test('staff set the price visibility from the product form', function (PriceVisibility $visibility) {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    $payload = [
        'name' => 'Quiet Piece',
        'slug' => 'quiet-piece',
        'type' => ProductType::Simple->value,
        'amount' => '89.00',
        'stock_quantity' => 4,
        'is_published' => true,
        'grants_founding_circle' => false,
    ];

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [...$payload, 'price_visibility' => 'everyone'])
        ->assertSessionHasErrors('price_visibility');

    $this->actingAs($admin)
        ->post(route('admin.products.store'), [...$payload, 'price_visibility' => $visibility->value])
        ->assertSessionHasNoErrors();

    expect(Product::query()->where('slug', 'quiet-piece')->firstOrFail()->price_visibility)
        ->toBe($visibility);
})->with([
    'circle only' => PriceVisibility::FoundingCircle,
    'no price' => PriceVisibility::NoPrice,
]);
