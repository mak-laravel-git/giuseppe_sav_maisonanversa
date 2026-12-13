<?php

use App\Enums\RoleEnum;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

function giftOrder(array $attributes = []): Order
{
    $product = Product::factory()->create(['name' => 'Court Bag']);
    $order = Order::factory()->create([
        'product_id' => $product->id,
        'name' => 'Ada Buyer',
        'shipping_line1' => 'Meir 1',
        'shipping_city' => 'Antwerpen',
        'shipping_postal_code' => '2000',
        'shipping_country' => 'BE',
        ...$attributes,
    ]);

    OrderItem::factory()->create([
        'order_id' => $order->id,
        'product_id' => Product::factory()->create(['name' => 'Second Piece'])->id,
        'quantity' => 2,
        'unit_amount' => '123.45',
    ]);

    return $order->fresh();
}

test('the packing slip lists the parcel and the address and never a price', function () {
    $order = giftOrder();

    $response = $this->actingAs($this->admin)
        ->get(route('admin.orders.packing-slip', ['locale' => 'nl', 'order' => $order]))
        ->assertOk()
        ->assertSee($order->reference())
        ->assertSee('Court Bag')
        ->assertSee('Second Piece')
        ->assertSee('Ada Buyer')
        ->assertSee('Meir 1')
        ->assertDontSee('€')
        ->assertDontSee('123.45')
        ->assertDontSee('123,45');

    foreach ($order->items as $item) {
        $response->assertDontSee((string) $item->unit_amount);
    }
});

test('a gift order shows its message on the slip and a plain order shows no gift box', function () {
    $gift = giftOrder(['gift_wrap' => true, 'gift_message' => 'Happy birthday, Mum']);
    $plain = giftOrder(['gift_wrap' => false, 'gift_message' => 'left over']);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.packing-slip', ['locale' => 'nl', 'order' => $gift]))
        ->assertSee('Happy birthday, Mum');

    $this->actingAs($this->admin)
        ->get(route('admin.orders.packing-slip', ['locale' => 'nl', 'order' => $plain]))
        ->assertDontSee('left over');
});

test('a customer cannot open a packing slip', function () {
    $order = giftOrder();

    $this->actingAs(User::factory()->create())
        ->get(route('admin.orders.packing-slip', ['locale' => 'nl', 'order' => $order]))
        ->assertForbidden();

    $this->get(route('admin.orders.packing-slip', ['locale' => 'nl', 'order' => $order]))
        ->assertForbidden();
});

test('a set line on the packing slip lists its frozen children', function () {
    $set = Product::factory()->bundle()->create(['name' => 'Travel Set']);
    $order = Order::factory()->create([
        'product_id' => $set->id,
        'name' => 'Ada Buyer',
        'shipping_line1' => 'Meir 1',
        'shipping_city' => 'Antwerpen',
        'shipping_postal_code' => '2000',
        'shipping_country' => 'BE',
    ]);

    $order->items()->where('product_id', $set->id)->sole()->update([
        'quantity' => 2,
        'unit_amount' => '90.00',
        'bundle_snapshot' => [
            ['product_id' => 1, 'product_variant_id' => null, 'quantity' => 1, 'name' => 'Bag'],
            ['product_id' => 2, 'product_variant_id' => null, 'quantity' => 2, 'name' => 'Strap'],
        ],
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.orders.packing-slip', ['locale' => 'nl', 'order' => $order]))
        ->assertOk()
        ->assertSee('Travel Set')
        ->assertSee(__('This set includes'))
        ->assertSee('Bag × 2')
        ->assertSee('Strap × 4')
        ->assertDontSee('90.00');
});
