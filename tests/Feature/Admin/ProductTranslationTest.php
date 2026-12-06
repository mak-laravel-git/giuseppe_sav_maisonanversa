<?php

use App\Enums\ProductType;
use App\Enums\RoleEnum;
use App\Jobs\TranslateModelJob;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

test('staff can view a product detail page with translation props', function () {
    $product = Product::factory()->create([
        'name' => 'Detail Product',
        'eyebrow' => 'Eyebrow copy',
        'hero_eyebrow' => 'Hero eyebrow copy',
        'hero_subtitle' => 'Hero subtitle copy',
        'description' => 'Description copy',
        'expected_delivery_label' => 'Q1 2027',
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.products.show', ['locale' => 'nl', 'product' => $product->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/products/show')
            ->has('auth.user')
            ->where('product.id', $product->id)
            ->where('product.name', 'Detail Product')
            ->has('locales', 3)
            ->has('translations.nl')
            ->has('translations.en')
            ->has('translations.fr')
            ->has('translationStatus.nl')
            ->has('translationStatus.en')
            ->has('translationStatus.fr')
            ->has('faqTranslations')
            ->has('faqTranslationStatus')
            ->has('sectionTranslations.nl')
            ->has('sectionTranslationStatus.nl')
        );
});

test('product detail page shows translated content for the active locale', function () {
    $product = Product::factory()->create([
        'name' => 'English source name',
        'eyebrow' => 'English eyebrow',
        'hero_eyebrow' => 'English hero eyebrow',
        'hero_subtitle' => 'English hero subtitle',
        'description' => 'English description',
        'expected_delivery_label' => 'Q1 2027',
    ]);

    foreach ([
        'name' => 'Nom source en français',
        'eyebrow' => 'Accroche française',
        'hero_eyebrow' => 'Accroche héros française',
        'hero_subtitle' => 'Sous-titre héros français',
        'description' => 'Description française',
        'expected_delivery_label' => 'T1 2027',
    ] as $column => $value) {
        $product->translations()->updateOrCreate(
            ['locale' => 'fr', 'column' => $column],
            ['value' => $value, 'source_hash' => $product->translationSourceHash($column)],
        );
    }

    $this->actingAs($this->admin)
        ->get(route('admin.products.show', ['locale' => 'fr', 'product' => $product->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/products/show')
            ->where('product.name', 'Nom source en français')
            ->where('product.eyebrow', 'Accroche française')
            ->where('product.hero_eyebrow', 'Accroche héros française')
            ->where('product.hero_subtitle', 'Sous-titre héros français')
            ->where('product.description', 'Description française')
            ->where('product.expected_delivery_label', 'T1 2027')
        );
});

test('creating a product stores deepl translations for the six fields in english and french only', function () {
    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.store', ['locale' => 'nl']), [
            'name' => 'DeepL Product Naam',
            'slug' => 'deepl-product-naam',
            'type' => ProductType::Simple->value,
            'amount' => '59.00',
            'stock_quantity' => 5,
            'is_published' => true,
            'grants_founding_circle' => false,
            'eyebrow' => 'DeepL Eyebrow',
            'hero_eyebrow' => 'DeepL Hero Eyebrow',
            'hero_subtitle' => 'DeepL Hero Subtitle',
            'description' => 'DeepL Description',
            'expected_delivery_label' => 'DeepL Levering',
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'deepl-product-naam')->firstOrFail();

    expect($product->translations()->count())->toBe(12)
        ->and($product->translations()->where('locale', 'nl')->exists())->toBeFalse()
        ->and($product->translated('name', 'nl'))->toBe('DeepL Product Naam')
        ->and($product->translated('name', 'en'))->toBe('EN DeepL Product Naam')
        ->and($product->translated('description', 'fr'))->toBe('FR DeepL Description');
});

test('creating a product never translates the dutch source and only fills english and french', function () {
    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.store', ['locale' => 'nl']), [
            'name' => 'Autumn Collection Piece',
            'slug' => 'autumn-collection-piece',
            'type' => ProductType::Simple->value,
            'amount' => '75.00',
            'stock_quantity' => 3,
            'is_published' => true,
            'grants_founding_circle' => false,
            'description' => 'A limited seasonal piece crafted in-house.',
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'autumn-collection-piece')->firstOrFail();

    expect($product->translated('name', 'nl'))->toBe('Autumn Collection Piece')
        ->and($product->translated('name', 'en'))->toBe('EN Autumn Collection Piece')
        ->and($product->translated('name', 'fr'))->toBe('FR Autumn Collection Piece');
});

