<?php

use App\Enums\ProductType;
use App\Enums\RoleEnum;
use App\Jobs\TranslateModelJob;
use App\Models\Concerns\TranslatesWithDeepL;
use App\Models\Product;
use App\Models\ProductFaq;
use App\Models\ProductSection;
use App\Models\ProductSectionItem;
use App\Models\User;
use App\Services\Stripe\StripeCatalog;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function sourceLanguagePayload(Product $product, array $overrides = []): array
{
    return [
        'name' => $product->name,
        'slug' => $product->slug,
        'type' => ProductType::Simple->value,
        'amount' => (string) $product->amount,
        'stock_quantity' => $product->stock_quantity,
        'is_published' => true,
        'grants_founding_circle' => false,
        'description' => $product->description,
        'gallery_keep' => [],
        ...$overrides,
    ];
}

test('a product created in english keeps the english text and translates dutch and french from it', function () {
    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.store', ['locale' => 'en']), [
            'name' => 'Carbon Racket',
            'slug' => 'carbon-racket',
            'type' => ProductType::Simple->value,
            'amount' => '75.00',
            'stock_quantity' => 3,
            'is_published' => true,
            'grants_founding_circle' => false,
            'description' => 'Crafted in-house.',
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'carbon-racket')->firstOrFail();

    expect($product->name)->toBe('Carbon Racket')
        ->and($product->translationSourceLocale('name'))->toBe('en')
        ->and($product->translated('name', 'en'))->toBe('Carbon Racket')
        ->and($product->translated('name', 'nl'))->toBe('NL Carbon Racket')
        ->and($product->translated('description', 'fr'))->toBe('FR Crafted in-house.')
        ->and($product->translations()->where('locale', 'en')->exists())->toBeFalse();

    Http::assertSent(fn (Request $request): bool => ($request->data()['source_lang'] ?? null) === 'EN');
    Http::assertNotSent(fn (Request $request): bool => ($request->data()['target_lang'] ?? null) === 'EN');
});

test('a product created in dutch records no source language and skips dutch', function () {
    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.store', ['locale' => 'nl']), [
            'name' => 'Koolstof Racket',
            'slug' => 'koolstof-racket',
            'type' => ProductType::Simple->value,
            'amount' => '75.00',
            'stock_quantity' => 3,
            'is_published' => true,
            'grants_founding_circle' => false,
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'koolstof-racket')->firstOrFail();

    expect($product->source_locales)->toBeNull()
        ->and($product->translated('name', 'en'))->toBe('EN Koolstof Racket')
        ->and($product->translations()->where('locale', 'nl')->exists())->toBeFalse();

    Http::assertSent(fn (Request $request): bool => ($request->data()['source_lang'] ?? null) === 'NL');
});

test('the edit form shows the copy in the selected language', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket', 'description' => 'Basis tekst']);
    $product->translations()->create(['locale' => 'fr', 'column' => 'name', 'value' => 'Raquette carbone', 'source_hash' => 'x']);

    $this->actingAs($this->admin)
        ->get(route('admin.products.edit', ['locale' => 'fr', 'product' => $product->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('product.name', 'Raquette carbone')
            ->where('product.description', 'Basis tekst'));

    $this->actingAs($this->admin)
        ->get(route('admin.products.edit', ['locale' => 'nl', 'product' => $product->id]))
        ->assertInertia(fn (Assert $page) => $page->where('product.name', 'Koolstof Racket'));
});

test('updating in another language makes only the changed field written in that language', function () {
    $product = Product::factory()->create([
        'name' => 'Koolstof Racket',
        'slug' => 'koolstof-racket',
        'description' => 'Basis tekst',
    ]);
    $product->translations()->create(['locale' => 'fr', 'column' => 'name', 'value' => 'Raquette carbone', 'source_hash' => 'x']);
    $product->translations()->create(['locale' => 'fr', 'column' => 'description', 'value' => 'Texte de base', 'source_hash' => 'y']);

    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['locale' => 'fr', 'product' => $product->id]), sourceLanguagePayload($product, [
            'name' => 'Raquette carbone pro',
            'description' => 'Texte de base',
        ]))
        ->assertRedirect();

    $product->refresh();

    expect($product->name)->toBe('Raquette carbone pro')
        ->and($product->translationSourceLocale('name'))->toBe('fr')
        ->and($product->translationSourceLocale('description'))->toBe('nl')
        ->and($product->description)->toBe('Basis tekst')
        ->and($product->translated('name', 'fr'))->toBe('Raquette carbone pro')
        ->and($product->translated('name', 'nl'))->toBe('NL Raquette carbone pro')
        ->and($product->translated('name', 'en'))->toBe('EN Raquette carbone pro')
        ->and($product->translated('description', 'fr'))->toBe('Texte de base')
        ->and($product->translated('description', 'en'))->toBe('Basis tekst');

    Http::assertSent(fn (Request $request): bool => ($request->data()['source_lang'] ?? null) === 'FR');
});

