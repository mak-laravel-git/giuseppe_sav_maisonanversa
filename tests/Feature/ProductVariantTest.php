<?php

use App\Enums\OrderStatus;
use App\Enums\RoleEnum;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Checkout\OrderFulfillment;
use App\Services\Checkout\ProductCheckout;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
});

/** A stock product with a small and a large option; the large one has its own price. */
function variantProduct(): array
{
    $product = Product::factory()->create(['amount' => '40.00', 'stock_quantity' => 99, 'stripe_price_id' => 'price_shirt']);
    $small = ProductVariant::factory()->for($product)->create(['name' => 'Klein', 'name_en' => 'Small', 'stock_quantity' => 3, 'position' => 0]);
    $large = ProductVariant::factory()->for($product)->withOwnPrice('55.00')->create(['name' => 'Groot', 'stock_quantity' => 2, 'position' => 1]);

    return [$product, $small, $large];
}

function variantStripe(): void
{
    test()->mock(ProductCheckout::class, function (MockInterface $mock): void {
        $mock->shouldReceive('create')->andReturn(['url' => 'https://checkout.stripe.com/c/pay/v', 'session_id' => 'cs_test_variant']);
    });
}

function variantCheckoutDetails(): array
{
    return Arr::except(checkoutPayload(), ['edition_piece_id']);
}

test('a product with options needs one to go in the bag, and it must be its own', function () {
    actingAsCheckoutUser();
    [$product, $small] = variantProduct();
    $foreign = ProductVariant::factory()->create();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id])
        ->assertSessionHasErrors('cart');
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $foreign->id])
        ->assertSessionHasErrors('cart');
    $this->post(localized('maison.cart.store'), ['product_id' => Product::factory()->create(['stock_quantity' => 5])->id, 'product_variant_id' => $small->id])
        ->assertSessionHasErrors('cart');

    expect(CartItem::query()->count())->toBe(0);
});

test('each option is its own line at its own price, and the same option adds up', function () {
    $user = actingAsCheckoutUser();
    [$product, $small, $large] = variantProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $small->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $small->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $large->id])->assertSessionHasNoErrors();

    expect($user->cartItems()->count())->toBe(2)
        ->and($user->cartItems()->where('product_variant_id', $small->id)->sole()->quantity)->toBe(2);

    $this->get(localized('maison.cart.index'))->assertInertia(fn ($page) => $page
        ->where('cart.total', '135.00')
        ->where('cart.lines.0.variant.name', 'Klein')
        ->where('cart.lines.0.unit_amount', '40.00')
        ->where('cart.lines.1.unit_amount', '55.00')
        ->where('cart.lines.1.subtitle', fn ($subtitle) => str_contains($subtitle, 'Groot'))
    );
});

test('the stock of the chosen option decides how many can go in the bag', function () {
    actingAsCheckoutUser();
    [$product, , $large] = variantProduct();

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $large->id, 'quantity' => 3])
        ->assertSessionHasErrors('cart');

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $large->id, 'quantity' => 2])
        ->assertSessionHasNoErrors();
});

test('checking out takes the option\'s stock, charges its price and remembers the option', function () {
    $user = actingAsCheckoutUser();
    [$product, $small, $large] = variantProduct();
    CartItem::factory()->for($user)->for($product)->create(['product_variant_id' => $small->id, 'quantity' => 2]);
    CartItem::factory()->for($user)->for($product)->create(['product_variant_id' => $large->id, 'quantity' => 1]);
    variantStripe();

    $this->post(localized('maison.cart.checkout'), variantCheckoutDetails())->assertSessionHasNoErrors();

    $order = Order::query()->sole();
    $largeLine = $order->items->firstWhere('product_variant_id', $large->id);
    $smallLine = $order->items->firstWhere('product_variant_id', $small->id);

    expect((string) $order->amount)->toBe('135.00')
        ->and((string) $largeLine->unit_amount)->toBe('55.00')
        ->and($largeLine->variant_name)->toBe('Groot')
        ->and($smallLine->displayName())->toContain('Klein')
        ->and($small->fresh()->stock_quantity)->toBe(1)
        ->and($large->fresh()->stock_quantity)->toBe(1)
        ->and($product->fresh()->stock_quantity)->toBe(99);
});

