<?php

use App\Enums\ProductSectionKey;
use App\Enums\ProductType;
use App\Enums\RoleEnum;
use App\Models\EditionPiece;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([PermissionSeeder::class, RoleSeeder::class]);

    $this->admin = User::factory()->admin()->create();
    $this->admin->assignRole(RoleEnum::SUPER_ADMIN->value);
    $this->admin->syncTypeFromRoles();
});

test('staff can view the product catalog', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.products.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/products/index')
            ->has('products.data', 1)
            ->where('filters.search', '')
            ->where('filters.type', '')
            ->where('filters.status', '')
            ->where('filters.founding_circle', '')
            ->where('filters.stock', '')
            ->where('filters.per_page', 15)
            ->has('perPageOptions', 5)
        );
});

test('staff can filter the product catalog by search type status and founding circle', function () {
    Product::factory()->create([
        'name' => 'Studio Cloth',
        'slug' => 'studio-cloth',
        'type' => ProductType::Simple,
        'is_published' => false,
        'grants_founding_circle' => false,
    ]);

    Product::factory()->create([
        'name' => 'Circle Bundle',
        'slug' => 'circle-bundle',
        'type' => ProductType::Simple,
        'is_published' => true,
        'grants_founding_circle' => true,
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', ['search' => 'Circle']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/products/index')
            ->has('products.data', 1)
            ->where('products.data.0.slug', 'circle-bundle')
            ->where('filters.search', 'Circle')
        );

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', [
            'type' => ProductType::LimitedEdition->value,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.type', ProductType::LimitedEdition->value)
            ->where('filters.type', ProductType::LimitedEdition->value)
        );

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', ['status' => 'draft']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.slug', 'studio-cloth')
            ->where('filters.status', 'draft')
        );

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', ['founding_circle' => 'yes']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 2)
            ->where('filters.founding_circle', 'yes')
            ->where('products.data', fn ($rows) => collect($rows)->pluck('slug')->sort()->values()->all() === [
                'circle-bundle',
                'heritage-no-001',
            ])
        );

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', [
            'type' => ProductType::Simple->value,
            'founding_circle' => 'yes',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.slug', 'circle-bundle')
        );
});

test('staff can filter the product catalog by set type', function () {
    Product::factory()->create([
        'name' => 'Cloth',
        'slug' => 'cloth-simple',
        'type' => ProductType::Simple,
    ]);
    Product::factory()->bundle()->create([
        'name' => 'Travel Set',
        'slug' => 'travel-set',
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', [
            'type' => ProductType::Bundle->value,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.type', ProductType::Bundle->value)
            ->where('products.data.0.slug', 'travel-set')
            ->where('filters.type', ProductType::Bundle->value)
        );
});

test('staff can filter and sort the product catalog by stock', function () {
    Product::factory()->create([
        'name' => 'Empty Cloth',
        'slug' => 'empty-cloth',
        'type' => ProductType::Simple,
        'stock_quantity' => 0,
    ]);
    Product::factory()->create([
        'name' => 'Low Cloth',
        'slug' => 'low-cloth',
        'type' => ProductType::Simple,
        'stock_quantity' => 4,
    ]);
    Product::factory()->create([
        'name' => 'High Cloth',
        'slug' => 'high-cloth',
        'type' => ProductType::Simple,
        'stock_quantity' => 40,
    ]);
    Product::factory()->bundle()->create([
        'name' => 'Travel Set',
        'slug' => 'travel-set',
    ]);

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', ['stock' => 'out_of_stock']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.stock', 'out_of_stock')
            ->where('products.data', fn ($rows) => collect($rows)->every(
                fn ($row) => $row['stock'] === 0 && $row['type'] !== ProductType::Bundle->value,
            ))
            ->where('products.data', fn ($rows) => collect($rows)->contains(
                fn ($row) => $row['slug'] === 'empty-cloth',
            ))
        );

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', ['stock' => 'under_10']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.stock', 'under_10')
            ->where('products.data', fn ($rows) => collect($rows)->every(
                fn ($row) => is_int($row['stock']) && $row['stock'] < 10,
            ))
            ->where('products.data', fn ($rows) => collect($rows)->pluck('slug')->sort()->values()->all() === [
                'empty-cloth',
                'low-cloth',
            ] || collect($rows)->pluck('slug')->contains('low-cloth'))
        );

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', [
            'stock' => 'low_to_high',
            'per_page' => 100,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.stock', 'low_to_high')
            ->where('products.data', function ($rows) {
                $slugs = collect($rows)->pluck('slug');
                $bundleIndex = $slugs->search('travel-set');
                $highIndex = $slugs->search('high-cloth');
                $lowIndex = $slugs->search('low-cloth');
                $emptyIndex = $slugs->search('empty-cloth');

                if ($bundleIndex === false || $highIndex === false || $lowIndex === false || $emptyIndex === false) {
                    return false;
                }

                return $emptyIndex < $lowIndex
                    && $lowIndex < $highIndex
                    && $bundleIndex > $highIndex;
            })
        );
});

