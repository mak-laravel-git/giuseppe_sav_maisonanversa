<?php

use App\Enums\ProductType;
use App\Enums\RoleEnum;
use App\Jobs\TranslateModelJob;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Queue;

const LONG_DESCRIPTION_SOURCE = "Elke match begint lang voor de eerste slag.\n\n## Op de baan\nHeritage is een racket voor wie het spel wil sturen.\n\n## De details\nDe greep is echt rundleder.";

function actingAsProductAdmin(): User
{
    test()->seed([PermissionSeeder::class, RoleSeeder::class]);

    $admin = User::factory()->admin()->create();
    $admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $admin->syncTypeFromRoles();

    return $admin;
}

/**
 * @return array<string, mixed>
 */
function productUpdatePayload(Product $product, array $overrides = []): array
{
    return [
        'name' => $product->name,
        'slug' => $product->slug,
        'type' => ProductType::Simple->value,
        'amount' => (string) $product->amount,
        'stock_quantity' => $product->stock_quantity,
        'is_published' => true,
        'grants_founding_circle' => false,
        'gallery_keep' => [],
        ...$overrides,
    ];
}

test('staff can save the long description and it is trimmed', function () {
    $admin = actingAsProductAdmin();
    $product = Product::factory()->create(['description' => 'Kort']);

    $this->actingAs($admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), productUpdatePayload($product, [
            'description' => 'Kort',
            'long_description' => '  '.LONG_DESCRIPTION_SOURCE."\n\n ",
        ]))
        ->assertRedirect();

    expect($product->fresh()->long_description)->toBe(LONG_DESCRIPTION_SOURCE);
});

test('the long description is optional and cleared when left empty', function () {
    $admin = actingAsProductAdmin();
    $product = Product::factory()->create(['long_description' => LONG_DESCRIPTION_SOURCE]);

    $this->actingAs($admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), productUpdatePayload($product, [
            'long_description' => '',
        ]))
        ->assertRedirect();

    expect($product->fresh()->long_description)->toBeNull();
});

test('the long description rejects absurdly long text', function () {
    $admin = actingAsProductAdmin();
    $product = Product::factory()->create();

    $this->actingAs($admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), productUpdatePayload($product, [
            'long_description' => str_repeat('a', 60001),
        ]))
        ->assertSessionHasErrors('long_description');
});

test('the product page sends the long description as blocks per language', function () {
    $product = Product::factory()->create([
        'slug' => 'long-description-product',
        'is_published' => true,
        'long_description' => LONG_DESCRIPTION_SOURCE,
    ]);

    $product->translations()->create([
        'locale' => 'en',
        'column' => 'long_description',
        'value' => "Every match starts long before the first stroke.\n\n## On the court\nA racket for those who steer the game.",
        'source_hash' => $product->translationSourceHash('long_description'),
    ]);

    $this->get('/nl/products/long-description-product')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.long_description_blocks.0', ['type' => 'paragraph', 'text' => 'Elke match begint lang voor de eerste slag.'])
            ->where('product.long_description_blocks.1', ['type' => 'heading', 'text' => 'Op de baan'])
            ->has('product.long_description_blocks', 5));

    $this->get('/en/products/long-description-product')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.long_description_blocks.1', ['type' => 'heading', 'text' => 'On the court'])
            ->has('product.long_description_blocks', 3));

    // French has no translation yet: the Dutch source is shown instead of nothing.
    $this->get('/fr/products/long-description-product')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.long_description_blocks.1', ['type' => 'heading', 'text' => 'Op de baan']));
});

test('a product without a long description sends no blocks so no link is rendered', function () {
    Product::factory()->create([
        'slug' => 'no-long-description-product',
        'is_published' => true,
        'long_description' => null,
    ]);

    $this->get('/nl/products/no-long-description-product')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('product.long_description', '')
            ->where('product.long_description_blocks', []));
});

test('changing only the long description queues just that column', function () {
    $admin = actingAsProductAdmin();
    $product = Product::factory()->create(['description' => 'Kort', 'long_description' => null]);

    Queue::fake();

    $this->actingAs($admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), productUpdatePayload($product, [
            'description' => 'Kort',
            'long_description' => LONG_DESCRIPTION_SOURCE,
        ]))
        ->assertRedirect();

    Queue::assertPushed(TranslateModelJob::class, fn (TranslateModelJob $job): bool => $job->modelClass === Product::class
        && $job->onlyColumns === ['long_description']);
});

test('translating the long description keeps the subheading markers outside deepl', function () {
    $product = Product::factory()->create(['long_description' => null]);

    fakeDeepLTranslations();

    $product->forceFill(['long_description' => LONG_DESCRIPTION_SOURCE])->save();
    TranslateModelJob::dispatchSync(Product::class, $product->id, ['en'], ['long_description']);

    $product->refresh();

    expect($product->translated('long_description', 'en'))->toBe(
        "EN Elke match begint lang voor de eerste slag.\n\n## EN Op de baan\n\nEN Heritage is een racket voor wie het spel wil sturen.\n\n## EN De details\n\nEN De greep is echt rundleder."
    )->and($product->translated('long_description', 'nl'))->toBe(LONG_DESCRIPTION_SOURCE)
        ->and($product->translations()->where('locale', 'nl')->exists())->toBeFalse();
});

test('a hand-edited long description translation is not overwritten by deepl', function () {
    $product = Product::factory()->create(['long_description' => 'Oude tekst']);
    $product->translations()->delete();

    $product->translations()->create([
        'locale' => 'fr',
        'column' => 'long_description',
        'value' => 'Texte corrigé à la main',
        'source_hash' => $product->translationSourceHash('long_description'),
        'is_manual' => true,
    ]);

    fakeDeepLTranslations();

    $product->forceFill(['long_description' => 'Nieuwe tekst'])->save();
    TranslateModelJob::dispatchSync(Product::class, $product->id, null, ['long_description']);

    $product->refresh();

    expect($product->translated('long_description', 'fr'))->toBe('Texte corrigé à la main')
        ->and($product->translated('long_description', 'en'))->toBe('EN Nieuwe tekst');
});