test('updating a form without any change queues nothing and keeps every source language', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket', 'description' => 'Basis tekst']);
    $product->translations()->create(['locale' => 'en', 'column' => 'name', 'value' => 'Carbon Racket', 'source_hash' => 'x']);

    Queue::fake();

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['locale' => 'en', 'product' => $product->id]), sourceLanguagePayload($product, [
            'name' => 'Carbon Racket',
            'description' => 'Basis tekst',
        ]))
        ->assertRedirect();

    $product->refresh();

    expect($product->name)->toBe('Koolstof Racket')
        ->and($product->source_locales)->toBeNull();

    Queue::assertNotPushed(TranslateModelJob::class);
});

test('a hand-edited translation survives when the field is rewritten in another language', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket', 'slug' => 'koolstof-racket']);
    $product->translations()->create(['locale' => 'fr', 'column' => 'name', 'value' => 'Ma version', 'source_hash' => 'x', 'is_manual' => true]);

    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['locale' => 'en', 'product' => $product->id]), sourceLanguagePayload($product, [
            'name' => 'Carbon Racket',
        ]))
        ->assertRedirect();

    $product->refresh();

    expect($product->translated('name', 'en'))->toBe('Carbon Racket')
        ->and($product->translated('name', 'nl'))->toBe('NL Carbon Racket')
        ->and($product->translated('name', 'fr'))->toBe('Ma version');
});

test('saving a translation tab in the source language updates only the source and keeps the other languages until retranslated', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket']);
    $product->update(['source_locales' => ['description' => 'en'], 'description' => 'Hand made']);
    $product->translations()->where('column', 'description')->delete();
    $product->translations()->create(['locale' => 'fr', 'column' => 'description', 'value' => 'Fait main', 'source_hash' => 'old']);

    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'en',
            'en' => ['name' => 'Koolstof Racket', 'description' => 'Hand made in Antwerp'],
        ])
        ->assertRedirect();

    $product->refresh();

    expect($product->description)->toBe('Hand made in Antwerp')
        ->and($product->translationSourceLocale('description'))->toBe('en')
        ->and($product->translated('description', 'fr'))->toBe('Fait main');

    Http::assertNothingSent();

    // Retranslate is what refreshes the other languages.
    $this->actingAs($this->admin)
        ->post(route('admin.products.translate', ['locale' => 'nl', 'product' => $product->id]), ['target_locale' => 'fr'])
        ->assertRedirect();

    expect($product->refresh()->translated('description', 'fr'))->toBe('FR Hand made in Antwerp');
});