test('creating a set opens edit on Set contents', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'Court Set',
            'slug' => 'court-set',
            'type' => ProductType::Bundle->value,
            'amount' => '120.00',
            'is_published' => false,
            'grants_founding_circle' => false,
        ])
        ->assertRedirect(route('admin.products.edit', [
            'locale' => 'nl',
            'product' => Product::query()->where('slug', 'court-set')->value('id'),
            'step' => 'pricing',
        ]))
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash(
            'toast.message',
            __('Set created. Add the products it contains under Set contents.'),
        );

    expect(Product::query()->where('slug', 'court-set')->sole()->type)
        ->toBe(ProductType::Bundle);
});

test('staff can change catalog page size within the whitelist', function () {
    Product::factory()->count(20)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', ['per_page' => 10]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 10)
            ->where('filters.per_page', 10)
            ->where('products.per_page', 10)
        );

    $this->actingAs($this->admin)
        ->get(route('admin.products.index', ['per_page' => 999]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.per_page', 15)
            ->where('products.per_page', 15)
        );
});

test('staff can create a limited edition product and provision pieces', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'Atelier Visit',
            'slug' => 'atelier-visit',
            'type' => ProductType::LimitedEdition->value,
            'amount' => '149.00',
            'edition_total' => 5,
            'archive_edition_numbers' => [1, 3],
            'is_published' => true,
            'grants_founding_circle' => false,
            'expected_delivery_label' => 'Autumn 2027 — subject to production',
        ])
        ->assertRedirect()
        ->assertInertiaFlash('toast.type', 'success')
        ->assertInertiaFlash('toast.message', __('Product created.'));

    $product = Product::query()->where('slug', 'atelier-visit')->first();

    expect($product)->not->toBeNull()
        ->and($product->type)->toBe(ProductType::LimitedEdition)
        ->and($product->edition_total)->toBe(5)
        ->and($product->archiveEditionNumberList())->toBe([1, 3])
        ->and(EditionPiece::query()->where('product_id', $product->id)->count())->toBe(5)
        ->and(EditionPiece::query()
            ->where('product_id', $product->id)
            ->where('edition_number', $product->formatEditionLabel(1))
            ->first()?->status->value)
        ->toBe('archive')
        ->and(EditionPiece::query()
            ->where('product_id', $product->id)
            ->where('edition_number', $product->formatEditionLabel(3))
            ->first()?->status->value)
        ->toBe('archive');
});

test('staff can create a product with primary and gallery images', function () {
    Storage::fake('public');

    $primary = UploadedFile::fake()->image('cover.jpg', 800, 1000);
    $galleryA = UploadedFile::fake()->image('gallery-a.jpg', 800, 1000);
    $galleryB = UploadedFile::fake()->image('gallery-b.jpg', 800, 1000);

    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'Heritage Studio Pack',
            'slug' => 'heritage-studio-pack',
            'type' => ProductType::Simple->value,
            'amount' => '89.00',
            'stock_quantity' => 4,
            'is_published' => true,
            'grants_founding_circle' => false,
            'primary_image' => $primary,
            'gallery_images' => [$galleryA, $galleryB],
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'heritage-studio-pack')->first();

    expect($product)->not->toBeNull()
        ->and($product->gallery)->toHaveCount(3);

    Storage::disk('public')->assertExists($product->gallery[0]);
    Storage::disk('public')->assertExists($product->gallery[1]);
    Storage::disk('public')->assertExists($product->gallery[2]);
});

