<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\TestCatalogSeeder;

beforeEach(function () {
    User::factory()->create(['email' => 'customer@dev.com']);
    User::factory()->create(['email' => 'user@dev.com']);
});

test('the test catalog has one product of every kind', function () {
    $this->seed(TestCatalogSeeder::class);

    $onRequest = Product::query()->where('slug', TestCatalogSeeder::SLUG_ON_REQUEST)->firstOrFail();
    $upcoming = Product::query()->where('slug', TestCatalogSeeder::SLUG_UPCOMING)->firstOrFail();
    $regular = Product::query()->where('slug', TestCatalogSeeder::SLUG_REGULAR)->firstOrFail();

    expect($onRequest->priceLockFor(null))->toBe('on_request')
        ->and($upcoming->acceptsNotifyRequestsFrom(null))->toBeTrue()
        ->and($regular->isPurchasableBy(null))->toBeTrue()
        ->and(Product::query()->where('type', 'limited_edition')->where('slug', 'like', 'test-%')->count())->toBe(2);
});

test('the test orders take stock and numbers, and seeding twice adds nothing', function () {
    $this->seed(TestCatalogSeeder::class);
    $this->seed(TestCatalogSeeder::class);

    $group = Order::query()->where('status', OrderStatus::Delivered)->with('items')->sole();

    expect(Order::query()->count())->toBe(4)
        ->and($group->items)->toHaveCount(3)
        ->and($group->items->whereNotNull('edition_number'))->toHaveCount(2)
        ->and(Product::query()->where('slug', TestCatalogSeeder::SLUG_REGULAR)->value('stock_quantity'))->toBe(19);
});

test('the test catalog refuses to run in production', function () {
    $this->app['env'] = 'production';

    (new TestCatalogSeeder)->run();

    expect(Product::query()->where('slug', 'like', 'test-%')->exists())->toBeFalse()
        ->and(Order::query()->exists())->toBeFalse();
});