test('saving a translation tab for a non-source field stores a locked row without calling deepl', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket']);

    Http::fake();
    Queue::fake();

    $this->actingAs($this->admin)
        ->put(route('admin.products.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'fr',
            'fr' => ['name' => 'Raquette'],
        ])
        ->assertRedirect();

    $row = $product->translations()->where('locale', 'fr')->where('column', 'name')->first();

    expect($row?->value)->toBe('Raquette')
        ->and($row?->is_manual)->toBeTrue()
        ->and($product->refresh()->name)->toBe('Koolstof Racket');

    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('retranslating a language skips the fields that were written in that language', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket', 'description' => 'Basis tekst']);
    $product->update(['source_locales' => ['name' => 'en'], 'name' => 'Carbon Racket']);

    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.translate', ['locale' => 'en', 'product' => $product->id]), ['target_locale' => 'en'])
        ->assertRedirect();

    $product->refresh();

    expect($product->name)->toBe('Carbon Racket')
        ->and($product->translated('name', 'en'))->toBe('Carbon Racket')
        ->and($product->translated('description', 'en'))->toBe('EN Basis tekst')
        ->and($product->translations()->where('locale', 'en')->where('column', 'name')->exists())->toBeFalse();
});

test('faqs saved in another language record that language and translate the rest', function () {
    $product = Product::factory()->create(['name' => 'Faq Product', 'slug' => 'faq-product']);

    fakeDeepLTranslations();

    $this->actingAs($this->admin)
        ->post(route('admin.products.faqs.update', ['locale' => 'en', 'product' => $product->id]), [
            'faqs' => [
                ['question' => 'Can I return it?', 'answer' => 'Yes, within 14 days.', 'is_published' => true],
            ],
        ])
        ->assertRedirect();

    $faq = $product->refresh()->faqs()->firstOrFail();

    expect($faq->question)->toBe('Can I return it?')
        ->and($faq->translationSourceLocale('question'))->toBe('en')
        ->and($faq->translated('question', 'nl'))->toBe('NL Can I return it?')
        ->and($faq->translated('answer', 'fr'))->toBe('FR Yes, within 14 days.');

    $this->actingAs($this->admin)
        ->post(route('admin.products.faqs.update', ['locale' => 'fr', 'product' => $product->id]), [
            'faqs' => [
                ['question' => 'Puis-je le retourner ?', 'answer' => 'FR Yes, within 14 days.', 'is_published' => true],
            ],
        ])
        ->assertRedirect();

    $faq->refresh();

    expect($faq->question)->toBe('Puis-je le retourner ?')
        ->and($faq->answer)->toBe('Yes, within 14 days.')
        ->and($faq->translationSourceLocale('question'))->toBe('fr')
        ->and($faq->translationSourceLocale('answer'))->toBe('en')
        ->and($faq->translated('question', 'en'))->toBe('EN Puis-je le retourner ?');
});

test('products without a recorded source language behave as dutch', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket']);
    $product->translations()->create(['locale' => 'en', 'column' => 'name', 'value' => 'Carbon Racket', 'source_hash' => 'x']);

    expect($product->translationSourceLocale('name'))->toBe('nl')
        ->and($product->translated('name', 'nl'))->toBe('Koolstof Racket')
        ->and($product->translated('name', 'en'))->toBe('Carbon Racket');
});

test('sections saved in another language record that language per field and keep untouched fields', function () {
    $product = Product::factory()->create(['name' => 'Section Product', 'slug' => 'section-product']);

    fakeDeepLTranslations();

    $section = fn (string $heading, string $title, string $body): array => [
        'sections' => [[
            'key' => 'specs',
            'eyebrow' => '',
            'heading' => $heading,
            'subheading' => '',
            'intro' => '',
            'image_key' => '',
            'is_visible' => true,
            'include_house_card' => true,
            'sort_order' => 0,
            'items' => [['number_label' => '', 'icon' => '', 'title' => $title, 'body' => $body]],
        ]],
    ];

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.update', ['locale' => 'en', 'product' => $product->id]), $section('Specifications', 'Weight', '340 grams'))
        ->assertRedirect();

    $record = $product->refresh()->sections()->firstOrFail();
    $item = $record->items()->firstOrFail();

    expect($record->heading)->toBe('Specifications')
        ->and($record->translationSourceLocale('heading'))->toBe('en')
        ->and($record->translated('heading', 'nl'))->toBe('NL Specifications')
        ->and($item->translationSourceLocale('title'))->toBe('en')
        ->and($item->translated('body', 'fr'))->toBe('FR 340 grams');

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.update', ['locale' => 'fr', 'product' => $product->id]), $section('Spécifications', 'FR Weight', 'FR 340 grams'))
        ->assertRedirect();

    $record->refresh();
    $item->refresh();

    expect($record->heading)->toBe('Spécifications')
        ->and($record->translationSourceLocale('heading'))->toBe('fr')
        ->and($record->translated('heading', 'en'))->toBe('EN Spécifications')
        // The form sent back the French text it showed, so the item keeps its English source.
        ->and($item->translationSourceLocale('title'))->toBe('en')
        ->and($item->title)->toBe('Weight');
});

