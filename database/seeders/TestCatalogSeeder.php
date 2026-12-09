<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PriceVisibility;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Edition\EditionAllocator;
use App\Services\Edition\SimpleStock;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Local test data for the storefront: one product of every kind (price on
 * request, coming soon, regular, two limited editions) and a few orders on
 * them, including one that mixes editions with a regular product.
 *
 * Not part of DatabaseSeeder. Run it by hand:
 * php artisan db:seed --class=TestCatalogSeeder
 *
 * Safe to run again: products are matched by slug (an existing one is left as
 * it is, so stock is never reset) and orders by their checkout session id.
 */
class TestCatalogSeeder extends Seeder
{
    public const SLUG_ON_REQUEST = 'test-price-on-request';

    public const SLUG_UPCOMING = 'test-upcoming-product';

    public const SLUG_REGULAR = 'test-regular-product';

    public const SLUG_EDITION_BAG = 'test-edition-travel-bag';

    public const SLUG_EDITION_SCARF = 'test-edition-silk-scarf';

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('TestCatalogSeeder creates fake products and orders and never runs in production.');

            return;
        }

        $products = $this->products();

        $buyer = User::query()->where('email', 'customer@dev.com')->first();
        $second = User::query()->where('email', 'user@dev.com')->first();

        if ($buyer === null || $second === null) {
            $this->command?->warn('Dev users customer@dev.com and user@dev.com are missing: products were seeded, orders were not.');

            return;
        }

        $regular = $products[self::SLUG_REGULAR];
        $bag = $products[self::SLUG_EDITION_BAG];
        $scarf = $products[self::SLUG_EDITION_SCARF];

        $this->order('cs_test_seed_1', $buyer, OrderStatus::Paid, [[$regular, 2]]);
        $this->order('cs_test_seed_2', $buyer, OrderStatus::Delivered, [[$bag, 1], [$regular, 1], [$scarf, 1]]);
        $this->order('cs_test_seed_3', $second, OrderStatus::Shipped, [[$scarf, 1]]);
        $this->order('cs_test_seed_4', $second, OrderStatus::Processing, [[$regular, 3]]);
    }

    /**
     * @return array<string, Product>
     */
    private function products(): array
    {
        $definitions = [
            self::SLUG_ON_REQUEST => [
                'name' => 'Test · Price on request',
                'amount' => '1800.00',
                'price_visibility' => PriceVisibility::Hidden,
                'stock_quantity' => 5,
                'sort_order' => 10,
            ],
            self::SLUG_UPCOMING => [
                'name' => 'Test · Upcoming product',
                'amount' => '120.00',
                'status' => ProductStatus::ComingSoon,
                'stock_quantity' => 0,
                'sort_order' => 11,
            ],
            self::SLUG_REGULAR => [
                'name' => 'Test · Regular product',
                'amount' => '60.00',
                'stock_quantity' => 25,
                'sort_order' => 12,
            ],
            self::SLUG_EDITION_BAG => [
                'name' => 'Test · Edition travel bag',
                'type' => ProductType::LimitedEdition,
                'amount' => '450.00',
                'edition_total' => 10,
                'stock_quantity' => null,
                'sort_order' => 13,
            ],
            self::SLUG_EDITION_SCARF => [
                'name' => 'Test · Edition silk scarf',
                'type' => ProductType::LimitedEdition,
                'amount' => '210.00',
                'edition_total' => 5,
                'stock_quantity' => null,
                'sort_order' => 14,
            ],
        ];

        $products = [];

        foreach ($definitions as $slug => $definition) {
            $product = Product::query()->firstOrNew(['slug' => $slug]);
            $isNew = ! $product->exists;

            if (! $isNew) {
                $products[$slug] = $product;

                continue;
            }

            $product->fill($definition + [
                'type' => ProductType::Simple,
                'status' => ProductStatus::Active,
                'price_visibility' => PriceVisibility::Public,
                'currency' => 'eur',
                'is_published' => true,
                'grants_founding_circle' => false,
                'description' => 'Testproduct voor de winkel.',
            ])->save();

            foreach ($product->translationTargetLocales() as $locale) {
                $product->translations()->updateOrCreate(
                    ['locale' => $locale, 'column' => 'name'],
                    ['value' => $product->name, 'source_hash' => $product->translationSourceHash('name')],
                );
            }

            $products[$slug] = $product->refresh();
        }

        return $products;
    }

    /**
     * Builds one paid-for order the way checkout leaves it: stock taken, one
     * number allocated per limited edition, a payment recorded.
     *
     * @param  list<array{0: Product, 1: int}>  $lines
     */
    private function order(string $sessionId, User $user, OrderStatus $status, array $lines): void
    {
        if (Order::query()->where('stripe_checkout_session_id', $sessionId)->exists()) {
            return;
        }

        DB::transaction(fn () => $this->createOrder($sessionId, $user, $status, $lines));
    }

    /**
     * @param  list<array{0: Product, 1: int}>  $lines
     */
    private function createOrder(string $sessionId, User $user, OrderStatus $status, array $lines): void
    {

        $allocator = app(EditionAllocator::class);
        $stock = app(SimpleStock::class);

        $primary = collect($lines)->first(fn (array $line): bool => $line[0]->isLimitedEdition()) ?? $lines[0];
        $total = collect($lines)->sum(fn (array $line): float => (float) $line[0]->amount * $line[1]);

        $order = Order::query()->create([
            'user_id' => $user->id,
            'product_id' => $primary[0]->id,
            'status' => OrderStatus::Incomplete,
            'name' => $user->name,
            'email' => $user->email,
            'locale' => 'nl',
            'phone' => '+32470000000',
            'shipping_line1' => 'Meir 1',
            'shipping_city' => 'Antwerpen',
            'shipping_postal_code' => '2000',
            'shipping_country' => 'BE',
            'gift_wrap' => false,
            'currency' => 'eur',
            'amount' => number_format($total, 2, '.', ''),
        ]);

        $order->items()->sole()->update(['quantity' => $primary[1], 'unit_amount' => $primary[0]->amount]);

        foreach ($lines as [$product, $quantity]) {
            if ($product->id !== $primary[0]->id) {
                $order->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'unit_amount' => $product->amount]);
            }
        }

        foreach ($lines as [$product, $quantity]) {
            if (! $product->isLimitedEdition()) {
                $stock->reserve($product, $quantity);

                continue;
            }

            $this->holdNumber($allocator, $order, $product);
        }

        if ($primary[0]->isLimitedEdition()) {
            $allocator->allocate($order->refresh());
            $allocator->allocateOtherItems($order);
        }

        $order->forceFill($this->statusColumns($status) + [
            'stripe_checkout_session_id' => $sessionId,
            'stripe_payment_intent_id' => 'pi_test_seed_'.substr($sessionId, -1),
        ])->save();

        Payment::query()->create([
            'order_id' => $order->id,
            'status' => PaymentStatus::Paid,
            'amount' => $order->amount,
            'currency' => 'eur',
            'provider' => 'stripe',
            'stripe_checkout_session_id' => $sessionId,
            'stripe_payment_intent_id' => $order->stripe_payment_intent_id,
        ]);
    }

    private function holdNumber(EditionAllocator $allocator, Order $order, Product $product): void
    {
        $pieceId = EditionPiece::query()
            ->where('product_id', $product->id)
            ->where('status', 'available')
            ->orderBy('edition_number')
            ->value('id');

        if ((int) $order->product_id === (int) $product->id) {
            $allocator->hold($order, $pieceId);

            return;
        }

        $allocator->holdItem($order, $order->items()->where('product_id', $product->id)->firstOrFail(), (int) $pieceId);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusColumns(OrderStatus $status): array
    {
        $columns = ['status' => $status];

        if (in_array($status, [OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            $columns['processing_at'] = now()->subDays(5);
        }

        if (in_array($status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
            $columns['shipped_at'] = now()->subDays(3);
        }

        if ($status === OrderStatus::Delivered) {
            $columns['delivered_at'] = now()->subDay();
            $columns['delivered_on'] = now()->subDay()->toDateString();
        }

        return $columns;
    }
}