test('staff can update archive numbers via the product edit form', function () {
    $product = Product::factory()->create([
        'name' => 'Edition Set',
        'slug' => 'edition-set',
        'type' => ProductType::LimitedEdition,
        'edition_total' => 5,
        'archive_edition_numbers' => [1],
        'amount' => '120.00',
        'is_published' => true,
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['product' => $product->id]), [
            'name' => 'Edition Set',
            'slug' => 'edition-set',
            'type' => ProductType::LimitedEdition->value,
            'amount' => '120.00',
            'edition_total' => 5,
            'archive_edition_numbers' => [1, 5],
            'is_published' => true,
            'grants_founding_circle' => false,
            'gallery_keep' => [],
        ])
        ->assertRedirect();

    $product->refresh();

    expect($product->archiveEditionNumberList())->toBe([1, 5])
        ->and(EditionPiece::query()
            ->where('product_id', $product->id)
            ->where('edition_number', $product->formatEditionLabel(5))
            ->first()?->status->value)
        ->toBe('archive');
});

test('staff can create a simple product with stock', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'Canvas Cloth',
            'type' => ProductType::Simple->value,
            'amount' => '35.00',
            'stock_quantity' => 12,
            'is_published' => true,
            'grants_founding_circle' => false,
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'canvas-cloth')->first();

    expect($product)->not->toBeNull()
        ->and($product->type)->toBe(ProductType::Simple)
        ->and($product->stock_quantity)->toBe(12)
        ->and(EditionPiece::query()->where('product_id', $product->id)->count())->toBe(0);
});

test('staff can set a public_at early-access window', function () {
    $publicAt = now()->addHours(48)->startOfMinute();

    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'Preview Cloth',
            'slug' => 'preview-cloth',
            'type' => ProductType::Simple->value,
            'amount' => '45.00',
            'stock_quantity' => 3,
            'is_published' => true,
            'public_at' => $publicAt->format('Y-m-d\TH:i'),
            'grants_founding_circle' => false,
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'preview-cloth')->first();

    expect($product)->not->toBeNull()
        ->and($product->isInEarlyAccess())->toBeTrue()
        ->and($product->public_at?->equalTo($publicAt))->toBeTrue();
});

test('staff can open inventory for a limited product', function () {
    $product = Product::founding();

    $this->actingAs($this->admin)
        ->get(route('admin.products.inventory', ['product' => $product->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/heritage/index')
            ->where('inventory.total', 100)
            ->where('pieces.data.0.sku', $product->formatEditionSku(1))
            ->where('pieces.data.0.label', $product->formatEditionLabel(1))
        );
});

test('staff can set edition number prefix and postfix', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'Numbered Series',
            'slug' => 'numbered-series',
            'type' => ProductType::LimitedEdition->value,
            'amount' => '199.00',
            'edition_total' => 12,
            'edition_number_prefix' => 'MA-',
            'edition_number_postfix' => '-A',
            'archive_edition_numbers' => [1],
            'is_published' => true,
            'grants_founding_circle' => false,
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'numbered-series')->first();

    expect($product)->not->toBeNull()
        ->and($product->edition_number_prefix)->toBe('MA-')
        ->and($product->edition_number_postfix)->toBe('-A')
        ->and($product->formatEditionLabel(1))->toBe('MA-001-A')
        ->and($product->formatEditionLabel(12))->toBe('MA-012-A');
});

test('staff can create more than five hundred edition pieces', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'Large Edition',
            'slug' => 'large-edition',
            'type' => ProductType::LimitedEdition->value,
            'amount' => '99.00',
            'edition_total' => 1002,
            'archive_edition_numbers' => [1, 1002],
            'is_published' => true,
            'grants_founding_circle' => false,
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'large-edition')->first();

    expect($product)->not->toBeNull()
        ->and($product->edition_total)->toBe(1002)
        ->and(EditionPiece::query()->where('product_id', $product->id)->count())->toBe(1002)
        ->and($product->formatEditionLabel(1002))->toBe('1002');
});

