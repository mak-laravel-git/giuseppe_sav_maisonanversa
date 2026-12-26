<?php

namespace App\Support;

use App\Contracts\BagOwner;
use App\Enums\ProductStatus;
use App\Models\CartGift;
use App\Models\CartItem;
use App\Models\CommerceSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Checkout\CartAvailability;
use App\Services\Checkout\CartHolds;

/**
 * The bag's props, for the panel and the checkout page. Prices are always today's
 * price and a line the member cannot see the price of carries none, so a locked
 * price never leaks here.
 */
class CartPresenter
{
    /** Most "complete the ritual" suggestions the bag offers. */
    public const RITUAL_LIMIT = 2;

    public function __construct(
        private CartAvailability $availability,
        private CartHolds $holds,
    ) {}

    /**
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     total: string,
     *     display_total: string,
     *     vat: array{rate: string, amount: string, display_amount: string},
     *     can_checkout: bool,
     *     purchases_enabled: bool,
     *     shipping_included: bool,
     *     gift: array{is_gift: bool, message: string, max_length: int},
     *     ritual: list<array<string, mixed>>,
     *     notices: list<string>
     * }
     */
    public function for(BagOwner $owner): array
    {
        $user = $owner->asUser();
        $lapsed = $this->holds->dropLapsed($owner);

        $cartItems = $owner->cartItems()->with(['product.bundleItems.child', 'product.bundleItems.variant', 'editionPiece', 'variant'])->get();
        $priceNotices = $this->priceChanges($cartItems, $user);

        $lines = $cartItems->map(fn (CartItem $item): array => $this->line($item, $owner))->values();

        $payable = $cartItems->filter(fn (CartItem $item): bool => $this->problem($item, $owner) === null);
        $payableCents = $payable->sum(fn (CartItem $item): int => $item->unitAmountInCents() * $item->quantity);

        $vatRate = Vat::currentRate();
        $vatCents = $payable->sum(fn (CartItem $item): int => Vat::includedInCents($item->unitAmountInCents() * $item->quantity, $vatRate));

        $total = number_format($payableCents / 100, 2, '.', '');
        $vatAmount = number_format($vatCents / 100, 2, '.', '');
        $gift = $owner->cartGift;

        return [
            'lines' => $lines->all(),
            'total' => $total,
            'display_total' => Money::format($total),
            'vat' => [
                'rate' => $vatRate,
                'amount' => $vatAmount,
                'display_amount' => Money::format($vatAmount),
            ],
            'can_checkout' => $lines->isNotEmpty()
                && $lines->every(fn (array $line): bool => $line['problem'] === null)
                && StorefrontGates::purchasesEnabled(),
            'purchases_enabled' => StorefrontGates::purchasesEnabled(),
            'shipping_included' => (bool) CommerceSetting::current()->shipping_eu_included,
            'gift' => [
                'is_gift' => (bool) $gift?->is_gift,
                'message' => (string) ($gift?->message ?? ''),
                'max_length' => CartGift::MESSAGE_MAX_LENGTH,
            ],
            'ritual' => $this->ritual($cartItems->map(fn (CartItem $item): Product => $item->product), $cartItems, $owner),
            'notices' => [
                ...array_map(
                    fn (string $label): string => __(':number is no longer held for you and was removed from your bag.', ['number' => $label]),
                    $lapsed,
                ),
                ...$priceNotices,
            ],
        ];
    }

    /**
     * The bag of a visitor who has not put anything in one yet.
     *
     * @return array<string, mixed>
     */
    public function empty(): array
    {
        $vatRate = Vat::currentRate();

        return [
            'lines' => [],
            'total' => '0.00',
            'display_total' => Money::format('0.00'),
            'vat' => ['rate' => $vatRate, 'amount' => '0.00', 'display_amount' => Money::format('0.00')],
            'can_checkout' => false,
            'purchases_enabled' => StorefrontGates::purchasesEnabled(),
            'shipping_included' => (bool) CommerceSetting::current()->shipping_eu_included,
            'gift' => ['is_gift' => false, 'message' => '', 'max_length' => CartGift::MESSAGE_MAX_LENGTH],
            'ritual' => [],
            'notices' => [],
        ];
    }

    /**
     * Says so once when a product costs something else than when it went in the
     * bag, then remembers the new price. A price the member may not see is never
     * mentioned.
     *
     * @param  iterable<int, CartItem>  $cartItems
     * @return list<string>
     */
    private function priceChanges(iterable $cartItems, ?User $user): array
    {
        $notices = [];

        foreach ($cartItems as $item) {
            $product = $item->product;
            $current = $item->unitAmount();
            $seen = $item->seen_unit_amount;

            if ($product->priceLockFor($user) !== null || $seen === $current) {
                continue;
            }

            if ($seen !== null) {
                $notices[] = __('The price of :product changed from :old to :new.', [
                    'product' => $product->translated('name'),
                    'old' => '€ '.Money::format((string) $seen),
                    'new' => '€ '.Money::format($current),
                ]);
            }

            $item->forceFill(['seen_unit_amount' => $current])->saveQuietly();
        }

        return $notices;
    }