test('giving up the payment puts the stock back on the option', function () {
    $user = actingAsCheckoutUser();
    [$product, $small] = variantProduct();
    CartItem::factory()->for($user)->for($product)->create(['product_variant_id' => $small->id, 'quantity' => 2]);
    variantStripe();
    $this->post(localized('maison.cart.checkout'), variantCheckoutDetails());

    app(OrderFulfillment::class)->markCanceledBySessionId('cs_test_variant');

    expect(Order::query()->sole()->status)->toBe(OrderStatus::Canceled)
        ->and($small->fresh()->stock_quantity)->toBe(3)
        ->and($product->fresh()->stock_quantity)->toBe(99);
});

test('paying removes only the bought option from the bag', function () {
    $user = actingAsCheckoutUser();
    [$product, $small, $large] = variantProduct();
    CartItem::factory()->for($user)->for($product)->create(['product_variant_id' => $small->id, 'quantity' => 1]);
    variantStripe();
    $this->post(localized('maison.cart.checkout'), variantCheckoutDetails());
    CartItem::factory()->for($user)->for($product)->create(['product_variant_id' => $large->id, 'quantity' => 1]);

    $order = Order::query()->sole();
    app(OrderFulfillment::class)->markPaidFromSession((object) [
        'id' => 'cs_test_variant',
        'payment_status' => 'paid',
        'payment_intent' => 'pi_test_variant',
        'metadata' => ['order_id' => (string) $order->id, 'payment_id' => (string) $order->payments()->value('id')],
    ]);

    expect($user->cartItems()->pluck('product_variant_id')->all())->toBe([$large->id]);
});

test('an option with its own price goes to stripe as a price of its own and the others use the product price', function () {
    $user = User::factory()->create();
    [$product, $small, $large] = variantProduct();
    $order = Order::factory()->create(['user_id' => $user->id, 'product_id' => $product->id]);
    $order->items()->sole()->update(['product_variant_id' => $large->id, 'variant_name' => 'Groot', 'unit_amount' => '55.00']);

    $own = app(ProductCheckout::class)->lineItems($order->fresh(), $product);

    expect($own)->toHaveCount(1)
        ->and($own[0]['quantity'])->toBe(1)
        ->and($own[0]['price_data']['unit_amount'])->toBe(5500)
        ->and($own[0]['price_data']['product_data']['name'])->toEndWith('Groot');

    $order->items()->sole()->update(['product_variant_id' => $small->id, 'variant_name' => 'Klein', 'unit_amount' => '40.00']);

    expect(app(ProductCheckout::class)->lineItems($order->fresh(), $product))->toBe(['price_shirt' => 1]);
});

test('a product with options cannot be bought straight from the product page', function () {
    actingAsCheckoutUser();
    [$product] = variantProduct();

    $this->post(localized('maison.checkout.store'), [...variantCheckoutDetails(), 'product_id' => $product->id])
        ->assertSessionHasErrors('checkout');

    expect(Order::query()->count())->toBe(0);
});

test('staff save the options of a stock product as a whole', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    [$product, $small, $large] = variantProduct();

    $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => [
            ['id' => $large->id, 'name' => 'Extra groot', 'name_en' => 'X-large', 'name_fr' => '', 'stock_quantity' => 7, 'amount' => '60.00'],
            ['id' => null, 'name' => 'Medium', 'name_en' => '', 'name_fr' => '', 'stock_quantity' => 4, 'amount' => ''],
        ]])
        ->assertSessionHasNoErrors();

    $variants = $product->variants()->get();

    expect($variants->pluck('name')->all())->toBe(['Extra groot', 'Medium'])
        ->and($variants->first()->stock_quantity)->toBe(7)
        ->and((string) $variants->first()->amount)->toBe('60.00')
        ->and($variants->last()->amount)->toBeNull()
        ->and(ProductVariant::query()->whereKey($small->id)->exists())->toBeFalse();
});

test('options belong to the product, are for stock products only and need the permission', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    [$product] = variantProduct();
    $other = ProductVariant::factory()->create();
    $limited = Product::factory()->limitedEdition(5)->create();

    $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => [
            ['id' => $other->id, 'name' => 'Steal', 'stock_quantity' => 1],
        ]])
        ->assertSessionHasErrors('variants.0.id');

    $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $limited->id]), ['variants' => []])
        ->assertNotFound();

    $this->actingAs(User::factory()->create())
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => []])
        ->assertForbidden();

    expect($other->fresh()->name)->not->toBe('Steal');
});