test('staff can manually update the translations of the active language only', function () {
    $product = Product::factory()->create([
        'name' => 'Bron naam',
        'eyebrow' => 'Bron eyebrow',
        'hero_eyebrow' => 'Bron hero eyebrow',
        'hero_subtitle' => 'Bron hero subtitle',
        'description' => 'Bron beschrijving',
        'expected_delivery_label' => 'Bron levering',
    ]);

    $product->translations()->create([
        'locale' => 'fr',
        'column' => 'name',
        'value' => 'Nom FR existant',
        'source_hash' => $product->translationSourceHash('name'),
    ]);

    Queue::fake();

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'en',
            'en' => [
                'name' => 'Custom EN name',
                'eyebrow' => 'Custom EN eyebrow',
                'hero_eyebrow' => 'Custom EN hero eyebrow',
                'hero_subtitle' => 'Custom EN hero subtitle',
                'description' => 'Custom EN description',
                'expected_delivery_label' => 'Custom EN delivery',
            ],
        ])
        ->assertRedirect(route('admin.products.show', ['locale' => 'nl', 'product' => $product->id]));

    $product->refresh();

    expect($product->name)->toBe('Bron naam')
        ->and($product->translated('name', 'nl'))->toBe('Bron naam')
        ->and($product->translated('name', 'en'))->toBe('Custom EN name')
        ->and($product->translated('description', 'en'))->toBe('Custom EN description')
        ->and($product->translated('expected_delivery_label', 'en'))->toBe('Custom EN delivery')
        ->and($product->translated('name', 'fr'))->toBe('Nom FR existant')
        ->and($product->translations()->where('locale', 'nl')->exists())->toBeFalse()
        ->and($product->translations()->where('locale', 'en')->where('is_manual', true)->count())->toBe(6);

    Queue::assertNothingPushed();
});

test('saving translations without changing a value does not lock or store it', function () {
    $product = Product::factory()->create([
        'name' => 'Bron naam',
        'description' => 'Bron beschrijving',
    ]);

    $product->translations()->create([
        'locale' => 'en',
        'column' => 'name',
        'value' => 'Machine name',
        'source_hash' => $product->translationSourceHash('name'),
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'en',
            'en' => [
                'name' => 'Machine name',
                'description' => 'Bron beschrijving',
            ],
        ])
        ->assertRedirect();

    $product->refresh();

    expect($product->translations()->where('locale', 'en')->where('column', 'name')->value('is_manual'))->toBeFalse()
        ->and($product->translations()->where('locale', 'en')->where('column', 'description')->exists())->toBeFalse();
});

test('saving the dutch tab updates only the dutch source and never calls deepl', function () {
    $product = Product::factory()->create([
        'name' => 'Bron naam',
        'eyebrow' => 'Bron eyebrow',
        'description' => 'Bron beschrijving',
    ]);

    $product->translations()->delete();
    $product->translations()->create([
        'locale' => 'en',
        'column' => 'description',
        'value' => 'Hand written description',
        'source_hash' => $product->translationSourceHash('description'),
        'is_manual' => true,
    ]);

    config(['services.deepl.key' => 'test-key:fx']);
    Http::fake();
    Queue::fake();

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'nl',
            'nl' => [
                'name' => 'Nieuwe naam',
                'eyebrow' => 'Bron eyebrow',
                'description' => 'Nieuwe beschrijving',
                'expected_delivery_label' => '',
            ],
        ])
        ->assertRedirect(route('admin.products.show', ['locale' => 'nl', 'product' => $product->id]));

    $product->refresh();

    expect($product->name)->toBe('Nieuwe naam')
        ->and($product->description)->toBe('Nieuwe beschrijving')
        ->and($product->expected_delivery_label)->toBeNull()
        ->and($product->translated('name', 'nl'))->toBe('Nieuwe naam')
        // Other languages keep their current text until Retranslate is used on them.
        ->and($product->translated('name', 'en'))->toBe('Nieuwe naam')
        ->and($product->translations()->where('column', 'eyebrow')->exists())->toBeFalse()
        ->and($product->translated('description', 'en'))->toBe('Hand written description')
        ->and($product->translations()->where('locale', 'nl')->exists())->toBeFalse();

    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('saving translations rejects an unknown language and a missing target language', function () {
    $product = Product::factory()->create(['name' => 'Bron naam']);

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'de',
            'de' => ['name' => 'Eigener Name'],
        ])
        ->assertSessionHasErrors('target_locale');

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'en' => ['name' => 'Custom EN name'],
        ])
        ->assertSessionHasErrors('target_locale');

    expect($product->fresh()->name)->toBe('Bron naam')
        ->and($product->translations()->count())->toBe(0);
});