    /**
     * @return array<string, mixed>
     */
    private function line(CartItem $item, BagOwner $owner): array
    {
        $product = $item->product;
        $priceLock = $product->priceLockFor($owner->asUser());
        $lineCents = $item->unitAmountInCents() * $item->quantity;
        $lineAmount = number_format($lineCents / 100, 2, '.', '');
        $edition = $this->pickedEdition($item, $owner);

        return [
            'id' => $item->id,
            'quantity' => $item->quantity,
            'max_quantity' => $this->availability->maxQuantity($product, $item->variant),
            'limit_message' => $this->availability->limitMessage($product, $item->quantity, $item->variant),
            'is_limited' => $product->isLimitedEdition(),
            'problem' => $this->problem($item, $owner),
            'edition' => $edition,
            'edition_lost' => $item->edition_piece_id !== null && $edition === null,
            'hold_expires_at' => $edition !== null ? $item->editionPiece?->reserved_until?->toIso8601String() : null,
            'subtitle' => $this->subtitle($product, $edition, $item->variant),
            'bundle_items' => $product->isBundle() ? $product->bundleCompositionShare() : [],
            'sku' => CatalogSku::forLine(
                $product,
                $item->variant,
                $item->editionPiece?->sequenceNumber(),
            ),
            'variant' => $item->variant !== null
                ? [
                    'id' => $item->variant->id,
                    'name' => $item->variant->label(),
                    'sku' => $item->variant->sku,
                ]
                : null,
            'price_lock' => $priceLock,
            'unit_amount' => $priceLock === null ? $item->unitAmount() : '',
            'display_unit_amount' => $priceLock === null ? Money::format($item->unitAmount()) : '',
            'display_line_amount' => $priceLock === null ? Money::format($lineAmount) : '',
            'product' => [
                'id' => $product->id,
                'slug' => $product->slug,
                'name' => $product->translated('name'),
                'cover_asset' => $item->variant?->imageUrl() ?? $product->resolvedGallery()[0] ?? null,
                'type' => $product->type->value,
            ],
        ];
    }

    /**
     * The small line under a product's name: its edition, the chosen number and the
     * chosen option.
     *
     * @param  array{piece_id: int, label: string, number: string}|null  $edition
     */
    private function subtitle(Product $product, ?array $edition, ?ProductVariant $variant = null): string
    {
        $eyebrow = trim((string) ($product->translated('hero_eyebrow') ?: $product->translated('eyebrow')));
        $parts = array_filter([$eyebrow, $edition['number'] ?? null, $variant?->label()], fn (?string $part): bool => filled($part));

        if ($product->isBundle()) {
            $count = $product->bundleItems->count();
            $parts[] = $count > 0
                ? trans_choice(':count product in set|:count products in set', $count, ['count' => $count])
                : __('Set');
        }

        return implode(' · ', $parts);
    }

    /**
     * The number the member picked, while they can still have it. A number that
     * was taken or let go in the meantime is no longer shown as chosen.
     *
     * @return array{piece_id: int, label: string, number: string}|null
     */
    private function pickedEdition(CartItem $item, BagOwner $owner): ?array
    {
        $piece = $item->editionPiece;

        if ($piece === null || ! $this->availability->pieceIsChoosable($owner, $item->product, $piece->id)) {
            return null;
        }

        return [
            'piece_id' => $piece->id,
            'label' => (string) $piece->edition_number,
            'number' => $this->holds->numberLabel($item, (string) $piece->edition_number),
        ];
    }

    private function problem(CartItem $item, BagOwner $owner): ?string
    {
        return $this->availability->problem($item->product, $item->quantity, $owner, $item->variant);
    }

    /**
     * "Complete the ritual": the products the bag's items point at, up to two.
     * Something on sale is offered to add; something coming soon to be told about.
     * What is already in the bag, hidden or not sellable stays out.
     *
     * @param  iterable<int, Product>  $inBag
     * @param  iterable<int, CartItem>  $cartItems
     * @return list<array<string, mixed>>
     */
    private function ritual(iterable $inBag, iterable $cartItems, BagOwner $owner): array
    {
        $user = $owner->asUser();
        $bagIds = collect($cartItems)->pluck('product_id')->all();

        $candidateIds = collect($inBag)
            ->flatMap(fn (Product $product): array => $product->ritual_product_ids ?? [])
            ->map(fn (mixed $id): int => (int) $id)
            ->reject(fn (int $id): bool => in_array($id, $bagIds, true))
            ->unique()
            ->values();

        if ($candidateIds->isEmpty()) {
            return [];
        }

        $products = Product::query()->whereKey($candidateIds)->get()->keyBy('id');

        return $candidateIds
            ->map(fn (int $id): ?Product => $products->get($id))
            ->filter()
            ->filter(fn (Product $product): bool => $product->isVisibleTo($user))
            ->map(fn (Product $product): ?array => $this->suggestion($product, $owner))
            ->filter()
            ->take(self::RITUAL_LIMIT)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function suggestion(Product $product, BagOwner $owner): ?array
    {
        $user = $owner->asUser();
        $status = $product->status ?? ProductStatus::Active;
        $comingSoon = $status === ProductStatus::ComingSoon && $product->acceptsNotifyRequestsFrom($user);

        $needsChoice = $product->hasVariants();

        if (! $comingSoon) {
            $unavailable = $needsChoice
                ? ($product->stockOnHand() < 1 || ! $product->isPurchasableBy($user))
                : $this->availability->problem($product, 1, $owner) !== null;

            if ($unavailable) {
                return null;
            }
        }

        $priceLock = $product->priceLockFor($user);

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => $product->translated('name'),
            'cover_asset' => $product->resolvedGallery()[0] ?? null,
            'kind' => $comingSoon ? 'coming_soon' : 'available',
            'needs_choice' => $needsChoice,
            'type' => $product->type->value,
            'display_amount' => $priceLock === null ? Money::format((string) $product->amount) : '',
            'checkout' => Product::checkoutShare($product, $user),
        ];
    }
}