test('staff can view a product details page', function () {
    $product = Product::founding();

    $this->actingAs($this->admin)
        ->get(route('admin.products.show', ['product' => $product->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/products/show')
            ->where('product.id', $product->id)
            ->where('product.slug', $product->slug)
            ->has('product.edition_number_prefix')
            ->has('product.edition_number_postfix')
            ->has('product.archive_edition_numbers')
            ->has('product.primary_image')
            ->where('product.primary_image.url', '/images/product/heritage-001-front.png')
            ->has('product.gallery_images', 3)
            ->where('product.gallery_images.0.url', '/images/product/heritage-001-detail-gravure.png')
            ->has('product.sections', 9)
            ->has('product.faqs', 4)
            ->has('sectionCatalogue', 9)
        );
});

test('staff can save product sections independently from the edit form', function () {
    $product = Product::factory()->create([
        'name' => 'Section Test Product',
        'slug' => 'section-test-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.update', ['product' => $product->id]), [
            'sections' => [
                [
                    'key' => 'specs',
                    'eyebrow' => '',
                    'heading' => 'Specifications',
                    'subheading' => '',
                    'intro' => '',
                    'image_key' => '',
                    'is_visible' => true,
                    'include_house_card' => true,
                    'sort_order' => 0,
                    'items' => [
                        ['number_label' => '', 'icon' => '', 'title' => 'Gewicht', 'body' => '340 gram'],
                    ],
                ],
                [
                    'key' => 'craft',
                    'eyebrow' => '',
                    'heading' => 'Vakmanschap',
                    'subheading' => '',
                    'intro' => 'Handgemaakt in Antwerpen.',
                    'image_key' => '',
                    'is_visible' => false,
                    'include_house_card' => true,
                    'sort_order' => 1,
                    'items' => [],
                ],
            ],
        ])
        ->assertRedirect();

    $product->refresh()->loadMissing('sections.items');

    $specs = $product->sections->firstWhere('key', 'specs');
    $craft = $product->sections->firstWhere('key', 'craft');

    expect($specs)->not->toBeNull()
        ->and($specs->heading)->toBe('Specifications')
        ->and($specs->items)->toHaveCount(1)
        ->and($specs->items->first()->title)->toBe('Gewicht')
        ->and($craft)->not->toBeNull()
        ->and($craft->is_visible)->toBeFalse();
});

test('section intro text is limited to 120 characters', function () {
    $product = Product::factory()->create([
        'name' => 'Intro Limit Product',
        'slug' => 'intro-limit-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $this->actingAs($this->admin)
        ->from(route('admin.products.edit', ['product' => $product->id]))
        ->post(route('admin.products.sections.update', ['product' => $product->id]), [
            'sections' => [
                [
                    'key' => 'craft',
                    'eyebrow' => '',
                    'heading' => '',
                    'subheading' => '',
                    'intro' => str_repeat('a', 121),
                    'image_key' => '',
                    'is_visible' => true,
                    'include_house_card' => true,
                    'sort_order' => 0,
                    'items' => [],
                ],
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('sections.0.intro');
});

test('staff can save product faqs independently from the edit form', function () {
    $product = Product::factory()->create([
        'name' => 'Faq Test Product',
        'slug' => 'faq-test-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.products.faqs.update', ['product' => $product->id]), [
            'faqs' => [
                [
                    'question' => 'Kan ik ruilen?',
                    'answer' => 'Ja, binnen 30 dagen.',
                    'is_published' => true,
                ],
                [
                    'question' => 'Nog een concept vraag?',
                    'answer' => 'Nog niet gepubliceerd.',
                    'is_published' => false,
                ],
            ],
        ])
        ->assertRedirect();

    $product->refresh()->loadMissing('faqs');

    expect($product->faqs)->toHaveCount(2)
        ->and($product->faqs->firstWhere('question', 'Kan ik ruilen?')?->is_published)->toBeTrue()
        ->and($product->faqs->firstWhere('question', 'Nog een concept vraag?')?->is_published)->toBeFalse()
        ->and($product->publishedFaqShare())->toHaveCount(1);
});

test('staff can save product media independently from the edit form', function () {
    Storage::fake('public');

    $product = Product::factory()->create([
        'name' => 'Media Test Product',
        'slug' => 'media-test-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
        'gallery' => [],
    ]);

    $galleryImage = UploadedFile::fake()->image('gallery.jpg', 800, 1000);

    $this->actingAs($this->admin)
        ->post(route('admin.products.media.update', ['product' => $product->id]), [
            'gallery_images' => [$galleryImage],
            'gallery_keep' => [],
        ])
        ->assertRedirect();

    $product->refresh();

    expect($product->gallery)->toHaveCount(1);
    Storage::disk('public')->assertExists($product->gallery[0]);
});

test('product display media urls resolve imagery asset keys for admin previews', function () {
    expect(Product::resolveMediaUrl('heritage-001-front'))
        ->toBe('heritage-001-front')
        ->and(Product::resolveDisplayMediaUrl('heritage-001-front'))
        ->toBe('/images/product/heritage-001-front.png');
});

test('viewers cannot create products', function () {
    // The temporary AdminTypePermissionBypass grants every staff account full
    // access while granular permission UI is hidden; disable it here so this
    // test exercises real permission enforcement for the viewer role.
    config(['maison.admin_type_grants_all_permissions' => false]);

    $viewer = User::factory()->admin()->create();
    $viewer->assignRole(RoleEnum::VIEWER->value);
    $viewer->syncTypeFromRoles();

    $this->actingAs($viewer)
        ->post(route('admin.products.store'), [
            'name' => 'Blocked',
            'type' => ProductType::Simple->value,
            'amount' => '10.00',
            'stock_quantity' => 1,
            'is_published' => true,
            'grants_founding_circle' => false,
        ])
        ->assertForbidden();
});

test('staff can delete a product without orders', function () {
    $product = Product::factory()->create([
        'name' => 'Disposable Cloth',
        'slug' => 'disposable-cloth',
    ]);

    $this->actingAs($this->admin)
        ->delete(route('admin.products.destroy', ['product' => $product->id]))
        ->assertRedirect(route('admin.products.index'));

    expect(Product::query()->find($product->id))->toBeNull();
});

test('staff cannot delete a product that has orders', function () {
    $product = Product::founding();

    Order::factory()->create(['product_id' => $product->id]);

    $this->actingAs($this->admin)
        ->from(route('admin.products.index'))
        ->delete(route('admin.products.destroy', ['product' => $product->id]))
        ->assertRedirect()
        ->assertSessionHasErrors('product');

    expect(Product::query()->find($product->id))->not->toBeNull();
});

test('staff can save lucide icon keys on guarantee section items', function () {
    $product = Product::factory()->create([
        'name' => 'Icon Test Product',
        'slug' => 'icon-test-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.update', ['product' => $product->id]), [
            'sections' => [
                [
                    'key' => 'guarantees',
                    'eyebrow' => '',
                    'heading' => '',
                    'subheading' => '',
                    'intro' => '',
                    'image_key' => '',
                    'is_visible' => true,
                    'include_house_card' => true,
                    'sort_order' => 0,
                    'items' => [
                        [
                            'number_label' => '',
                            'icon' => 'shield-check',
                            'title' => 'Levenslange garantie',
                            'body' => '',
                        ],
                    ],
                ],
            ],
        ])
        ->assertRedirect();

    $product->refresh()->loadMissing('sections.items');
    $guarantees = $product->sections->firstWhere('key', 'guarantees');

    expect($guarantees)->not->toBeNull()
        ->and($guarantees->items)->toHaveCount(1)
        ->and($guarantees->items->first()->icon)->toBe('shield-check')
        ->and($guarantees->items->first()->title)->toBe('Levenslange garantie');
});

test('staff can upload a craft section image into image_path', function () {
    Storage::fake('public');

    $product = Product::factory()->create([
        'name' => 'Craft Image Product',
        'slug' => 'craft-image-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $image = UploadedFile::fake()->image('atelier.jpg', 1200, 800);

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.update', ['product' => $product->id]), [
            'sections' => [
                [
                    'key' => 'craft',
                    'eyebrow' => 'Vakmanschap',
                    'heading' => 'Materieel',
                    'subheading' => '',
                    'intro' => 'Handwerk.',
                    'image_key' => '',
                    'remove_image' => false,
                    'is_visible' => true,
                    'include_house_card' => true,
                    'sort_order' => 0,
                    'items' => [],
                    'image' => $image,
                ],
            ],
        ])
        ->assertRedirect();

    $product->refresh()->loadMissing('sections');
    $craft = $product->sections->firstWhere('key', 'craft');

    expect($craft)->not->toBeNull()
        ->and($craft->image_path)->not->toBeNull()
        ->and($craft->resolvedImage())->not->toBeNull();

    Storage::disk('public')->assertExists($craft->image_path);
});

test('craft section ignores invalid legacy image_key values', function () {
    $product = Product::factory()->create([
        'name' => 'Invalid Craft Key Product',
        'slug' => 'invalid-craft-key-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $section = $product->sections()->create([
        'key' => 'craft',
        'eyebrow' => 'Eyebrow',
        'heading' => 'Heading copy pasted by mistake',
        'image_key' => 'Heading copy pasted by mistake',
        'is_visible' => true,
        'include_house_card' => true,
        'sort_order' => 0,
    ]);

    expect($section->resolvedImage())->toBeNull();
});

test('craft section upload clears invalid legacy image_key values', function () {
    Storage::fake('public');

    $product = Product::factory()->create([
        'name' => 'Craft Upload Clears Key Product',
        'slug' => 'craft-upload-clears-key-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $product->sections()->create([
        'key' => 'craft',
        'eyebrow' => 'Vakmanschap',
        'heading' => 'Materieel',
        'image_key' => 'Heading copy pasted by mistake',
        'is_visible' => true,
        'include_house_card' => true,
        'sort_order' => 4,
    ]);

    $image = UploadedFile::fake()->image('craft-cover.jpg', 1200, 800);

    $sections = collect(ProductSectionKey::catalogue())
        ->map(fn (array $entry): array => [
            'key' => $entry['key'],
            'eyebrow' => '',
            'heading' => '',
            'subheading' => '',
            'intro' => '',
            'image_key' => '',
            'remove_image' => false,
            'is_visible' => true,
            'include_house_card' => true,
            'sort_order' => $entry['sort_order'],
            'items' => [],
        ])
        ->all();

    $sections[4]['key'] = 'craft';
    $sections[4]['eyebrow'] = 'Vakmanschap';
    $sections[4]['image'] = $image;

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.update', ['product' => $product->id]), [
            'sections' => $sections,
        ])
        ->assertRedirect();

    $craft = $product->refresh()->sections->firstWhere('key', 'craft');

    expect($craft)->not->toBeNull()
        ->and($craft->image_path)->not->toBeNull()
        ->and($craft->image_key)->toBeNull()
        ->and($craft->resolvedImage())->not->toBeNull();

    Storage::disk('public')->assertExists($craft->image_path);
});

test('staff can manually store product faq translations', function () {
    $product = Product::factory()->create([
        'name' => 'Faq Translation Product',
        'slug' => 'faq-translation-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $faq = $product->faqs()->create([
        'question' => 'Nederlandse vraag?',
        'answer' => 'Nederlands antwoord.',
        'is_published' => true,
        'sort_order' => 0,
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.faqs.translations.update', [
            'locale' => 'nl',
            'product' => $product->id,
            'faq' => $faq->id,
        ]), [
            'target_locale' => 'en',
            'en' => [
                'question' => 'English question?',
                'answer' => 'English answer.',
            ],
        ])
        ->assertRedirect(route('admin.products.show', [
            'locale' => 'nl',
            'product' => $product->id,
        ]));

    $faq->refresh()->loadMissing('translations');

    expect($faq->translated('question', 'en'))->toBe('English question?')
        ->and($faq->translated('answer', 'en'))->toBe('English answer.')
        ->and($faq->translated('answer', 'fr'))->toBe('Nederlands antwoord.')
        ->and($faq->translations()->where('is_manual', true)->count())->toBe(2);
});

test('staff can retranslate one product faq language without touching the others', function () {
    fakeDeepLTranslations();

    $product = Product::factory()->create([
        'name' => 'Faq Retranslate Product',
        'slug' => 'faq-retranslate-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $faq = $product->faqs()->create([
        'question' => 'Nederlandse vraag?',
        'answer' => 'Nederlands antwoord.',
        'is_published' => true,
        'sort_order' => 0,
    ]);

    $faq->translations()->delete();
    $faq->translations()->create([
        'locale' => 'en',
        'column' => 'question',
        'value' => 'Hand written question?',
        'source_hash' => $faq->translationSourceHash('question'),
        'is_manual' => true,
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.products.faqs.translate', [
            'locale' => 'nl',
            'product' => $product->id,
            'faq' => $faq->id,
        ]), ['target_locale' => 'fr'])
        ->assertRedirect();

    $faq->refresh()->loadMissing('translations');

    expect($faq->translated('question', 'fr'))->toBe('FR Nederlandse vraag?')
        ->and($faq->translated('question', 'en'))->toBe('Hand written question?')
        ->and($faq->translated('answer', 'en'))->toBe('Nederlands antwoord.');

    $this->actingAs($this->admin)
        ->post(route('admin.products.faqs.translate', [
            'locale' => 'nl',
            'product' => $product->id,
            'faq' => $faq->id,
        ]))
        ->assertSessionHasErrors('target_locale');
});

test('staff can manually store product section translations', function () {
    $product = Product::factory()->create([
        'name' => 'Section Translation Product',
        'slug' => 'section-translation-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $section = $product->sections()->create([
        'key' => 'service',
        'eyebrow' => 'Service eyebrow',
        'heading' => 'Service titel',
        'subheading' => 'Tweede regel',
        'intro' => 'Intro tekst',
        'is_visible' => true,
        'include_house_card' => true,
        'sort_order' => 0,
    ]);

    $item = $section->items()->create([
        'number_label' => '',
        'icon' => 'truck',
        'title' => 'Verzending',
        'body' => 'Wereldwijd',
        'sort_order' => 0,
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.sections.translations.update', [
            'locale' => 'nl',
            'product' => $product->id,
        ]), [
            'target_locale' => 'en',
            'en' => [
                'sections' => [
                    (string) $section->id => [
                        'eyebrow' => 'Service eyebrow EN',
                        'heading' => 'Service title',
                        'subheading' => 'Second line',
                        'intro' => 'Intro text',
                        'items' => [
                            (string) $item->id => [
                                'title' => 'Shipping',
                                'body' => 'Worldwide',
                            ],
                        ],
                    ],
                ],
            ],
        ])
        ->assertRedirect(route('admin.products.show', [
            'locale' => 'nl',
            'product' => $product->id,
        ]));

    $section->refresh()->loadMissing('translations', 'items.translations');
    $item->refresh()->loadMissing('translations');

    expect($section->translated('heading', 'en'))->toBe('Service title')
        ->and($item->translated('title', 'en'))->toBe('Shipping')
        ->and($item->translated('body', 'en'))->toBe('Worldwide')
        ->and($item->translated('title', 'fr'))->toBe('Verzending')
        ->and($item->translations()->where('is_manual', true)->count())->toBe(2);
});

test('staff can retranslate product sections for one language and keep other languages', function () {
    fakeDeepLTranslations();

    $product = Product::factory()->create([
        'name' => 'Section Retranslate Product',
        'slug' => 'section-retranslate-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $section = $product->sections()->create([
        'key' => 'service',
        'heading' => 'Service titel',
        'is_visible' => true,
        'include_house_card' => true,
        'sort_order' => 0,
    ]);

    $item = $section->items()->create([
        'number_label' => '',
        'icon' => 'truck',
        'title' => 'Verzending',
        'body' => 'Wereldwijd',
        'sort_order' => 0,
    ]);

    $section->translations()->delete();
    $item->translations()->delete();
    $item->translations()->create([
        'locale' => 'en',
        'column' => 'title',
        'value' => 'Hand written shipping',
        'source_hash' => $item->translationSourceHash('title'),
        'is_manual' => true,
    ]);

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.translate', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'fr',
        ])
        ->assertRedirect();

    $section->refresh()->loadMissing('translations');
    $item->refresh()->loadMissing('translations');

    expect($section->translated('heading', 'fr'))->toBe('FR Service titel')
        ->and($item->translated('title', 'fr'))->toBe('FR Verzending')
        ->and($item->translated('title', 'en'))->toBe('Hand written shipping');

    $this->actingAs($this->admin)
        ->post(route('admin.products.sections.translate', ['locale' => 'nl', 'product' => $product->id]))
        ->assertSessionHasErrors('target_locale');
});