test('the admin show page lists faqs in the viewed language', function () {
    $product = Product::factory()->create(['name' => 'Show Product', 'slug' => 'show-product']);
    $faq = $product->faqs()->create([
        'question' => 'Can I return it?',
        'answer' => 'Yes.',
        'sort_order' => 0,
        'is_published' => true,
        'source_locales' => ['question' => 'en', 'answer' => 'en'],
    ]);
    $faq->translations()->create(['locale' => 'nl', 'column' => 'question', 'value' => 'Kan ik het retourneren?', 'source_hash' => 'x']);

    $this->actingAs($this->admin)
        ->get(route('admin.products.show', ['locale' => 'nl', 'product' => $product->id]))
        ->assertInertia(fn (Assert $page) => $page->where('product.faqs.0.question', 'Kan ik het retourneren?'));

    $this->actingAs($this->admin)
        ->get(route('admin.products.show', ['locale' => 'en', 'product' => $product->id]))
        ->assertInertia(fn (Assert $page) => $page->where('product.faqs.0.question', 'Can I return it?'));
});

test('only the four product models record a source language per column', function () {
    $optedIn = collect([
        Product::class,
        ProductSection::class,
        ProductSectionItem::class,
        ProductFaq::class,
    ]);

    $others = collect(glob(app_path('Models/*.php')))
        ->map(fn (string $file): string => 'App\\Models\\'.basename($file, '.php'))
        ->filter(fn (string $class): bool => in_array(TranslatesWithDeepL::class, class_uses_recursive($class), true))
        ->reject(fn (string $class): bool => $optedIn->contains($class));

    expect($others)->not->toBeEmpty();

    $others->each(fn (string $class) => expect((new $class)->usesPerColumnSourceLocale())->toBeFalse($class));
    $optedIn->each(fn (string $class) => expect((new $class)->usesPerColumnSourceLocale())->toBeTrue($class));
});

test('the default language name is what stripe and staff lists use', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket']);

    expect($product->defaultLocaleName())->toBe('Koolstof Racket');

    $product->update(['name' => 'Carbon Racket', 'source_locales' => ['name' => 'en']]);

    expect($product->refresh()->defaultLocaleName())->toBe('Carbon Racket');

    $product->translations()->create(['locale' => 'nl', 'column' => 'name', 'value' => 'Koolstof Racket', 'source_hash' => 'x']);

    expect($product->refresh()->defaultLocaleName())->toBe('Koolstof Racket');
});

test('a freshly translated dutch name is pushed to stripe', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket']);
    $product->update(['name' => 'Carbon Racket', 'source_locales' => ['name' => 'en']]);

    fakeDeepLTranslations();

    $this->mock(StripeCatalog::class)
        ->shouldReceive('sync')
        ->once()
        ->andReturn(new Product);

    TranslateModelJob::dispatchSync(Product::class, $product->id, ['nl'], ['name']);

    expect($product->refresh()->translated('name', 'nl'))->toBe('NL Carbon Racket');
});

test('translating the other languages does not touch stripe', function () {
    $product = Product::factory()->create(['name' => 'Koolstof Racket']);

    fakeDeepLTranslations();

    $this->mock(StripeCatalog::class)->shouldNotReceive('sync');

    TranslateModelJob::dispatchSync(Product::class, $product->id, ['en'], ['name']);
});
