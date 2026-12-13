<?php

namespace App\Models;

use App\Enums\PriceVisibility;
use App\Enums\ProductSectionKey;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Models\Concerns\TranslatesWithDeepL;
use App\Observers\ProductObserver;
use App\Services\Edition\BundleStock;
use App\Services\Stripe\StripeCatalog;
use App\Support\Imagery;
use App\Support\LongDescription;
use App\Support\Money;
use App\Support\StorefrontGates;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

#[ObservedBy([ProductObserver::class])]
class Product extends Model
{
    public const FOUNDING_SLUG = 'heritage-no-001';

    /** @use HasFactory<ProductFactory> */
    use HasFactory, TranslatesWithDeepL;

    /**
     * @var list<string>
     */
    protected array $translatable = [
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

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'slug',
        'type',
        'amount',
        'currency',
        'price_visibility',
        'edition_total',
        'edition_number_prefix',
        'edition_number_postfix',
        'archive_edition_numbers',
        'stock_quantity',
        'sku',
        'is_published',
        'public_at',
        'grants_founding_circle',
        'expected_delivery_label',
        'sold_out_behavior',
        'gallery',
        'eyebrow',
        'hero_eyebrow',
        'hero_subtitle',
        'description',
        'long_description',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'og_image',
        'brevo_list_id',
        'status',
        'sort_order',
        'ritual_product_ids',
        'source_locales',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source_locales' => 'array',
            'ritual_product_ids' => 'array',
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'amount' => 'decimal:2',
            'price_visibility' => PriceVisibility::class,
            'edition_total' => 'integer',
            'archive_edition_numbers' => 'array',
            'gallery' => 'array',
            'stock_quantity' => 'integer',
            'is_published' => 'boolean',
            'public_at' => 'datetime',
            'grants_founding_circle' => 'boolean',
            'sort_order' => 'integer',
            'brevo_list_id' => 'integer',
        ];
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * The free options (size, colour, ...) of a stock product, in the order the
     * admin set.
     *
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * Children of a Set (bundle), each with how many units one set takes.
     *
     * @return HasMany<ProductBundleItem, $this>
     */
    public function bundleItems(): HasMany
    {
        return $this->hasMany(ProductBundleItem::class, 'bundle_product_id')
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * Optional extras offered on this product's page.
     *
     * @return HasMany<ProductAddonLink, $this>
     */
    public function addonLinks(): HasMany
    {
        return $this->hasMany(ProductAddonLink::class)
            ->orderBy('position')
            ->orderBy('id');
    }

    /**
     * Set rows where this product is a child (not the set itself).
     *
     * @return HasMany<ProductBundleItem, $this>
     */
    public function bundleMemberships(): HasMany
    {
        return $this->hasMany(ProductBundleItem::class, 'child_product_id');
    }

    /**
     * Parent pages that offer this product as an optional add-on.
     *
     * @return HasMany<ProductAddonLink, $this>
     */
    public function addonMemberships(): HasMany
    {
        return $this->hasMany(ProductAddonLink::class, 'addon_product_id');
    }

    /**
     * @return HasMany<ProductNotifyRequest, $this>
     */
    public function notifyRequests(): HasMany
    {
        return $this->hasMany(ProductNotifyRequest::class);
    }

    /**
     * @return HasMany<EditionPiece, $this>
     */
    public function editionPieces(): HasMany
    {
        return $this->hasMany(EditionPiece::class);
    }

    /**
     * @return HasMany<ProductSection, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(ProductSection::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @return HasMany<ProductFaq, $this>
     */
    public function faqs(): HasMany
    {
        return $this->hasMany(ProductFaq::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public static function founding(): ?self
    {
        return static::query()->where('slug', self::FOUNDING_SLUG)->first();
    }

    public function isLimitedEdition(): bool
    {
        return $this->type === ProductType::LimitedEdition;
    }

    public function isSimple(): bool
    {
        return $this->type === ProductType::Simple;
    }

    public function isBundle(): bool
    {
        return $this->type === ProductType::Bundle;
    }

    /**
     * Whether the buyer has to choose an option. Only a stock product has options;
     * a limited edition is told apart by its number.
     */
    public function hasVariants(): bool
    {
        return $this->isSimple() && $this->variants()->exists();
    }

    /**
     * What is in stock: the options' stock added up when the product has options,
     * complete sets when it is a Set, else the product's own stock.
     */
    public function stockOnHand(): int
    {
        if ($this->isBundle()) {
            return app(BundleStock::class)->availableSets($this);
        }

        if ($this->hasVariants()) {
            return (int) $this->variants()->sum('stock_quantity');
        }

        return max(0, (int) $this->stock_quantity);
    }

    /**
     * The options for the storefront, with the price each one costs.
     *
     * @return list<array{id: int, name: string, amount: string, display_amount: string, in_stock: bool}>
     */
    public function variantShare(): array
    {
        if (! $this->isSimple()) {
            return [];
        }

        return $this->variants
            ->map(fn (ProductVariant $variant): array => [
                'id' => $variant->id,
                'name' => $variant->label(),
                'sku' => $variant->sku,
                'amount' => $variant->unitAmount(),
                'display_amount' => Money::format($variant->unitAmount()),
                'in_stock' => $variant->stock_quantity > 0,
            ])
            ->values()
            ->all();
    }

    /**
     * Published products that the given visitor may see on the storefront.
     * Founding Circle members (and staff) also see products whose `public_at`
     * is still in the future — the 48-hour early-access window.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        $query->where('is_published', true);

        if ($user?->seesEarlyAccess()) {
            return $query;
        }

        return $query->where(function (Builder $inner): void {
            $inner->whereNull('public_at')
                ->orWhere('public_at', '<=', now());
        });
    }

    public function isVisibleTo(?User $user): bool
    {
        if (! $this->is_published) {
            return false;
        }

        if ($this->public_at === null || $this->public_at->lte(now())) {
            return true;
        }

        return $user?->seesEarlyAccess() ?? false;
    }

    /** Published and active: coming soon and archived products are never sold. */
    public function isOnSale(): bool
    {
        return $this->is_published
            && ($this->status ?? ProductStatus::Active) === ProductStatus::Active;
    }

    /**
     * The one rule every way of buying asks (checkout and edition holds), so a
     * hidden button is never the only thing stopping a purchase.
     */
    public function isPurchasableBy(?User $user): bool
    {
        if (! $this->isOnSale() || ! $this->isVisibleTo($user) || ! $this->isPriceVisibleTo($user)) {
            return false;
        }

        // An empty set has nothing to sell; stock itself is checked at the bag.
        if ($this->isBundle() && $this->bundleItems()->doesntExist()) {
            return false;
        }

        return true;
    }

    /** Only a coming soon product the visitor can see takes "notify me" signups. */
    public function acceptsNotifyRequestsFrom(?User $user): bool
    {
        return $this->status === ProductStatus::ComingSoon && $this->isVisibleTo($user);
    }

    /** The "now available" mail waits until anybody can open and buy the product. */
    public function canAnnounceAvailability(): bool
    {
        return $this->isOnSale() && $this->isVisibleTo(null);
    }

    public function isPriceVisibleTo(?User $user): bool
    {
        return $this->priceLockFor($user) === null;
    }

    /**
     * Why the viewer may not see the price, or null when they may. Staff always
     * see it.
     *
     * @return 'login'|'founding_circle'|'on_request'|null
     */
    public function priceLockFor(?User $user): ?string
    {
        if ($user?->isAdmin()) {
            return null;
        }

        return match ($this->price_visibility ?? PriceVisibility::Public) {
            PriceVisibility::Public => null,
            PriceVisibility::Members => $user === null ? 'login' : null,
            PriceVisibility::FoundingCircle => $user?->isFoundingCircle() ? null : 'founding_circle',
            PriceVisibility::Hidden => 'on_request',
        };
    }

    public function isInEarlyAccess(): bool
    {
        return $this->is_published
            && $this->public_at !== null
            && $this->public_at->isFuture();
    }

    /**
     * @return list<int>
     */
    public function archiveEditionNumberList(): array
    {
        return array_values(array_map(
            intval(...),
            $this->archive_edition_numbers ?? [],
        ));
    }

    public function skuPrefix(): string
    {
        if (filled($this->edition_number_prefix)) {
            return (string) $this->edition_number_prefix;
        }

        $letters = strtoupper((string) preg_replace('/[^a-zA-Z]/', '', $this->slug));

        return Str::substr($letters !== '' ? $letters : 'PR', 0, 2);
    }

    public function editionNumberPadWidth(): int
    {
        return max(3, strlen((string) max(1, (int) ($this->edition_total ?? 1))));
    }

    public function formatEditionDigits(int $number): string
    {
        return str_pad((string) $number, $this->editionNumberPadWidth(), '0', STR_PAD_LEFT);
    }

    public function formatEditionLabel(int $number): string
    {
        return ($this->edition_number_prefix ?? '').$this->formatEditionDigits($number).($this->edition_number_postfix ?? '');
    }

    public function parseEditionSequence(string $label): int
    {
        $digits = preg_replace('/\D+/', '', $label) ?? '';

        return $digits !== '' ? (int) $digits : 0;
    }

    public function formatEditionSkuForLabel(string $label): string
    {
        return $this->formatEditionSku($this->parseEditionSequence($label));
    }

    public function formatEditionSku(int $number): string
    {
        $label = $this->formatEditionLabel($number);

        if ($label !== $this->formatEditionDigits($number)) {
            return $label;
        }

        return $this->skuPrefix().'-'.$this->formatEditionDigits($number);
    }

    public function amountInCents(): int
    {
        return Money::toCents((string) $this->amount);
    }

    /**
     * Only the changed columns are translated, and only into the languages
     * other than the column's own source language.
     */
    public function translatesOnlyChangedColumns(): bool
    {
        return true;
    }

    /**
     * Each text column remembers the language it was written in, so the other
     * languages are translated from it.
     */
    public function usesPerColumnSourceLocale(): bool
    {
        return true;
    }

    /**
     * The product name in the default (Dutch) language, for systems that must
     * not follow whichever language the name was last written in: Stripe,
     * Brevo and the staff order and return lists.
     */
    public function defaultLocaleName(): string
    {
        $name = $this->translated('name', (string) config('maison.default_locale'));

        return $name !== '' ? $name : (string) $this->name;
    }

    /**
     * Called by the translation job after it stored rows. A fresh Dutch name
     * (the source was written in another language) is pushed to Stripe.
     *
     * @param  list<string>  $columns
     */
    public function translationsWritten(string $locale, array $columns): void
    {
        if ($locale !== (string) config('maison.default_locale') || ! in_array('name', $columns, true)) {
            return;
        }

        try {
            app(StripeCatalog::class)->sync($this->fresh() ?? $this);
        } catch (Throwable $exception) {
            Log::error('Stripe catalog sync after translation failed.', [
                'product_id' => $this->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * The long description keeps its `## ` subheadings out of DeepL.
     *
     * @return list<string>
     */
    public function translationMarkdownColumns(): array
    {
        return ['long_description'];
    }

    /**
     * @return array{
     *     id: int,
     *     slug: string,
     *     name: string,
     *     eyebrow: string,
     *     hero_eyebrow: string,
     *     hero_subtitle: string,
     *     description: string,
     *     long_description: string,
     *     long_description_blocks: list<array{type: 'heading'|'paragraph', text: string}>,
     *     status: string,
     *     sort_order: int,
     *     gallery: array<int, string>,
     *     sections: array<int, array<string, mixed>>,
     *     faqs: array<int, array{id: int, question: string, answer: string}>,
     *     amount: string,
     *     price_lock: 'login'|'founding_circle'|'on_request'|null,
     *     currency: string,
     *     expected_delivery_label: string,
     *     edition_total: int|null
     * }
     */
    public function toPageShare(?string $locale = null, ?User $viewer = null): array
    {
        $priceLock = $this->priceLockFor($viewer);
        $longDescription = $this->translated('long_description', $locale);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->translated('name', $locale),
            'eyebrow' => $this->translated('eyebrow', $locale),
            'hero_eyebrow' => $this->translated('hero_eyebrow', $locale),
            'hero_subtitle' => $this->translated('hero_subtitle', $locale),
            'description' => $this->translated('description', $locale),
            'long_description' => $longDescription,
            'long_description_blocks' => LongDescription::blocks($longDescription),
            'status' => ($this->status ?? ProductStatus::Active)->value,
            'sort_order' => $this->sort_order ?? 0,
            'gallery' => $this->resolvedGallery(),
            'sections' => $this->visibleSectionShare($locale),
            'faqs' => $this->publishedFaqShare($locale),
            'amount' => $priceLock === null ? (string) $this->amount : '',
            'price_lock' => $priceLock,
            'currency' => $this->currency,
            'expected_delivery_label' => $this->translated('expected_delivery_label', $locale),
            'edition_total' => $this->edition_total,
            'type' => $this->type->value,
            'bundle_items' => $this->isBundle() ? $this->bundleCompositionShare($locale) : [],
            'addons' => $this->addonShare($viewer),
        ];
    }

    /**
     * What a Set contains, for the product page (read-only).
     *
     * @return list<array{name: string, quantity: int}>
     */
    public function bundleCompositionShare(?string $locale = null): array
    {
        $this->loadMissing(['bundleItems.child', 'bundleItems.variant']);

        return $this->bundleItems
            ->map(function (ProductBundleItem $item) use ($locale): array {
                $name = $item->child?->translated('name', $locale) ?? __('Product');

                if ($item->variant !== null) {
                    $name .= ' · '.$item->variant->label($locale);
                }

                return [
                    'name' => $name,
                    'quantity' => (int) $item->quantity,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Optional extras the visitor may add from this product page.
     *
     * @return list<array{id: int, name: string, amount: string, display_amount: string, price_lock: string|null, variants: list<array{id: int, name: string, amount: string, display_amount: string, in_stock: bool}>, in_stock: bool}>
     */
    public function addonShare(?User $viewer = null): array
    {
        $this->loadMissing(['addonLinks.addon.variants']);

        return $this->addonLinks
            ->map(function (ProductAddonLink $link) use ($viewer): ?array {
                $addon = $link->addon;

                if ($addon === null || ! $addon->isSimple() || ! $addon->isPurchasableBy($viewer)) {
                    return null;
                }

                $priceLock = $addon->priceLockFor($viewer);

                return [
                    'id' => $addon->id,
                    'name' => $addon->translated('name'),
                    'amount' => $priceLock === null ? (string) $addon->amount : '',
                    'display_amount' => $priceLock === null ? Money::format((string) $addon->amount) : '',
                    'price_lock' => $priceLock,
                    'variants' => $priceLock === null ? $addon->variantShare() : [],
                    'in_stock' => $addon->stockOnHand() > 0,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Visible sections in render order, keyed by section key for the frontend.
     *
     * @return list<array<string, mixed>>
     */
    public function visibleSectionShare(?string $locale = null): array
    {
        $this->loadMissing('sections.items');

        return $this->sections
            ->filter(fn (ProductSection $section): bool => $section->is_visible)
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->map(fn (ProductSection $section): array => $section->toPageShare($locale))
            ->values()
            ->all();
    }

    /**
     * @return list<array{id: int, question: string, answer: string}>
     */
    public function publishedFaqShare(?string $locale = null): array
    {
        $this->loadMissing('faqs');

        return $this->faqs
            ->filter(fn (ProductFaq $faq): bool => $faq->is_published)
            ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
            ->map(fn (ProductFaq $faq): array => $faq->toPageShare($locale))
            ->values()
            ->all();
    }

    /**
     * Items of a single section, regardless of its visibility flag.
     *
     * @return list<array<string, mixed>>
     */
    public function sectionItemShare(ProductSectionKey $key, ?string $locale = null): array
    {
        $this->loadMissing('sections.items');

        $section = $this->sections->first(
            fn (ProductSection $section): bool => $section->key === $key,
        );

        return $section?->toPageShare($locale)['items'] ?? [];
    }

    /**
     * Homepage product block: name, intro, cover, status, feature bullets and includes.
     * Feature bullets prefer the Trust section (also the product trust strip); when
     * that is empty they fall back to Specs (`title: body`), then Craft titles.
     *
     * @return array{
     *     name: string,
     *     eyebrow: string,
     *     intro: string,
     *     status: string,
     *     edition_total: int|null,
     *     cover: string|null,
     *     features: list<string>,
     *     includes: list<string>
     * }
     */
    public function toHomeShare(?string $locale = null): array
    {
        $this->loadMissing('sections.items');

        $gallery = $this->resolvedGallery();
        $name = $this->translated('name', $locale);
        $eyebrow = $this->translated('eyebrow', $locale);

        return [
            'name' => $name,
            'eyebrow' => $eyebrow !== '' ? $eyebrow : $name,
            'intro' => $this->translated('description', $locale),
            'status' => ($this->status ?? ProductStatus::Active)->value,
            'edition_total' => $this->edition_total,
            'cover' => $gallery[0] ?? null,
            'features' => $this->homeFeatureShare($locale),
            'includes' => $this->homeItemTitles(ProductSectionKey::Includes, $locale),
        ];
    }

    /**
     * @return list<string>
     */
    private function homeFeatureShare(?string $locale): array
    {
        $trust = $this->homeItemTitles(ProductSectionKey::Trust, $locale);

        if ($trust !== []) {
            return $trust;
        }

        $specs = $this->visibleSectionItems(ProductSectionKey::Specs, $locale)
            ->map(function (array $item): string {
                $title = trim((string) ($item['title'] ?? ''));
                $body = trim((string) ($item['body'] ?? ''));

                if ($title !== '' && $body !== '') {
                    return "{$title}: {$body}";
                }

                return $title !== '' ? $title : $body;
            })
            ->filter(fn (string $value): bool => $value !== '')
            ->values()
            ->all();

        if ($specs !== []) {
            return $specs;
        }

        return $this->homeItemTitles(ProductSectionKey::Craft, $locale);
    }

    /**
     * @return list<string>
     */
    private function homeItemTitles(ProductSectionKey $key, ?string $locale): array
    {
        return $this->visibleSectionItems($key, $locale)
            ->map(fn (array $item): string => trim((string) ($item['title'] ?? '')))
            ->filter(fn (string $value): bool => $value !== '')
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function visibleSectionItems(ProductSectionKey $key, ?string $locale)
    {
        $section = $this->sections->first(
            fn (ProductSection $section): bool => $section->key === $key && $section->is_visible,
        );

        if ($section === null) {
            return collect();
        }

        return collect($section->toPageShare($locale)['items'] ?? []);
    }

    /**
     * @return array{id: int, slug: string, name: string, status: string, hero_subtitle: string, cover_asset: string|null, amount: string, display_amount: string, price_lock: string|null, currency: string, type: string}
     */
    public function toCardShare(?User $viewer = null): array
    {
        $gallery = $this->resolvedGallery();
        $priceLock = $this->priceLockFor($viewer);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->translated('name'),
            'status' => ($this->status ?? ProductStatus::Active)->value,
            'hero_subtitle' => $this->translated('hero_subtitle'),
            'cover_asset' => $gallery[0] ?? null,
            'amount' => $priceLock === null ? (string) $this->amount : '',
            'display_amount' => $priceLock === null ? Money::format((string) $this->amount) : '',
            'price_lock' => $priceLock,
            'currency' => $this->currency,
            'type' => $this->type->value,
        ];
    }

    /**
     * Public URL for the product Open Graph image, or null when neither an
     * explicit OG file nor a gallery cover exists. MaisonSeo applies the house
     * default image when this returns null.
     */
    public function resolvedOgImageUrl(): ?string
    {
        $path = filled($this->og_image)
            ? (string) $this->og_image
            : (string) (($this->gallery ?? [])[0] ?? '');

        if ($path === '') {
            return null;
        }

        $url = self::resolveDisplayMediaUrl($path);

        return $url !== '' ? $url : null;
    }

    /**
     * Resolve gallery items to either imagery asset keys or public URLs.
     *
     * @return list<string>
     */
    public function resolvedGallery(): array
    {
        return array_values(array_map(
            fn (mixed $item): string => self::resolveMediaUrl(is_string($item) ? $item : ''),
            $this->gallery ?? [],
        ));
    }

    public static function resolveMediaUrl(string $item): string
    {
        if ($item === '') {
            return $item;
        }

        if (str_starts_with($item, 'http://') || str_starts_with($item, 'https://') || str_starts_with($item, '/')) {
            return $item;
        }

        if (str_contains($item, '/')) {
            return Storage::disk('public')->url($item);
        }

        return $item;
    }

    /**
     * Browser-ready URL for admin previews and uploaded-file components.
     * Asset keys from the imagery manifest resolve to `/images/...` paths.
     */
    public static function resolveDisplayMediaUrl(string $item): string
    {
        if ($item === '') {
            return $item;
        }

        if (str_starts_with($item, 'http://') || str_starts_with($item, 'https://') || str_starts_with($item, '/')) {
            return $item;
        }

        if (str_contains($item, '/')) {
            return Storage::disk('public')->url($item);
        }

        return Imagery::assetUrl($item) ?? $item;
    }

    /**
     * Shared checkout display for Inertia. Defaults to the founding SKU
     * (global storefront CTAs); pass a specific product for per-product
     * checkout contexts such as the products catalog detail page. Without a
     * viewer the price is what a guest may see.
     *
     * @return array{enabled: bool, purchasable: bool, productId: int|null, currency: string, amount: string, displayAmount: string, priceLock: string|null, productName: string, deliveryLabel: string|null, productType: string}
     */
    public static function checkoutShare(?self $product = null, ?User $viewer = null): array
    {
        $product ??= static::founding();
        $priceLock = $product?->priceLockFor($viewer);
        $amount = $product?->amount;
        $deliveryLabel = $product !== null
            ? ($product->translated('expected_delivery_label')
                ?: CommerceSetting::current()->translated('default_expected_delivery_label'))
            : CommerceSetting::current()->translated('default_expected_delivery_label');
        $deliveryLabel = is_string($deliveryLabel) && $deliveryLabel !== ''
            ? __($deliveryLabel)
            : $deliveryLabel;

        if ($amount === null) {
            return [
                'enabled' => StorefrontGates::purchasesEnabled(),
                'purchasable' => $product?->isOnSale() ?? false,
                'productId' => $product?->id,
                'productSlug' => $product?->slug,
                'currency' => 'eur',
                'amount' => '',
                'displayAmount' => '',
                'priceLock' => $priceLock,
                'productName' => '',
                'deliveryLabel' => $deliveryLabel,
                'productType' => $product?->type?->value ?? ProductType::LimitedEdition->value,
                'sku' => null,
                'variants' => [],
            ];
        }

        return [
            'enabled' => StorefrontGates::purchasesEnabled(),
            'purchasable' => $product->isOnSale(),
            'productId' => $product->id,
            'productSlug' => $product->slug,
            'currency' => $product->currency,
            'amount' => $priceLock === null ? (string) $amount : '',
            'displayAmount' => $priceLock === null ? Money::format((string) $amount) : '',
            'priceLock' => $priceLock,
            'productName' => $product->translated('name'),
            'deliveryLabel' => $deliveryLabel,
            'productType' => $product->type->value,
            'sku' => $product->sku,
            'variants' => $priceLock === null ? $product->variantShare() : [],
        ];
    }
}