test('staff can store optional product seo fields without copying name or description', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'SEO Source Product',
            'slug' => 'seo-source-product',
            'type' => ProductType::Simple->value,
            'amount' => '49.00',
            'stock_quantity' => 4,
            'is_published' => true,
            'grants_founding_circle' => false,
            'description' => 'Storefront beschrijving',
            'meta_title' => 'Custom meta title',
            'meta_description' => 'Custom meta description',
            'meta_keywords' => 'padel, heritage, antwerpen',
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'seo-source-product')->firstOrFail();

    expect($product->meta_title)->toBe('Custom meta title')
        ->and($product->meta_description)->toBe('Custom meta description')
        ->and($product->meta_keywords)->toBe('padel, heritage, antwerpen')
        ->and($product->og_image)->toBeNull();
});

test('creating a product without seo fields leaves them empty instead of copying catalog copy', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.products.store'), [
            'name' => 'No Seo Product',
            'slug' => 'no-seo-product',
            'type' => ProductType::Simple->value,
            'amount' => '29.00',
            'stock_quantity' => 2,
            'is_published' => true,
            'grants_founding_circle' => false,
            'description' => 'Catalog description that must not become meta',
        ])
        ->assertRedirect();

    $product = Product::query()->where('slug', 'no-seo-product')->firstOrFail();

    expect($product->meta_title)->toBeNull()
        ->and($product->meta_description)->toBeNull()
        ->and($product->meta_keywords)->toBeNull()
        ->and($product->og_image)->toBeNull();
});