test('the dutch name cannot be saved empty from the translations dialog', function () {
    $product = Product::factory()->create(['name' => 'Bron naam']);

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'nl',
            'nl' => ['name' => ''],
        ])
        ->assertSessionHasErrors('nl.name');

    expect($product->fresh()->name)->toBe('Bron naam');
});

test('editing product source requeues deepl for english and french only', function () {
    fakeDeepLTranslations();

    $product = Product::factory()->create([
        'name' => 'Original source name',
        'slug' => 'original-source-name',
        'description' => 'Original description',
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), [
            'name' => 'Updated source name',
            'slug' => 'original-source-name',
            'type' => ProductType::Simple->value,
            'amount' => (string) $product->amount,
            'stock_quantity' => $product->stock_quantity,
            'is_published' => true,
            'grants_founding_circle' => false,
            'description' => 'Updated description',
            'gallery_keep' => [],
        ])
        ->assertRedirect(route('admin.products.show', ['locale' => 'nl', 'product' => $product->id]));

    $product->refresh();

    expect($product->name)->toBe('Updated source name')
        ->and($product->translated('name', 'nl'))->toBe('Updated source name')
        ->and($product->translated('name', 'en'))->toBe('EN Updated source name')
        ->and($product->translated('description', 'fr'))->toBe('FR Updated description')
        ->and($product->translations()->where('locale', 'nl')->exists())->toBeFalse();
});

test('saving a product only queues the source columns that changed', function () {
    $product = Product::factory()->create([
        'name' => 'Stable name',
        'slug' => 'stable-name',
        'description' => 'Original description',
    ]);

    Queue::fake();

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), [
            'name' => 'Stable name',
            'slug' => 'stable-name',
            'type' => ProductType::Simple->value,
            'amount' => (string) $product->amount,
            'stock_quantity' => $product->stock_quantity,
            'is_published' => true,
            'grants_founding_circle' => false,
            'description' => 'Changed description',
            'gallery_keep' => [],
        ])
        ->assertRedirect();

    Queue::assertPushed(TranslateModelJob::class, fn (TranslateModelJob $job): bool => $job->modelClass === Product::class
        && $job->modelId === $product->id
        && $job->onlyColumns === ['description']
        && $job->force === false);
});

test('a hand-edited translation survives a later source change while other columns update', function () {
    fakeDeepLTranslations();

    $product = Product::factory()->create([
        'name' => 'Bron naam',
        'description' => 'Bron beschrijving',
    ]);
    $product->translations()->delete();

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'en',
            'en' => ['name' => 'Hand edited name', 'description' => 'Hand edited description'],
        ])
        ->assertRedirect();

    $product->forceFill(['name' => 'Nieuwe bron naam', 'description' => 'Nieuwe beschrijving'])->save();
    TranslateModelJob::dispatchSync(Product::class, $product->id, null, ['name', 'description']);

    $product->refresh();

    expect($product->translated('name', 'en'))->toBe('Hand edited name')
        ->and($product->translated('description', 'en'))->toBe('Hand edited description')
        ->and($product->translated('name', 'fr'))->toBe('FR Nieuwe bron naam')
        ->and($product->translated('description', 'fr'))->toBe('FR Nieuwe beschrijving');
});

test('staff can retranslate a single product locale from source', function () {
    fakeDeepLTranslations();

    $product = Product::factory()->create([
        'name' => 'Single locale source name',
        'description' => 'Single locale source description',
    ]);

    foreach (['name', 'eyebrow', 'hero_eyebrow', 'hero_subtitle', 'description', 'expected_delivery_label'] as $column) {
        $product->translations()->updateOrCreate(
            ['locale' => 'en', 'column' => $column],
            ['value' => "Keep EN {$column}", 'source_hash' => $product->translationSourceHash($column)],
        );
        $product->translations()->updateOrCreate(
            ['locale' => 'fr', 'column' => $column],
            ['value' => "Keep FR {$column}", 'source_hash' => $product->translationSourceHash($column), 'is_manual' => true],
        );
    }

    $this->actingAs($this->admin)
        ->post(route('admin.products.translate', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'fr',
        ])
        ->assertRedirect(route('admin.products.show', ['locale' => 'nl', 'product' => $product->id]));

    $product->refresh();

    expect($product->translated('name', 'fr'))->toBe('FR Single locale source name')
        ->and($product->translated('description', 'fr'))->toBe('FR Single locale source description')
        ->and($product->translations()->where('locale', 'fr')->where('column', 'name')->value('is_manual'))->toBeFalse()
        ->and($product->translated('name', 'en'))->toBe('Keep EN name');
});

