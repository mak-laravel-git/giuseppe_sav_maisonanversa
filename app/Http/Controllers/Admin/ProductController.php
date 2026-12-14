<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EditionPieceStatus;
use App\Enums\PriceVisibility;
use App\Enums\ProductSectionKey;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\TranslateProductFaqRequest;
use App\Http\Requests\Admin\TranslateProductRequest;
use App\Http\Requests\Admin\TranslateProductSectionsRequest;
use App\Http\Requests\Admin\UpdateProductFaqsRequest;
use App\Http\Requests\Admin\UpdateProductFaqTranslationsRequest;
use App\Http\Requests\Admin\UpdateProductMediaRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Http\Requests\Admin\UpdateProductSectionsRequest;
use App\Http\Requests\Admin\UpdateProductSectionTranslationsRequest;
use App\Http\Requests\Admin\UpdateProductTranslationsRequest;
use App\Models\EditionPiece;
use App\Models\Product;
use App\Models\ProductAddonLink;
use App\Models\ProductBundleItem;
use App\Models\ProductFaq;
use App\Models\ProductSection;
use App\Models\ProductSectionItem;
use App\Models\ProductVariant;
use App\Models\Translation;
use App\Services\Edition\EditionInventory;
use App\Support\CatalogSku;
use App\Support\Imagery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    /** @var list<int> */
    public const INVENTORY_PER_PAGE_OPTIONS = [25, 50, 75, 100, 150, 200, 300];

    public const INVENTORY_PER_PAGE_DEFAULT = 75;

    /** @var list<int> */
    public const CATALOG_PER_PAGE_OPTIONS = [10, 15, 25, 50, 100];

    public const CATALOG_PER_PAGE_DEFAULT = 15;

    /** @var list<string> */
    private const TRANSLATION_COLUMNS = [
        'name',
        'eyebrow',
        'hero_eyebrow',
        'hero_subtitle',
        'description',
        'long_description',
        'expected_delivery_label',
        'meta_title',
        'meta_description',
        'meta_keywords',
    ];

    /** @var list<string> */
    private const SEO_TRANSLATION_COLUMNS = [
        'meta_title',
        'meta_description',
        'meta_keywords',
    ];

    private const FAQ_TRANSLATION_COLUMNS = [
        'question',
        'answer',
    ];

    private const SECTION_TRANSLATION_COLUMNS = [
        'eyebrow',
        'heading',
        'subheading',
        'intro',
    ];

    private const SECTION_ITEM_TRANSLATION_COLUMNS = [
        'title',
        'body',
    ];

    /**
     * @return list<string>
     */
    private function translationLocales(): array
    {
        return config('maison.locales');
    }

    public function index(Request $request, string $locale): Response
    {
        $filters = $this->catalogFilters($request);
        $stockExpression = $this->catalogStockExpression();

        $products = Product::query()
            ->select('products.*')
            ->selectRaw("({$stockExpression}) as catalog_stock")
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when($filters['type'] !== '', function (Builder $query) use ($filters): void {
                $query->where('type', $filters['type']);
            })
            ->when($filters['status'] === 'published', function (Builder $query): void {
                $query->where('is_published', true);
            })
            ->when($filters['status'] === 'draft', function (Builder $query): void {
                $query->where('is_published', false);
            })
            ->when($filters['founding_circle'] === 'yes', function (Builder $query): void {
                $query->where('grants_founding_circle', true);
            })
            ->when($filters['founding_circle'] === 'no', function (Builder $query): void {
                $query->where('grants_founding_circle', false);
            })
            ->when($filters['stock'] === 'out_of_stock', function (Builder $query) use ($stockExpression): void {
                $query->whereRaw("({$stockExpression}) = 0");
            })
            ->when($filters['stock'] === 'under_10', function (Builder $query) use ($stockExpression): void {
                $query->whereRaw("({$stockExpression}) < 10")
                    ->whereRaw("({$stockExpression}) is not null");
            })
            ->tap(function (Builder $query) use ($filters): void {
                if (in_array($filters['stock'], ['out_of_stock', 'under_10', 'low_to_high'], true)) {
                    $query->orderByRaw(
                        'case when products.type = ? then 1 else 0 end',
                        [ProductType::Bundle->value],
                    )->orderByRaw('catalog_stock asc')->orderByDesc('products.id');

                    return;
                }

                $query->latest('products.id');
            })
            ->paginate($filters['per_page'])
            ->withQueryString()
            ->through(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->translated('name'),
                'slug' => $product->slug,
                'type' => $product->type->value,
                'amount' => (string) $product->amount,
                'stock' => $product->type === ProductType::Bundle
                    ? null
                    : (int) ($product->getAttribute('catalog_stock') ?? 0),
                'is_published' => $product->is_published,
                'grants_founding_circle' => $product->grants_founding_circle,
            ]);

        return Inertia::render('admin/products/index', [
            'products' => $products,
            'filters' => [
                'search' => $filters['search'],
                'type' => $filters['type'],
                'status' => $filters['status'],
                'founding_circle' => $filters['founding_circle'],
                'stock' => $filters['stock'],
                'per_page' => $filters['per_page'],
            ],
            'perPageOptions' => self::CATALOG_PER_PAGE_OPTIONS,
        ]);
    }

    public function create(string $locale): Response
    {
        return Inertia::render('admin/products/create', [
            'sectionCatalogue' => ProductSectionKey::catalogue(),
            'ritualCandidates' => $this->ritualCandidates(),
        ]);
    }

    public function show(string $locale, Product $product): Response
    {
        $product->loadMissing([
            'translations',
            'sections.items.translations',
            'sections.translations',
            'faqs.translations',
            'bundleItems.child',
            'bundleItems.variant',
            'addonLinks.addon',
        ]);

        return Inertia::render('admin/products/show', [
            'product' => $this->translatedProduct($product, $locale),
            'locales' => $this->translationLocales(),
            'translations' => $this->translationBundle($product),
            'translationStatus' => $this->translationStatus($product),
            'translationSources' => $this->translationSources($product),
            'faqTranslationSources' => $this->faqTranslationSources($product),
            'sectionTranslationSources' => $this->sectionTranslationSources($product),
            'faqTranslations' => $this->faqTranslationBundles($product),
            'faqTranslationStatus' => $this->faqTranslationStatuses($product),
            'sectionTranslations' => $this->sectionTranslationBundle($product),
            'sectionTranslationStatus' => $this->sectionTranslationStatus($product),
            'sectionCatalogue' => ProductSectionKey::catalogue(),
        ]);
    }

    public function store(StoreProductRequest $request, string $locale): RedirectResponse
    {
        $validated = $request->validated();

        $product = DB::transaction(function () use ($validated, $request, $locale): Product {
            $payload = $this->payload($validated);
            $payload['source_locales'] = Product::sourceLocalesFor($locale);
            $payload['gallery'] = $this->syncGallery([], $validated, $request);
            $payload['og_image'] = $this->syncOgImage(null, $validated, $request);

            $product = Product::query()->create($payload);

            $this->syncSections($product, $validated['sections'] ?? [], $locale);
            $this->syncFaqs($product, $validated['faqs'] ?? [], $locale);

            return $product;
        });

        if ($product->isBundle()) {
            Inertia::flash('toast', [
                'type' => 'success',
                'message' => __('Set created. Add the products it contains under Set contents.'),
            ]);

            return redirect()->route('admin.products.edit', [
                'locale' => $locale,
                'product' => $product->id,
                'step' => 'pricing',
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product created.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    public function edit(string $locale, Product $product): Response
    {
        $product->loadMissing('sections.items', 'faqs', 'variants', 'bundleItems.variant', 'addonLinks');

        return Inertia::render('admin/products/edit', [
            'product' => $this->formProduct($product, $locale),
            'sectionCatalogue' => ProductSectionKey::catalogue(),
            'ritualCandidates' => $this->ritualCandidates($product),
            'simpleProductCandidates' => $this->simpleProductCandidates($product),
        ]);
    }

    public function update(UpdateProductRequest $request, string $locale, Product $product): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request, $product, $locale): void {
            $payload = $this->payload($validated);
            $payload['ritual_product_ids'] = array_values(array_diff($payload['ritual_product_ids'], [$product->id]));

            // The form shows the copy in the selected language, so only the text
            // that really changed is saved, and it becomes written in that language.
            $payload = [
                ...Arr::except($payload, self::TRANSLATION_COLUMNS),
                ...$product->sourceAttributesForEdit(self::TRANSLATION_COLUMNS, $payload, $locale),
            ];

            // Tabbed edit screen saves media separately; leave the gallery
            // untouched when this request carries no media fields at all.
            if ($this->carriesMedia($request, $validated)) {
                $payload['gallery'] = $this->syncGallery($product->gallery ?? [], $validated, $request);
            }

            if ($this->carriesOgImage($request, $validated)) {
                $payload['og_image'] = $this->syncOgImage($product->og_image, $validated, $request);
            }

            $product->update($payload);

            if (! $product->isBundle()) {
                $product->bundleItems()->delete();
            }

            if (! $product->isSimple()) {
                $product->variants()->get()->each->delete();
                // Leaving Simple: drop this product from every set and add-on link
                // that pointed at it, so composition never keeps a non-Simple child.
                $affectedBundleIds = $product->bundleMemberships()->pluck('bundle_product_id')->unique()->all();
                $product->bundleMemberships()->delete();
                $product->addonMemberships()->delete();

                foreach ($affectedBundleIds as $bundleId) {
                    $bundle = Product::query()->find($bundleId);
                    if ($bundle !== null) {
                        app(EditionInventory::class)->bust($bundle);
                    }
                }
            }

            if ($product->isLimitedEdition()) {
                $product->addonLinks()->delete();
            }

            if (array_key_exists('sections', $validated)) {
                $this->syncSections($product, $validated['sections'] ?? [], $locale);
            }

            if (array_key_exists('faqs', $validated)) {
                $this->syncFaqs($product, $validated['faqs'] ?? [], $locale);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product updated.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    /**
     * Media tab of the edit screen: gallery only, so nothing else is touched.
     */
    public function updateMedia(UpdateProductMediaRequest $request, string $locale, Product $product): RedirectResponse
    {
        $product->update([
            'gallery' => $this->syncGallery($product->gallery ?? [], $request->validated(), $request),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Images updated.')]);

        return back();
    }

    public function updateSections(
        UpdateProductSectionsRequest $request,
        string $locale,
        Product $product,
    ): RedirectResponse {
        DB::transaction(fn () => $this->syncSections($product, $request->validated('sections') ?? [], $locale));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sections saved.')]);

        return back();
    }

    public function updateFaqs(
        UpdateProductFaqsRequest $request,
        string $locale,
        Product $product,
    ): RedirectResponse {
        DB::transaction(fn () => $this->syncFaqs($product, $request->validated('faqs') ?? [], $locale));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('FAQs saved.')]);

        return back();
    }

    /**
     * Replaces the product's sections with the submitted set. Sections keep
     * their row (and therefore their translations) when the key already
     * exists; items are rewritten because they carry no stable client id.
     *
     * @param  array<int, array<string, mixed>>  $sections
     */
    private function syncSections(Product $product, array $sections, string $locale): void
    {
        $keptKeys = [];

        foreach (array_values($sections) as $index => $section) {
            $key = ProductSectionKey::from((string) $section['key']);
            $keptKeys[] = $key->value;

            $text = [
                'eyebrow' => $section['eyebrow'] ?? null,
                'heading' => $section['heading'] ?? null,
                'subheading' => $section['subheading'] ?? null,
                'intro' => $section['intro'] ?? null,
            ];

            $plain = [
                'is_visible' => (bool) ($section['is_visible'] ?? true),
                'include_house_card' => (bool) ($section['include_house_card'] ?? true),
                'sort_order' => (int) ($section['sort_order'] ?? $index),
            ];

            /** @var ProductSection|null $model */
            $model = $product->sections()->where('key', $key->value)->first();

            if ($model instanceof ProductSection) {
                $model->update([
                    ...$plain,
                    ...$model->sourceAttributesForEdit(self::SECTION_TRANSLATION_COLUMNS, $text, $locale),
                ]);
            } else {
                /** @var ProductSection $model */
                $model = $product->sections()->create([
                    'key' => $key->value,
                    ...$plain,
                    ...$text,
                    'source_locales' => ProductSection::sourceLocalesFor($locale),
                ]);
            }

            $this->syncSectionImage($model, $section, $index);
            $this->syncSectionItems($model, $section['items'] ?? [], $locale);
        }

        $product->sections()
            ->whereNotIn('key', $keptKeys)
            ->get()
            ->each(function (ProductSection $section): void {
                $this->deleteStoredMedia($section->image_path);
                $section->delete();
            });
    }

    /**
     * @param  array<string, mixed>  $section
     */
    private function syncSectionImage(ProductSection $model, array $section, int $index): void
    {
        $remove = (bool) ($section['remove_image'] ?? false);

        if ($remove) {
            $this->deleteStoredMedia($model->image_path);
            $model->update(['image_path' => null]);

            return;
        }

        $file = $this->sectionImageUpload($section, $index);

        if ($file instanceof UploadedFile) {
            $this->deleteStoredMedia($model->image_path);

            $updates = [
                'image_path' => $file->store('products/sections', 'public'),
            ];

            if (filled($model->image_key) && Imagery::assetPath((string) $model->image_key) === null) {
                $updates['image_key'] = null;
            }

            $model->update($updates);
        }
    }

    /**
     * Resolve a section image upload by index, falling back to a key match so
     * reordered section arrays still bind the file to the correct row.
     *
     * @param  array<string, mixed>  $section
     */
    private function sectionImageUpload(array $section, int $index): ?UploadedFile
    {
        $file = request()->file("sections.{$index}.image");

        if ($file instanceof UploadedFile) {
            return $file;
        }

        $key = (string) ($section['key'] ?? '');

        if ($key === '') {
            return null;
        }

        foreach (array_values(request()->input('sections', [])) as $at => $row) {
            if (! is_array($row) || (string) ($row['key'] ?? '') !== $key) {
                continue;
            }

            $candidate = request()->file("sections.{$at}.image");

            if ($candidate instanceof UploadedFile) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncSectionItems(ProductSection $section, array $items, string $locale): void
    {
        $existing = $section->items()->get()->values();

        foreach (array_values($items) as $index => $item) {
            $plain = [
                'number_label' => $item['number_label'] ?? null,
                'icon' => $item['icon'] ?? null,
                'sort_order' => $index,
            ];

            $text = [
                'title' => $item['title'] ?? null,
                'body' => $item['body'] ?? null,
            ];

            $current = $existing->get($index);

            if ($current instanceof ProductSectionItem) {
                $current->update([
                    ...$plain,
                    ...$current->sourceAttributesForEdit(self::SECTION_ITEM_TRANSLATION_COLUMNS, $text, $locale),
                ]);

                continue;
            }

            $section->items()->create([
                ...$plain,
                ...$text,
                'source_locales' => ProductSectionItem::sourceLocalesFor($locale),
            ]);
        }

        $existing->slice(count($items))
            ->each(fn (ProductSectionItem $item) => $item->delete());
    }

    /**
     * @param  array<int, array<string, mixed>>  $faqs
     */
    private function syncFaqs(Product $product, array $faqs, string $locale): void
    {
        $existing = $product->faqs()->get()->values();

        foreach (array_values($faqs) as $index => $faq) {
            $plain = [
                'is_published' => (bool) ($faq['is_published'] ?? true),
                'sort_order' => $index,
            ];

            $text = [
                'question' => (string) $faq['question'],
                'answer' => (string) $faq['answer'],
            ];

            $current = $existing->get($index);

            if ($current instanceof ProductFaq) {
                $current->update([
                    ...$plain,
                    ...$current->sourceAttributesForEdit(self::FAQ_TRANSLATION_COLUMNS, $text, $locale),
                ]);

                continue;
            }

            $product->faqs()->create([
                ...$plain,
                ...$text,
                'source_locales' => ProductFaq::sourceLocalesFor($locale),
            ]);
        }

        $existing->slice(count($faqs))
            ->each(fn (ProductFaq $faq) => $faq->delete());
    }

    public function updateTranslations(
        UpdateProductTranslationsRequest $request,
        string $locale,
        Product $product,
    ): RedirectResponse {
        $targetLocale = (string) $request->validated('target_locale');

        $this->storeManualTranslations(
            $product,
            $targetLocale,
            self::TRANSLATION_COLUMNS,
            (array) ($request->validated($targetLocale) ?? []),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Translations saved.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    public function translate(TranslateProductRequest $request, string $locale, Product $product): RedirectResponse
    {
        $product->dispatchDeepLTranslation([(string) $request->validated('target_locale')], null, true);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Translations are being updated.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    public function updateFaqTranslations(
        UpdateProductFaqTranslationsRequest $request,
        string $locale,
        Product $product,
        ProductFaq $faq,
    ): RedirectResponse {
        abort_unless($faq->product_id === $product->id, 404);

        $targetLocale = (string) $request->validated('target_locale');

        $this->storeManualTranslations(
            $faq,
            $targetLocale,
            self::FAQ_TRANSLATION_COLUMNS,
            (array) ($request->validated($targetLocale) ?? []),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Translations saved.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    public function translateFaq(
        TranslateProductFaqRequest $request,
        string $locale,
        Product $product,
        ProductFaq $faq,
    ): RedirectResponse {
        abort_unless($faq->product_id === $product->id, 404);

        $faq->dispatchDeepLTranslation([(string) $request->validated('target_locale')], null, true);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Translations are being updated.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    public function updateSectionTranslations(
        UpdateProductSectionTranslationsRequest $request,
        string $locale,
        Product $product,
    ): RedirectResponse {
        $targetLocale = (string) $request->validated('target_locale');
        $sectionsPayload = $request->validated($targetLocale.'.sections') ?? [];
        $product->loadMissing('sections.items');

        if (is_array($sectionsPayload)) {
            foreach ($product->sections as $section) {
                $sectionData = $sectionsPayload[(string) $section->id] ?? null;

                if (! is_array($sectionData)) {
                    continue;
                }

                $this->storeManualTranslations($section, $targetLocale, self::SECTION_TRANSLATION_COLUMNS, $sectionData);

                $itemsPayload = is_array($sectionData['items'] ?? null)
                    ? $sectionData['items']
                    : [];

                foreach ($section->items as $item) {
                    $itemData = $itemsPayload[(string) $item->id] ?? null;

                    if (is_array($itemData)) {
                        $this->storeManualTranslations($item, $targetLocale, self::SECTION_ITEM_TRANSLATION_COLUMNS, $itemData);
                    }
                }
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Translations saved.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    public function translateSections(
        TranslateProductSectionsRequest $request,
        string $locale,
        Product $product,
    ): RedirectResponse {
        $targetLocales = [(string) $request->validated('target_locale')];
        $product->loadMissing('sections.items');

        foreach ($product->sections as $section) {
            $section->dispatchDeepLTranslation($targetLocales, null, true);

            foreach ($section->items as $item) {
                $item->dispatchDeepLTranslation($targetLocales, null, true);
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Translations are being updated.')]);

        return redirect()->route('admin.products.show', [
            'locale' => $locale,
            'product' => $product->id,
        ]);
    }

    /**
     * Saves hand-typed copy for one locale, field by field.
     *
     * Only values that differ from what is shown today are written. A field that
     * was written in this very language is a source edit: only the text itself is
     * updated. Any other field becomes a locked (manual) translation row that
     * automatic DeepL runs never overwrite. DeepL is never called from here; the
     * other languages are refreshed with Retranslate.
     *
     * @param  list<string>  $columns
     * @param  array<string, mixed>  $values
     */
    private function storeManualTranslations(Product|ProductFaq|ProductSection|ProductSectionItem $model, string $targetLocale, array $columns, array $values): void
    {
        $sourceColumns = [];

        foreach ($columns as $column) {
            if (! array_key_exists($column, $values)) {
                continue;
            }

            if ($model->translationSourceLocale($column) === $targetLocale) {
                $sourceColumns[] = $column;

                continue;
            }

            $value = (string) ($values[$column] ?? '');

            if ($value === $model->translated($column, $targetLocale)) {
                continue;
            }

            $model->translations()->updateOrCreate(
                [
                    'locale' => $targetLocale,
                    'column' => $column,
                ],
                [
                    'value' => $value,
                    'source_hash' => $model->translationSourceHash($column),
                    'is_manual' => true,
                ],
            );

            $model->unsetRelation('translations');
        }

        if ($sourceColumns === []) {
            return;
        }

        $attributes = $model->sourceAttributesForEdit($sourceColumns, $values, $targetLocale);

        if ($attributes !== []) {
            // Saving by hand never calls DeepL: the other languages keep their
            // current text until Retranslate is used on them.
            $model->updateWithoutTranslating($attributes);
        }
    }

    public function destroy(string $locale, Product $product): RedirectResponse
    {
        if ($product->orders()->exists() || $product->orderItems()->exists()) {
            return back()->withErrors([
                'product' => __('This product has orders and cannot be deleted. Unpublish it instead.'),
            ]);
        }

        foreach ($product->gallery ?? [] as $path) {
            $this->deleteStoredMedia(is_string($path) ? $path : null);
        }

        $product->editionPieces()->delete();
        $product->variants()->get()->each->delete();
        $product->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Product deleted.')]);

        return redirect()->route('admin.products.index');
    }

    public function inventory(Request $request, string $locale, Product $product, EditionInventory $inventory): Response
    {
        abort_unless($product->isLimitedEdition(), 404);

        return $this->renderInventory($request, $product, $inventory);
    }

    public function renderInventory(Request $request, Product $product, EditionInventory $inventory): Response
    {
        $snapshot = $inventory->snapshot($product);
        $filters = $this->inventoryFilters($request);

        $pieces = EditionPiece::query()
            ->where('product_id', $product->id)
            ->with(['order:id,name,email,user_id,created_at'])
            ->tap(fn ($query) => $this->applyInventoryFilters($query, $product, $filters))
            ->orderBy('edition_number')
            ->paginate($filters['per_page'])
            ->withQueryString()
            ->through(fn (EditionPiece $piece) => [
                'sku' => $product->formatEditionSkuForLabel($piece->edition_number),
                'label' => $piece->edition_number,
                'status' => $piece->status->value,
                'status_key' => $piece->status->value,
                'notes' => $piece->notes ?? '',
                'order_id' => $piece->order_id,
                'order_reference' => $piece->order?->reference(),
                'purchaser_user_id' => $piece->order?->user_id,
                'purchaser_name' => $piece->order?->name,
                'purchaser_email' => $piece->order?->email,
            ]);

        return Inertia::render('admin/heritage/index', [
            'product' => $this->formProduct($product),
            'catalog' => Product::query()
                ->where('type', ProductType::LimitedEdition)
                ->orderBy('name')
                ->get()
                ->map(fn (Product $item) => [
                    'id' => $item->id,
                    'name' => $item->name,
                ]),
            'inventory' => [
                'product_name' => $product->name,
                'total' => $snapshot['total'],
                'reserved' => $snapshot['reserved'],
                'available' => $snapshot['available'],
            ],
            'pieces' => $pieces,
            'filters' => [
                'search' => $filters['search'],
                'number_from' => $filters['number_from'] !== null ? (string) $filters['number_from'] : '',
                'number_to' => $filters['number_to'] !== null ? (string) $filters['number_to'] : '',
                'status' => $filters['status']?->value ?? '',
                'per_page' => $filters['per_page'],
            ],
            'perPageOptions' => self::INVENTORY_PER_PAGE_OPTIONS,
        ]);
    }

    /**
     * @return array{search: string, type: string, status: string, founding_circle: string, stock: string, per_page: int}
     */
    private function catalogFilters(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $type = trim((string) $request->query('type', ''));
        $status = trim((string) $request->query('status', ''));
        $foundingCircle = trim((string) $request->query('founding_circle', ''));
        $stock = trim((string) $request->query('stock', ''));

        if (ProductType::tryFrom($type) === null) {
            $type = '';
        }

        if (! in_array($status, ['published', 'draft'], true)) {
            $status = '';
        }

        if (! in_array($foundingCircle, ['yes', 'no'], true)) {
            $foundingCircle = '';
        }

        if (! in_array($stock, ['out_of_stock', 'under_10', 'low_to_high'], true)) {
            $stock = '';
        }

        return [
            'search' => $search,
            'type' => $type,
            'status' => $status,
            'founding_circle' => $foundingCircle,
            'stock' => $stock,
            'per_page' => $this->catalogPerPage($request),
        ];
    }

    /**
     * Sellable units for catalog filters: available edition pieces, summed option
     * stock, or the product's own stock. Sets have no own stock column.
     */
    private function catalogStockExpression(): string
    {
        $available = EditionPieceStatus::Available->value;
        $limited = ProductType::LimitedEdition->value;
        $simple = ProductType::Simple->value;
        $bundle = ProductType::Bundle->value;

        return <<<SQL
            case
                when products.type = '{$bundle}' then null
                when products.type = '{$limited}' then (
                    select count(*)
                    from edition_pieces
                    where edition_pieces.product_id = products.id
                      and edition_pieces.status = '{$available}'
                )
                when products.type = '{$simple}' and exists (
                    select 1
                    from product_variants
                    where product_variants.product_id = products.id
                ) then (
                    select coalesce(sum(product_variants.stock_quantity), 0)
                    from product_variants
                    where product_variants.product_id = products.id
                )
                else coalesce(products.stock_quantity, 0)
            end
        SQL;
    }

    private function catalogPerPage(Request $request): int
    {
        $perPage = $this->nullablePositiveInt($request->query('per_page'));

        if ($perPage !== null && in_array($perPage, self::CATALOG_PER_PAGE_OPTIONS, true)) {
            return $perPage;
        }

        return self::CATALOG_PER_PAGE_DEFAULT;
    }

    /**
     * @return array{search: string, number_from: int|null, number_to: int|null, status: EditionPieceStatus|null, per_page: int}
     */
    private function inventoryFilters(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $statusValue = trim((string) $request->query('status', ''));
        $numberFrom = $this->nullablePositiveInt($request->query('number_from'));
        $numberTo = $this->nullablePositiveInt($request->query('number_to'));

        if ($numberFrom !== null && $numberTo !== null && $numberFrom > $numberTo) {
            [$numberFrom, $numberTo] = [$numberTo, $numberFrom];
        }

        return [
            'search' => $search,
            'number_from' => $numberFrom,
            'number_to' => $numberTo,
            'status' => EditionPieceStatus::tryFrom($statusValue),
            'per_page' => $this->inventoryPerPage($request),
        ];
    }

    private function inventoryPerPage(Request $request): int
    {
        $perPage = $this->nullablePositiveInt($request->query('per_page'));

        if ($perPage !== null && in_array($perPage, self::INVENTORY_PER_PAGE_OPTIONS, true)) {
            return $perPage;
        }

        return self::INVENTORY_PER_PAGE_DEFAULT;
    }

    /**
     * @param  Builder<EditionPiece>  $query
     * @param  array{search: string, number_from: int|null, number_to: int|null, status: EditionPieceStatus|null, per_page: int}  $filters
     */
    private function applyInventoryFilters($query, Product $product, array $filters): void
    {
        $query
            ->when(
                $filters['number_from'] !== null,
                fn ($inner) => $inner->where(
                    'edition_number',
                    '>=',
                    $product->formatEditionLabel($filters['number_from']),
                ),
            )
            ->when(
                $filters['number_to'] !== null,
                fn ($inner) => $inner->where(
                    'edition_number',
                    '<=',
                    $product->formatEditionLabel($filters['number_to']),
                ),
            )
            ->when($filters['status'] !== null, fn ($inner) => $inner->where(
                'status',
                $filters['status']->value,
            ))
            ->when($filters['search'] !== '', function ($inner) use ($filters, $product): void {
                $search = strtoupper(trim($filters['search']));

                $skuLabels = EditionPiece::query()
                    ->where('product_id', $product->id)
                    ->pluck('edition_number')
                    ->filter(function (string $label) use ($product, $search): bool {
                        return str_starts_with(
                            strtoupper($product->formatEditionSkuForLabel($label)),
                            $search,
                        );
                    })
                    ->values()
                    ->all();

                $inner->where(function ($group) use ($search, $skuLabels): void {
                    $group->where('notes', 'like', "%{$search}%")
                        ->orWhere('edition_number', 'like', $search.'%');

                    if ($skuLabels !== []) {
                        $group->orWhereIn('edition_number', $skuLabels);
                    }

                    $status = EditionPieceStatus::tryFrom(strtolower($search));

                    if ($status !== null) {
                        $group->orWhere('status', $status->value);
                    }
                });
            });
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $number = (int) $value;

        return $number > 0 ? $number : null;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function payload(array $validated): array
    {
        $type = ProductType::from($validated['type']);

        return [
            'name' => $validated['name'],
            'slug' => $validated['slug'],
            'type' => $type,
            'status' => ProductStatus::from($validated['status'] ?? ProductStatus::Active->value),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'amount' => $validated['amount'],
            'currency' => 'eur',
            'price_visibility' => PriceVisibility::from($validated['price_visibility']),
            'ritual_product_ids' => array_values(array_unique(array_map(intval(...), $validated['ritual_product_ids'] ?? []))),
            'edition_total' => $type === ProductType::LimitedEdition ? $validated['edition_total'] : null,
            'edition_number_prefix' => $type === ProductType::LimitedEdition
                ? ($validated['edition_number_prefix'] ?? null)
                : null,
            'edition_number_postfix' => $type === ProductType::LimitedEdition
                ? ($validated['edition_number_postfix'] ?? null)
                : null,
            'archive_edition_numbers' => $type === ProductType::LimitedEdition
                ? ($validated['archive_edition_numbers'] ?? [])
                : [],
            'stock_quantity' => $type === ProductType::Simple ? $validated['stock_quantity'] : null,
            'sku' => $type === ProductType::LimitedEdition
                ? null
                : (CatalogSku::normalize($validated['sku'] ?? null)),
            'is_published' => $validated['is_published'],
            'public_at' => $validated['public_at'] ?? null,
            'grants_founding_circle' => $validated['grants_founding_circle'],
            'expected_delivery_label' => $validated['expected_delivery_label'] ?? null,
            'eyebrow' => $validated['eyebrow'] ?? null,
            'hero_eyebrow' => $validated['hero_eyebrow'] ?? null,
            'hero_subtitle' => $validated['hero_subtitle'] ?? null,
            'description' => $validated['description'] ?? null,
            'long_description' => $validated['long_description'] ?? null,
            'meta_title' => $validated['meta_title'] ?? null,
            'meta_description' => $validated['meta_description'] ?? null,
            'meta_keywords' => $validated['meta_keywords'] ?? null,
            'sold_out_behavior' => 'keep_page',
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function carriesOgImage(Request $request, array $validated): bool
    {
        return $request->hasFile('og_image')
            || ($validated['remove_og_image'] ?? false) === true;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncOgImage(?string $current, array $validated, Request $request): ?string
    {
        if (($validated['remove_og_image'] ?? false) === true) {
            $this->deleteStoredMedia($current);
            $current = null;
        }

        if ($request->hasFile('og_image')) {
            $this->deleteStoredMedia($current);
            $stored = $request->file('og_image')?->store('products', 'public');
            $current = is_string($stored) && $stored !== '' ? $stored : null;
        }

        return $current;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function carriesMedia(Request $request, array $validated): bool
    {
        return $request->hasFile('primary_image')
            || $request->hasFile('gallery_images')
            || $request->has('gallery_keep')
            || ($validated['remove_primary_image'] ?? false) === true;
    }

    /**
     * @param  list<string>  $currentGallery
     * @param  array<string, mixed>  $validated
     * @return list<string>
     */
    private function syncGallery(array $currentGallery, array $validated, Request $request): array
    {
        $primary = $currentGallery[0] ?? null;
        $extras = array_values(array_slice($currentGallery, 1));

        if (($validated['remove_primary_image'] ?? false) === true) {
            $this->deleteStoredMedia($primary);
            $primary = null;
        }

        if ($request->hasFile('primary_image')) {
            $this->deleteStoredMedia($primary);
            $primary = $request->file('primary_image')?->store('products', 'public');
        }

        /** @var list<string>|null $keep */
        $keep = $validated['gallery_keep'] ?? null;

        if (is_array($keep)) {
            $removed = array_values(array_diff($extras, $keep));

            foreach ($removed as $path) {
                $this->deleteStoredMedia($path);
            }

            $extras = array_values(array_filter(
                $extras,
                fn (string $path): bool => in_array($path, $keep, true),
            ));
        }

        if ($request->hasFile('gallery_images')) {
            /** @var list<UploadedFile|null> $files */
            $files = $request->file('gallery_images') ?? [];

            foreach ($files as $file) {
                if ($file instanceof UploadedFile) {
                    $extras[] = $file->store('products', 'public');
                }
            }
        }

        return array_values(array_filter(
            [$primary, ...$extras],
            fn (mixed $path): bool => is_string($path) && $path !== '',
        ));
    }

    private function deleteStoredMedia(?string $path): void
    {
        if ($path === null || $path === '' || ! str_contains($path, '/')) {
            return;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * The products a bag can suggest next to this one ("complete the ritual"):
     * every other published product, with its name in the default language.
     *
     * @return list<array{id: int, name: string}>
     */
    private function ritualCandidates(?Product $except = null): array
    {
        return Product::query()
            ->where('is_published', true)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->id))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product): array => ['id' => $product->id, 'name' => $product->defaultLocaleName()])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formProduct(Product $product, ?string $locale = null): array
    {
        $gallery = $product->gallery ?? [];
        $primaryPath = $gallery[0] ?? null;
        $extraPaths = array_values(array_slice($gallery, 1));

        return [
            'id' => $product->id,
            'name' => $this->formText($product, 'name', $locale, $product->name ?? ''),
            'slug' => $product->slug,
            'type' => $product->type->value,
            'status' => ($product->status ?? ProductStatus::Active)->value,
            'sort_order' => $product->sort_order ?? 0,
            'amount' => (string) $product->amount,
            'currency' => $product->currency,
            'price_visibility' => ($product->price_visibility ?? PriceVisibility::Public)->value,
            'ritual_product_ids' => array_map(strval(...), $product->ritual_product_ids ?? []),
            'edition_total' => $product->edition_total,
            'edition_number_prefix' => $product->edition_number_prefix ?? '',
            'edition_number_postfix' => $product->edition_number_postfix ?? '',
            'archive_edition_numbers' => $product->archiveEditionNumberList(),
            'stock_quantity' => $product->stock_quantity,
            'sku' => $product->sku ?? '',
            'is_published' => $product->is_published,
            'public_at' => $product->public_at?->format('Y-m-d\TH:i'),
            'grants_founding_circle' => $product->grants_founding_circle,
            'expected_delivery_label' => $this->formText($product, 'expected_delivery_label', $locale, $product->expected_delivery_label),
            'eyebrow' => $this->formText($product, 'eyebrow', $locale, $product->eyebrow ?? ''),
            'hero_eyebrow' => $this->formText($product, 'hero_eyebrow', $locale, $product->hero_eyebrow ?? ''),
            'hero_subtitle' => $this->formText($product, 'hero_subtitle', $locale, $product->hero_subtitle ?? ''),
            'description' => $this->formText($product, 'description', $locale, $product->description ?? ''),
            'long_description' => $this->formText($product, 'long_description', $locale, $product->long_description ?? ''),
            'meta_title' => $this->formText($product, 'meta_title', $locale, $product->meta_title ?? ''),
            'meta_description' => $this->formText($product, 'meta_description', $locale, $product->meta_description ?? ''),
            'meta_keywords' => $this->formText($product, 'meta_keywords', $locale, $product->meta_keywords ?? ''),
            'stripe_price_id' => $product->stripe_price_id,
            'primary_image' => $this->existingMediaFile($primaryPath),
            'og_image' => $this->existingMediaFile($product->og_image),
            'gallery_images' => array_values(array_filter(array_map(
                fn (string $path): ?array => $this->existingMediaFile($path),
                $extraPaths,
            ))),
            'sections' => $this->formSections($product, $locale),
            'faqs' => $this->formFaqs($product, $locale),
            'variants' => $product->variants
                ->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'name_en' => $variant->name_en ?? '',
                    'name_fr' => $variant->name_fr ?? '',
                    'stock_quantity' => (string) $variant->stock_quantity,
                    'amount' => $variant->amount !== null ? (string) $variant->amount : '',
                    'sku' => $variant->sku ?? '',
                    'existing_image' => $this->existingMediaFile($variant->image_path),
                ])
                ->values()
                ->all(),
            'bundle_items' => $product->bundleItems
                ->map(fn (ProductBundleItem $item): array => [
                    'child_product_id' => (string) $item->child_product_id,
                    'product_variant_id' => $item->product_variant_id !== null ? (string) $item->product_variant_id : '',
                    'quantity' => (string) $item->quantity,
                ])
                ->values()
                ->all(),
            'addon_links' => $product->addonLinks
                ->map(fn (ProductAddonLink $link): array => [
                    'addon_product_id' => (string) $link->addon_product_id,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Simple products (with their options) that may become set children or add-ons.
     *
     * @return list<array{id: int, name: string, variants: list<array{id: int, name: string}>}>
     */
    private function simpleProductCandidates(?Product $except = null): array
    {
        return Product::query()
            ->where('type', ProductType::Simple)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->id))
            ->with('variants')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $candidate): array => [
                'id' => $candidate->id,
                'name' => $candidate->defaultLocaleName(),
                'variants' => $candidate->variants
                    ->map(fn (ProductVariant $variant): array => [
                        'id' => $variant->id,
                        'name' => $variant->name,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * Copy for the admin form: the text as shown in the selected language, or the
     * stored source text when no language is given.
     */
    private function formText(Product|ProductFaq|ProductSection|ProductSectionItem $model, string $column, ?string $locale, ?string $source): ?string
    {
        return $locale === null ? $source : $model->translated($column, $locale);
    }

    /**
     * Section rows for the admin form, in the selected language when one is given.
     *
     * @return list<array<string, mixed>>
     */
    private function formSections(Product $product, ?string $locale = null): array
    {
        $product->loadMissing('sections.items');

        return $product->sections
            ->map(fn (ProductSection $section): array => [
                'id' => $section->id,
                'key' => $section->key->value,
                'eyebrow' => $this->formText($section, 'eyebrow', $locale, $section->eyebrow ?? ''),
                'heading' => $this->formText($section, 'heading', $locale, $section->heading ?? ''),
                'subheading' => $this->formText($section, 'subheading', $locale, $section->subheading ?? ''),
                'intro' => $this->formText($section, 'intro', $locale, $section->intro ?? ''),
                'image_key' => $section->image_key ?? '',
                'existing_image' => filled($section->image_path)
                    ? Product::resolveDisplayMediaUrl((string) $section->image_path)
                    : null,
                'is_visible' => (bool) $section->is_visible,
                'include_house_card' => (bool) $section->include_house_card,
                'sort_order' => $section->sort_order ?? 0,
                'items' => $section->items
                    ->map(fn (ProductSectionItem $item): array => [
                        'uid' => 'item-'.$item->id,
                        'number_label' => $item->number_label ?? '',
                        'icon' => $item->icon ?? '',
                        'title' => $this->formText($item, 'title', $locale, $item->title ?? ''),
                        'body' => $this->formText($item, 'body', $locale, $item->body ?? ''),
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function formFaqs(Product $product, ?string $locale = null): array
    {
        $product->loadMissing('faqs');

        return $product->faqs
            ->map(fn (ProductFaq $faq): array => [
                'uid' => 'faq-'.$faq->id,
                'id' => $faq->id,
                'question' => $this->formText($faq, 'question', $locale, $faq->question),
                'answer' => $this->formText($faq, 'answer', $locale, $faq->answer),
                'is_published' => (bool) $faq->is_published,
            ])
            ->values()
            ->all();
    }

    /**
     * Locale-resolved copy for the show page: same shape as formProduct(),
     * with the translatable text columns swapped for the active locale's value.
     *
     * @return array<string, mixed>
     */
    private function translatedProduct(Product $product, string $locale): array
    {
        $data = $this->formProduct($product, $locale);

        foreach (self::TRANSLATION_COLUMNS as $column) {
            $data[$column] = $product->translated($column, $locale);
        }

        $data['bundle_composition'] = $product->isBundle()
            ? $product->bundleCompositionShare($locale)
            : [];

        $data['linked_addons'] = $product->isLimitedEdition()
            ? []
            : $product->addonLinks
                ->map(fn (ProductAddonLink $link): ?array => $link->addon === null ? null : [
                    'id' => $link->addon->id,
                    'name' => $link->addon->translated('name', $locale) ?: $link->addon->defaultLocaleName(),
                ])
                ->filter()
                ->values()
                ->all();

        return $data;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function translationBundle(Product $product): array
    {
        $bundle = [];

        foreach ($this->translationLocales() as $targetLocale) {
            $bundle[$targetLocale] = collect(self::TRANSLATION_COLUMNS)
                ->mapWithKeys(fn (string $column): array => [
                    $column => $product->translated($column, $targetLocale),
                ])
                ->all();
        }

        return $bundle;
    }

    /**
     * Per locale and column: true when nothing is missing, i.e. the locale is the
     * column's source language, the source text is empty, or a translation row exists.
     *
     * @return array<string, array<string, bool>>
     */
    private function translationStatus(Product $product): array
    {
        $status = [];

        foreach ($this->translationLocales() as $targetLocale) {
            $status[$targetLocale] = collect(self::TRANSLATION_COLUMNS)
                ->mapWithKeys(fn (string $column): array => [
                    $column => $this->isTranslated($product, $targetLocale, $column),
                ])
                ->all();
        }

        return $status;
    }

    /**
     * The language each product column was written in.
     *
     * @return array<string, string>
     */
    private function translationSources(Product $product): array
    {
        return collect(self::TRANSLATION_COLUMNS)
            ->mapWithKeys(fn (string $column): array => [$column => $product->translationSourceLocale($column)])
            ->all();
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function faqTranslationSources(Product $product): array
    {
        return $product->faqs
            ->mapWithKeys(fn (ProductFaq $faq): array => [
                $faq->id => collect(self::FAQ_TRANSLATION_COLUMNS)
                    ->mapWithKeys(fn (string $column): array => [$column => $faq->translationSourceLocale($column)])
                    ->all(),
            ])
            ->all();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sectionTranslationSources(Product $product): array
    {
        $product->loadMissing('sections.items');

        return $product->sections
            ->mapWithKeys(fn (ProductSection $section): array => [
                (string) $section->id => [
                    ...collect(self::SECTION_TRANSLATION_COLUMNS)
                        ->mapWithKeys(fn (string $column): array => [$column => $section->translationSourceLocale($column)])
                        ->all(),
                    'items' => $section->items
                        ->mapWithKeys(fn (ProductSectionItem $item): array => [
                            (string) $item->id => collect(self::SECTION_ITEM_TRANSLATION_COLUMNS)
                                ->mapWithKeys(fn (string $column): array => [$column => $item->translationSourceLocale($column)])
                                ->all(),
                        ])
                        ->all(),
                ],
            ])
            ->all();
    }

    private function isTranslated(Product|ProductFaq|ProductSection|ProductSectionItem $model, string $targetLocale, string $column): bool
    {
        if ($targetLocale === $model->translationSourceLocale($column) || blank($model->getAttribute($column))) {
            return true;
        }

        return $model->translations->contains(
            fn (Translation $translation): bool => $translation->locale === $targetLocale
                && $translation->column === $column,
        );
    }

    /**
     * @return array<int, array<string, array{question: string, answer: string}>>
     */
    private function faqTranslationBundles(Product $product): array
    {
        $bundles = [];

        foreach ($product->faqs as $faq) {
            $faq->loadMissing('translations');
            $bundle = [];

            foreach ($this->translationLocales() as $targetLocale) {
                $bundle[$targetLocale] = [
                    'question' => $faq->translated('question', $targetLocale),
                    'answer' => $faq->translated('answer', $targetLocale),
                ];
            }

            $bundles[$faq->id] = $bundle;
        }

        return $bundles;
    }

    /**
     * @return array<int, array<string, array{question: bool, answer: bool}>>
     */
    private function faqTranslationStatuses(Product $product): array
    {
        $statuses = [];

        foreach ($product->faqs as $faq) {
            $faq->loadMissing('translations');
            $status = [];

            foreach ($this->translationLocales() as $targetLocale) {
                $status[$targetLocale] = [
                    'question' => $this->isTranslated($faq, $targetLocale, 'question'),
                    'answer' => $this->isTranslated($faq, $targetLocale, 'answer'),
                ];
            }

            $statuses[$faq->id] = $status;
        }

        return $statuses;
    }

    /**
     * @return array<string, array{sections: array<string, array<string, mixed>>}>
     */
    private function sectionTranslationBundle(Product $product): array
    {
        $bundle = [];

        foreach ($this->translationLocales() as $targetLocale) {
            $sections = [];

            foreach ($product->sections as $section) {
                $section->loadMissing('translations', 'items.translations');

                $items = [];

                foreach ($section->items as $item) {
                    $items[(string) $item->id] = [
                        'title' => $item->translated('title', $targetLocale),
                        'body' => $item->translated('body', $targetLocale),
                    ];
                }

                $sections[(string) $section->id] = [
                    'key' => $section->key->value,
                    'eyebrow' => $section->translated('eyebrow', $targetLocale),
                    'heading' => $section->translated('heading', $targetLocale),
                    'subheading' => $section->translated('subheading', $targetLocale),
                    'intro' => $section->translated('intro', $targetLocale),
                    'items' => $items,
                ];
            }

            $bundle[$targetLocale] = ['sections' => $sections];
        }

        return $bundle;
    }

    /**
     * @return array<string, array{sections: array<string, array<string, mixed>>}>
     */
    private function sectionTranslationStatus(Product $product): array
    {
        $status = [];

        foreach ($this->translationLocales() as $targetLocale) {
            $sections = [];

            foreach ($product->sections as $section) {
                $section->loadMissing('translations', 'items.translations');

                $items = [];

                foreach ($section->items as $item) {
                    $items[(string) $item->id] = [
                        'title' => $this->isTranslated($item, $targetLocale, 'title'),
                        'body' => $this->isTranslated($item, $targetLocale, 'body'),
                    ];
                }

                $sections[(string) $section->id] = [
                    'eyebrow' => $this->isTranslated($section, $targetLocale, 'eyebrow'),
                    'heading' => $this->isTranslated($section, $targetLocale, 'heading'),
                    'subheading' => $this->isTranslated($section, $targetLocale, 'subheading'),
                    'intro' => $this->isTranslated($section, $targetLocale, 'intro'),
                    'items' => $items,
                ];
            }

            $status[$targetLocale] = ['sections' => $sections];
        }

        return $status;
    }

    /**
     * @return array{id: string, path: string, url: string, mime_type: string, name: string}|null
     */
    private function existingMediaFile(?string $path): ?array
    {
        if ($path === null || $path === '') {
            return null;
        }

        return [
            'id' => $path,
            'path' => $path,
            'url' => Product::resolveDisplayMediaUrl($path),
            'mime_type' => 'image/*',
            'name' => basename($path),
        ];
    }
}
