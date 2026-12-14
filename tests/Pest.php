<?php

use App\Enums\EditionPieceStatus;
use App\Models\EditionPiece;
use App\Models\Product;
use App\Models\ProductBundleItem;
use App\Models\User;
use Database\Seeders\DressingItemSeeder;
use Database\Seeders\EditionPieceSeeder;
use Database\Seeders\FaqSeeder;
use Database\Seeders\HomeContentSeeder;
use Database\Seeders\HomeHeroSeeder;
use Database\Seeders\JournalArticleSeeder;
use Database\Seeders\LegalPageSeeder;
use Database\Seeders\OpeningOfferSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\SeoMetaSeeder;
use Database\Seeders\SiteSettingSeeder;
use Database\Seeders\StoryPageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed([
            ProductSeeder::class,
            EditionPieceSeeder::class,
            OpeningOfferSeeder::class,
            JournalArticleSeeder::class,
            SiteSettingSeeder::class,
            HomeHeroSeeder::class,
            HomeContentSeeder::class,
            StoryPageSeeder::class,
            FaqSeeder::class,
            DressingItemSeeder::class,
            LegalPageSeeder::class,
            SeoMetaSeeder::class,
        ]);
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function defaultLocale(): string
{
    return config('maison.default_locale');
}

function localized(string $name, array $parameters = [], bool $absolute = true): string
{
    return route($name, ['locale' => defaultLocale(), ...$parameters], $absolute);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function actingAsCheckoutUser(array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    test()->actingAs($user);

    return $user;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function checkoutPayload(array $overrides = []): array
{
    $product = Product::founding();

    $editionPieceId = $overrides['edition_piece_id'] ?? EditionPiece::query()
        ->where('product_id', $product?->id)
        ->where('status', EditionPieceStatus::Available)
        ->orderBy('edition_number')
        ->value('id');

    return [
        'name' => 'Test Buyer',
        'email' => 'buyer@example.com',
        'shipping_line1' => 'Meir 1',
        'shipping_city' => 'Antwerpen',
        'shipping_postal_code' => '2000',
        'shipping_country' => 'BE',
        'edition_piece_id' => $editionPieceId,
        'gift_wrap' => false,
        'accept_terms' => '1',
        ...$overrides,
    ];
}

function fakeDeepLTranslations(): void
{
    config(['services.deepl.key' => 'test-key:fx']);

    Http::fake(function ($request) {
        $target = (string) $request->data()['target_lang'];
        $label = match (true) {
            str_starts_with($target, 'EN') => 'EN',
            str_starts_with($target, 'FR') => 'FR',
            str_starts_with($target, 'NL') => 'NL',
            default => $target,
        };
        $texts = $request->data()['text'];
        $texts = is_array($texts) ? $texts : [$texts];

        return Http::response([
            'translations' => array_map(
                fn (string $text): array => ['text' => $label.' '.$text],
                $texts,
            ),
        ]);
    });
}

/** @return array{0: Product, 1: Product, 2: Product} */
function bundleWithChildren(): array
{
    $bag = Product::factory()->create(['name' => 'Bag', 'amount' => '80.00', 'stock_quantity' => 5, 'stripe_price_id' => 'price_bag']);
    $strap = Product::factory()->create(['name' => 'Strap', 'amount' => '20.00', 'stock_quantity' => 4, 'stripe_price_id' => 'price_strap']);
    $set = Product::factory()->bundle()->create(['name' => 'Travel Set', 'amount' => '90.00', 'stripe_price_id' => 'price_set']);

    ProductBundleItem::factory()->create([
        'bundle_product_id' => $set->id,
        'child_product_id' => $bag->id,
        'quantity' => 1,
        'position' => 0,
    ]);
    ProductBundleItem::factory()->create([
        'bundle_product_id' => $set->id,
        'child_product_id' => $strap->id,
        'quantity' => 2,
        'position' => 1,
    ]);

    return [$set, $bag, $strap];
}