test('retranslating requires a known target language', function () {
    $product = Product::factory()->create(['name' => 'Hervertaal naam']);

    Queue::fake();

    $this->actingAs($this->admin)
        ->post(route('admin.products.translate', ['locale' => 'nl', 'product' => $product->id]))
        ->assertSessionHasErrors('target_locale');

    $this->actingAs($this->admin)
        ->post(route('admin.products.translate', ['locale' => 'nl', 'product' => $product->id]), ['target_locale' => 'de'])
        ->assertSessionHasErrors('target_locale');

    Queue::assertNothingPushed();
});

test('saving translations never calls deepl', function () {
    $product = Product::factory()->create(['name' => 'Bron naam']);

    config(['services.deepl.key' => 'test-key:fx']);
    Http::fake();
    Queue::fake();

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'fr',
            'fr' => ['name' => 'Nom FR'],
        ])
        ->assertRedirect();

    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('staff can manually store product seo translations independently', function () {
    $product = Product::factory()->create([
        'name' => 'Bron naam',
        'description' => 'Bron beschrijving',
        'meta_title' => 'Bron meta titel',
        'meta_description' => 'Bron meta beschrijving',
        'meta_keywords' => 'bron, keywords',
    ]);

    foreach (['en' => 'EN', 'fr' => 'FR'] as $targetLocale => $prefix) {
        $this->actingAs($this->admin)
            ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
                'target_locale' => $targetLocale,
                $targetLocale => [
                    'name' => "{$prefix} name",
                    'description' => "{$prefix} description",
                    'meta_title' => "{$prefix} meta title",
                    'meta_description' => "{$prefix} meta description",
                    'meta_keywords' => strtolower($prefix).', keywords',
                ],
            ])
            ->assertRedirect(route('admin.products.show', ['locale' => 'nl', 'product' => $product->id]));
    }

    $product->refresh();

    expect($product->meta_title)->toBe('Bron meta titel')
        ->and($product->translated('meta_title', 'en'))->toBe('EN meta title')
        ->and($product->translated('meta_description', 'fr'))->toBe('FR meta description')
        ->and($product->translated('meta_keywords', 'nl'))->toBe('bron, keywords');
});
test('empty seo source is not deepl translated and does not inflate translation counts', function () {
    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.store', ['locale' => 'nl']), [
            'name' => 'Empty Seo Product',
            'slug' => 'empty-seo-product',
            'type' => ProductType::Simple->value,
            'amount' => '19.00',
            'stock_quantity' => 1,
            'is_published' => true,
            'grants_founding_circle' => false,
            'description' => 'Catalog copy only',
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'empty-seo-product')->firstOrFail();

    expect($product->meta_title)->toBeNull()
        ->and($product->translations()->whereIn('column', ['meta_title', 'meta_description', 'meta_keywords'])->count())->toBe(0)
        ->and($product->translated('name', 'en'))->toBe('EN Empty Seo Product');
});

test('filled seo source is deepl translated per locale', function () {
    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.store', ['locale' => 'nl']), [
            'name' => 'Filled Seo Product',
            'slug' => 'filled-seo-product',
            'type' => ProductType::Simple->value,
            'amount' => '21.00',
            'stock_quantity' => 1,
            'is_published' => true,
            'grants_founding_circle' => false,
            'meta_title' => 'Seo Title Source',
            'meta_description' => 'Seo Description Source',
            'meta_keywords' => 'seo, keywords',
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'filled-seo-product')->firstOrFail();

    expect($product->translated('meta_title', 'en'))->toBe('EN Seo Title Source')
        ->and($product->translated('meta_description', 'fr'))->toBe('FR Seo Description Source')
        ->and($product->translated('meta_keywords', 'nl'))->toBe('seo, keywords')
        ->and($product->translations()->whereIn('column', ['meta_title', 'meta_description', 'meta_keywords'])->count())->toBe(6);
});