test('option skus are optional, unique across the catalog, and freeze on the order line', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    [$product, $small, $large] = variantProduct();
    $taken = ProductVariant::factory()->create(['sku' => 'TAKEN-1']);

    $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => [
            ['id' => $small->id, 'name' => 'Klein', 'name_en' => 'Small', 'name_fr' => '', 'stock_quantity' => 3, 'amount' => '', 'sku' => 'SHIRT-S'],
            ['id' => $large->id, 'name' => 'Groot', 'name_en' => '', 'name_fr' => '', 'stock_quantity' => 2, 'amount' => '55.00', 'sku' => ''],
        ]])
        ->assertSessionHasNoErrors();

    expect($small->fresh()->sku)->toBe('SHIRT-S')
        ->and($large->fresh()->sku)->toBeNull();

    $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => [
            ['id' => $small->id, 'name' => 'Klein', 'stock_quantity' => 3, 'sku' => 'taken-1'],
            ['id' => $large->id, 'name' => 'Groot', 'stock_quantity' => 2, 'sku' => ''],
        ]])
        ->assertSessionHasErrors('variants.0.sku');

    expect($taken->fresh()->sku)->toBe('TAKEN-1');

    actingAsCheckoutUser();
    variantStripe();
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $small->id, 'quantity' => 1])
        ->assertRedirect();
    $this->post(localized('maison.cart.checkout'), variantCheckoutDetails())
        ->assertRedirect('https://checkout.stripe.com/c/pay/v');

    $order = Order::query()->latest('id')->first();

    expect($order)->not->toBeNull()
        ->and($order->items()->first()?->sku)->toBe('SHIRT-S');
});

test('staff add, replace and remove the photo of an option', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    [$product, $small, $large] = variantProduct();

    $save = fn (array $first, bool $keepLarge = true) => $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => [
            ['id' => $small->id, 'name' => 'Klein', 'stock_quantity' => 3, ...$first],
            ...($keepLarge ? [['id' => $large->id, 'name' => 'Groot', 'stock_quantity' => 2]] : []),
        ]])
        ->assertSessionHasNoErrors();

    $save(['image' => UploadedFile::fake()->image('red.jpg')]);
    $first = $small->fresh()->image_path;
    Storage::disk('public')->assertExists($first);

    $save([]);
    expect($small->fresh()->image_path)->toBe($first);

    $save(['image' => UploadedFile::fake()->image('blue.jpg')]);
    $second = $small->fresh()->image_path;
    expect($second)->not->toBe($first);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    $save(['remove_image' => true]);
    expect($small->fresh()->image_path)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

test('deleting an option or its product deletes its photo', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    [$product, $small, $large] = variantProduct();
    $small->update(['image_path' => UploadedFile::fake()->image('small.jpg')->store('products/variants', 'public')]);
    $large->update(['image_path' => UploadedFile::fake()->image('large.jpg')->store('products/variants', 'public')]);

    $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => [
            ['id' => $large->id, 'name' => 'Groot', 'stock_quantity' => 2],
        ]])
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertMissing($small->image_path);
    Storage::disk('public')->assertExists($large->image_path);

    $this->actingAs($admin)
        ->delete(route('admin.products.destroy', ['locale' => 'nl', 'product' => $product->id]))
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertMissing($large->image_path);
});

test('an option photo must be an image', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    [$product, $small] = variantProduct();

    $this->actingAs($admin)
        ->put(route('admin.products.variants.update', ['locale' => 'nl', 'product' => $product->id]), ['variants' => [
            ['id' => $small->id, 'name' => 'Klein', 'stock_quantity' => 3, 'image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
        ]])
        ->assertSessionHasErrors('variants.0.image');

    expect($small->fresh()->image_path)->toBeNull();
});

test('a bag line shows the photo of its option, else the product photo', function () {
    Storage::fake('public');
    actingAsCheckoutUser();
    [$product, $small, $large] = variantProduct();
    $product->update(['gallery' => ['products/main.jpg']]);
    $small->update(['image_path' => 'products/variants/small.jpg']);

    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $small->id])->assertSessionHasNoErrors();
    $this->post(localized('maison.cart.store'), ['product_id' => $product->id, 'product_variant_id' => $large->id])->assertSessionHasNoErrors();

    $this->get(localized('maison.cart.index'))->assertInertia(fn ($page) => $page
        ->where('cart.lines.0.product.cover_asset', Storage::disk('public')->url('products/variants/small.jpg'))
        ->where('cart.lines.1.product.cover_asset', Storage::disk('public')->url('products/main.jpg'))
    );

    expect(collect($product->fresh()->variantShare())->pluck('image_url')->all())
        ->toBe([Storage::disk('public')->url('products/variants/small.jpg'), null]);
});