test('staff can upload and remove a product og image without touching the gallery', function () {
    Storage::fake('public');

    $product = Product::factory()->create([
        'gallery' => ['products/cover.jpg'],
    ]);

    $ogImage = UploadedFile::fake()->image('og.jpg', 1200, 630);

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), [
            'name' => $product->name,
            'slug' => $product->slug,
            'type' => $product->type->value,
            'amount' => (string) $product->amount,
            'stock_quantity' => $product->stock_quantity,
            'is_published' => true,
            'grants_founding_circle' => false,
            'og_image' => $ogImage,
        ])
        ->assertRedirect();

    $product->refresh();

    expect($product->og_image)->not->toBeNull()
        ->and($product->gallery)->toBe(['products/cover.jpg']);

    Storage::disk('public')->assertExists($product->og_image);

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['locale' => 'nl', 'product' => $product->id]), [
            'name' => $product->name,
            'slug' => $product->slug,
            'type' => $product->type->value,
            'amount' => (string) $product->amount,
            'stock_quantity' => $product->stock_quantity,
            'is_published' => true,
            'grants_founding_circle' => false,
            'remove_og_image' => true,
        ])
        ->assertRedirect();

    expect($product->fresh()->og_image)->toBeNull();
});

test('saving the dutch tab updates the dutch source of a product faq', function () {
    $product = Product::factory()->create([
        'name' => 'Faq Dutch Product',
        'slug' => 'faq-dutch-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $faq = $product->faqs()->create([
        'question' => 'Oude vraag?',
        'answer' => 'Oud antwoord.',
        'is_published' => true,
        'sort_order' => 0,
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.faqs.translations.update', [
            'locale' => 'nl',
            'product' => $product->id,
            'faq' => $faq->id,
        ]), [
            'target_locale' => 'nl',
            'nl' => [
                'question' => 'Nieuwe vraag?',
                'answer' => 'Oud antwoord.',
            ],
        ])
        ->assertRedirect();

    $faq->refresh();

    expect($faq->question)->toBe('Nieuwe vraag?')
        ->and($faq->answer)->toBe('Oud antwoord.')
        ->and($faq->translations()->where('locale', 'nl')->exists())->toBeFalse();
});

