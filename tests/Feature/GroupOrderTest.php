<?php

use App\Enums\RoleEnum;
use App\Jobs\SyncOrderToBrevo;
use App\Mail\OrderConfirmation;
use App\Mail\Orders\AdminNewOrderNotification;
use App\Mail\ShippingNotification;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Brevo\HttpBrevoContacts;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A paid order of the founding racket (Nº 012) and two accessories.
 */
function groupOrderOfThree(): Order
{
    $founding = Product::founding();
    $first = Product::factory()->create(['name' => 'Leather cover', 'amount' => '40.00', 'stock_quantity' => 5]);
    $order = Order::factory()->paid()->create([
        'product_id' => $founding->id,
        'edition_number' => 12,
        'amount' => '329.00',
        'locale' => 'nl',
    ]);
    $order->items()->sole()->update(['unit_amount' => '249.00']);
    $order->items()->create(['product_id' => $first->id, 'quantity' => 2, 'unit_amount' => '40.00']);

    return $order->fresh();
}

test('the buyer\'s confirmation lists every product with its price', function () {
    $order = groupOrderOfThree();

    $html = (new OrderConfirmation($order))->render();

    expect($html)->toContain('Leather cover')
        ->toContain('× 2')
        ->toContain('80,00')
        ->toContain('329,00');
});

test('the team\'s new order mail and the shipping mail list every product too', function () {
    $order = groupOrderOfThree();

    expect((new AdminNewOrderNotification($order))->render())->toContain('Leather cover')->toContain('012')
        ->and((new ShippingNotification($order))->render())->toContain('Leather cover');
});

test('a single product order keeps its original wording', function () {
    $order = Order::factory()->paid()->create(['product_id' => Product::founding()->id, 'edition_number' => 7, 'locale' => 'nl']);

    expect((new OrderConfirmation($order))->render())->not->toContain('border-bottom:1px solid #E8DFD4');
});

test('a set order email lists the frozen children', function () {
    $set = Product::factory()->bundle()->create(['name' => 'Travel Set']);
    $order = Order::factory()->paid()->create([
        'product_id' => $set->id,
        'amount' => '90.00',
        'locale' => 'nl',
    ]);
    $order->items()->sole()->update([
        'quantity' => 2,
        'unit_amount' => '90.00',
        'bundle_snapshot' => [
            ['product_id' => 1, 'product_variant_id' => null, 'quantity' => 1, 'name' => 'Bag'],
            ['product_id' => 2, 'product_variant_id' => null, 'quantity' => 2, 'name' => 'Strap'],
        ],
    ]);

    $html = (new OrderConfirmation($order->fresh(['items.product', 'product'])))->render();

    expect($html)->toContain('Travel Set')
        ->toContain(__('This set includes'))
        ->toContain('Bag × 2')
        ->toContain('Strap × 4')
        ->and((new AdminNewOrderNotification($order->fresh(['items.product', 'product'])))->render())
        ->toContain('Bag × 2')
        ->and((new ShippingNotification($order->fresh(['items.product'])))->render())
        ->toContain('Strap × 4');
});

test('the order sync puts the buyer on the list of every product in the order', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.brevo.com/v3/contacts' => Http::response(['id' => 48])]);
    config(['services.brevo.api_key' => 'test-key']);

    $order = groupOrderOfThree();
    Product::query()->where('slug', Product::FOUNDING_SLUG)->update(['brevo_list_id' => 55]);
    $order->items()->with('product')->get()->last()->product->update(['brevo_list_id' => 56]);

    (new SyncOrderToBrevo($order))->handle(new HttpBrevoContacts);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.brevo.com/v3/contacts'
        && $request->data()['listIds'] === [55, 56]
        && str_contains($request->data()['attributes']['PRODUCT'], 'Leather cover'));
});

test('staff find a group order by any product on it', function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();
    $order = groupOrderOfThree();

    $this->actingAs($admin)
        ->get(route('admin.orders.index', ['search' => 'Leather cover']))
        ->assertInertia(fn ($page) => $page
            ->has('orders.data', 1)
            ->where('orders.data.0.id', (string) $order->id)
            ->where('orders.data.0.product_name', fn ($names) => str_contains($names, 'Leather cover')));
});

test('the success page lists every product of a group order', function () {
    $order = groupOrderOfThree();
    $order->update(['stripe_checkout_session_id' => 'cs_test_group_success']);

    $this->get(route('maison.checkout.success', ['locale' => 'nl', 'session_id' => 'cs_test_group_success']))
        ->assertInertia(fn ($page) => $page
            ->has('items', 2)
            ->where('items.1.name', 'Leather cover')
            ->where('items.1.quantity', 2));
});

test('shipping and follow-up mails of an order without an edition do not print a number', function () {
    $order = Order::factory()->paid()->create(['product_id' => Product::factory()->create()->id, 'edition_number' => null, 'locale' => 'nl']);

    expect((new ShippingNotification($order))->render())->not->toContain('Nr. 000')->toContain('verzonden');
});

test('the member orders list names every product of a group order', function () {
    $member = User::factory()->create();
    $order = groupOrderOfThree();
    $order->update(['user_id' => $member->id]);

    $this->actingAs($member)
        ->get(route('member.orders', ['locale' => 'nl']))
        ->assertInertia(fn ($page) => $page
            ->has('orders', 1)
            ->has('orders.0.items', 2)
            ->where('orders.0.items.1.name', 'Leather cover')
            ->where('orders.0.items.1.qty', 2));
});
