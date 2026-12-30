<?php

use App\Enums\OrderStatus;
use App\Enums\RoleEnum;
use App\Jobs\Orders\SendOrderStatusUpdatedBuyerMail;
use App\Mail\Orders\OrderStatusUpdated;
use App\Models\Order;
use App\Models\User;
use App\Support\Carrier;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    Queue::fake();
    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::ADMIN->value);
    $this->customer = User::factory()->create();
    $this->order = Order::factory()->forUser($this->customer)->paid()->create([
        'locale' => 'nl', 'shipping_postal_code' => '2000', 'shipping_country' => 'BE',
    ]);
});

test('shipping with a tracking number tells the customer by mail and in the account', function () {
    $this->actingAs($this->admin)
        ->patch(route('admin.orders.update', ['locale' => 'nl', 'order' => $this->order->id]), [
            'status' => 'shipped', 'message' => 'Onderweg.',
            'carrier' => 'bpost', 'tracking_number' => ' 323210742359953080205037 ',
        ])
        ->assertSessionHasNoErrors();

    $order = $this->order->fresh();
    $url = 'https://track.bpost.cloud/btr/web/#/search?lang=nl&itemCode=323210742359953080205037&postalCode=2000';
    expect($order)->status->toBe(OrderStatus::Shipped)->tracking_number->toBe('323210742359953080205037');

    $mail = (new OrderStatusUpdated($order, $order->statusEvents()->reorder()->latest('id')->first()))->render();
    expect($mail)->toContain('bpost')->toContain('323210742359953080205037')->toContain(e($url))->toContain('Volg je pakket')->toContain('Verzonden');

    $this->actingAs($this->customer)
        ->get(route('member.orders.show', ['locale' => 'nl', 'order' => $order->id]))
        ->assertInertia(fn ($page) => $page
            ->where('order.tracking.carrier', 'bpost')
            ->where('order.tracking.url', $url));
});

test('an order can be shipped without a number and gets it later', function (bool $notify) {
    $this->actingAs($this->admin)
        ->patch(route('admin.orders.update', ['locale' => 'nl', 'order' => $this->order->id]), ['status' => 'shipped', 'message' => 'Onderweg.'])
        ->assertSessionHasNoErrors();
    expect($this->order->fresh()->tracking())->toBeNull();

    $this->patch(route('admin.orders.tracking', ['locale' => 'nl', 'order' => $this->order->id]), [
        'carrier' => 'Fietskoerier Antwerpen', 'tracking_number' => 'FK-1',
        'tracking_url' => 'https://fietskoerier.example/FK-1', 'notify' => $notify,
    ])->assertSessionHasNoErrors();

    expect($this->order->fresh()->tracking())
        ->toBe(['carrier' => 'Fietskoerier Antwerpen', 'number' => 'FK-1', 'url' => 'https://fietskoerier.example/FK-1']);
    Queue::assertPushed(SendOrderStatusUpdatedBuyerMail::class, $notify ? 2 : 1);
})->with([true, false]);

test('tracking details are checked', function (array $input, string $field) {
    $this->order->update(['status' => OrderStatus::Shipped, 'shipped_at' => now()]);

    $this->actingAs($this->admin)
        ->patch(route('admin.orders.tracking', ['locale' => 'nl', 'order' => $this->order->id]), $input)
        ->assertSessionHasErrors($field);
})->with([
    'no carrier' => [['tracking_number' => '1'], 'carrier'],
    'no number' => [['carrier' => 'dhl'], 'tracking_number'],
    'script link' => [['carrier' => 'X', 'tracking_number' => '1', 'tracking_url' => 'javascript:alert(1)'], 'tracking_url'],
    'plain http link' => [['carrier' => 'X', 'tracking_number' => '1', 'tracking_url' => 'http://x.example'], 'tracking_url'],
]);

test('tracking cannot be added before the order is shipped, nor by a customer', function () {
    $url = route('admin.orders.tracking', ['locale' => 'nl', 'order' => $this->order->id]);
    $input = ['carrier' => 'dhl', 'tracking_number' => '1'];

    $this->actingAs($this->customer)->patch($url, $input);
    expect($this->order->fresh()->tracking_number)->toBeNull();

    $this->actingAs($this->admin)->patch($url, $input)->assertSessionHasErrors('tracking_number');
});

test('a carrier typed by hand is recognised', function (string $typed, ?string $key) {
    expect(Carrier::key($typed))->toBe($key);
})->with([['DHL Express', 'dhl'], ['Bpost', 'bpost'], ['Mondial Relay', 'mondial_relay'], ['Post NL', 'postnl'], ['Fietskoerier', null], ['', null]]);