test('saving the dutch tab updates the dutch source of product sections and items', function () {
    $product = Product::factory()->create([
        'name' => 'Section Dutch Product',
        'slug' => 'section-dutch-product',
        'type' => ProductType::Simple->value,
        'amount' => '49.00',
        'is_published' => true,
    ]);

    $section = $product->sections()->create([
        'key' => 'service',
        'heading' => 'Oude titel',
        'is_visible' => true,
        'include_house_card' => true,
        'sort_order' => 0,
    ]);

    $item = $section->items()->create([
        'number_label' => '',
        'icon' => 'truck',
        'title' => 'Oude verzending',
        'body' => 'Wereldwijd',
        'sort_order' => 0,
    ]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.sections.translations.update', ['locale' => 'nl', 'product' => $product->id]), [
            'target_locale' => 'nl',
            'nl' => [
                'sections' => [
                    (string) $section->id => [
                        'heading' => 'Nieuwe titel',
                        'items' => [
                            (string) $item->id => ['title' => 'Nieuwe verzending', 'body' => 'Wereldwijd'],
                        ],
                    ],
                ],
            ],
        ])
        ->assertRedirect();

    expect($section->fresh()->heading)->toBe('Nieuwe titel')
        ->and($item->fresh()->title)->toBe('Nieuwe verzending')
        ->and($item->fresh()->body)->toBe('Wereldwijd');
});

test('staff pick up to two products the bag suggests next to a product', function () {
    $product = Product::factory()->create(['name' => 'Racket', 'slug' => 'racket', 'amount' => '100.00', 'stock_quantity' => 3]);
    [$first, $second, $third] = Product::factory()->count(3)->create();

    $payload = fn (array $ritual): array => [
        'name' => 'Racket',
        'slug' => 'racket',
        'type' => ProductType::Simple->value,
        'amount' => '100.00',
        'stock_quantity' => 3,
        'is_published' => true,
        'grants_founding_circle' => false,
        'gallery_keep' => [],
        'ritual_product_ids' => $ritual,
    ];

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['product' => $product->id]), $payload([$first->id, $second->id]))
        ->assertSessionHasNoErrors();

    expect($product->fresh()->ritual_product_ids)->toBe([$first->id, $second->id]);

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['product' => $product->id]), $payload([$first->id, $second->id, $third->id]))
        ->assertSessionHasErrors('ritual_product_ids');

    $this->actingAs($this->admin)
        ->put(route('admin.products.update', ['product' => $product->id]), $payload([$product->id, $first->id]))
        ->assertSessionHasNoErrors();

    expect($product->fresh()->ritual_product_ids)->toBe([$first->id]);
});
