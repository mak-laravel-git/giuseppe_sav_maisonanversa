import { Link, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AddToCartButton } from '@/components/maison/product/add-to-cart-button';
import { ProductGallery } from '@/components/maison/product/product-gallery';
import { ProductLongDescription } from '@/components/maison/product/product-long-description';
import { ProductNotifyForm } from '@/components/maison/product/product-notify-form';
import { SectionIcon } from '@/components/maison/product/section-icon';
import type { OrderProductContext } from '@/components/maison/shell/shell-actions';
import { useShellActions } from '@/components/maison/shell/shell-actions';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { Section, Wrap } from '@/components/maison/ui/section';
import type { BagAddonSelection } from '@/hooks/use-add-to-bag';
import { useCheckoutDisplay } from '@/hooks/use-checkout-display';
import { useLocale } from '@/hooks/use-locale';
import { usePurchasesPaused } from '@/hooks/use-purchases-paused';
import { FOUNDING_PRODUCT_SLUG, maisonUrl } from '@/lib/maison-navigation';
import { priceLockLabel } from '@/lib/price-lock';
import type { Edition } from '@/types/edition';
import type { ProductPageData } from '@/types/product';
import { productSectionItems } from '@/types/product';

export function ProductDetail({
    edition,
    product,
    checkout,
    acceptsNotifyRequests = false,
}: {
    edition: Edition;
    product: ProductPageData;
    /** Per-product checkout context; omitted falls back to the founding SKU. */
    checkout?: OrderProductContext;
    /** Coming soon: offer "notify me" instead of the Heritage Letter. */
    acceptsNotifyRequests?: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { auth, foundingRegister } = usePage().props;
    const { openPurchase, openNewsletter, openAuth } = useShellActions();
    const purchasesPaused = usePurchasesPaused();
    const isFoundingProduct = product.slug === FOUNDING_PRODUCT_SLUG;
    const { priceLabel, priceLock, deliveryLabel } =
        useCheckoutDisplay(checkout);
    const isSoldOut = edition.soldOut || product.status === 'archived';
    const isComingSoon = product.status === 'coming_soon';
    // The founding racket quotes the same count as the register and the homepage.
    const numbersAvailable = isFoundingProduct
        ? foundingRegister.remaining_count
        : edition.available;
    const canReserve = !isSoldOut && !isComingSoon && priceLock === null;
    const productType = checkout?.productType ?? 'limited_edition';
    const isLimitedEdition = productType === 'limited_edition';
    const availabilityLabel = isComingSoon
        ? t('Coming soon')
        : isSoldOut
          ? t('Sold out')
          : t('Available');
    // On sale, but this visitor may not see the price yet.
    const lockedOnSale = !isSoldOut && !isComingSoon ? priceLock : null;
    const specs = productSectionItems(product.sections, 'specs');
    const guarantees = productSectionItems(product.sections, 'guarantees');
    const bundleItems = product.bundle_items ?? [];
    const availableAddons = (product.addons ?? []).filter(
        (addon) => addon.in_stock && addon.price_lock === null,
    );
    const [variantId, setVariantId] = useState<number | null>(null);
    const variantPhoto =
        checkout?.variants?.find((variant) => variant.id === variantId)
            ?.image_url ?? null;
    const [selectedAddonIds, setSelectedAddonIds] = useState<number[]>([]);
    const [addonVariants, setAddonVariants] = useState<
        Record<number, number | null>
    >({});

    const selectedAddons: BagAddonSelection[] = useMemo(() => {
        return availableAddons
            .filter((addon) => selectedAddonIds.includes(addon.id))
            .map((addon) => {
                const variantId = addonVariants[addon.id] ?? null;
                const variant = addon.variants.find(
                    (item) => item.id === variantId,
                );

                return {
                    productId: addon.id,
                    name: addon.name,
                    amount: variant?.amount ?? addon.amount,
                    ...(variantId ? { variantId } : {}),
                };
            });
    }, [availableAddons, selectedAddonIds, addonVariants]);

    // Buying directly takes one product as it is. A set, a product with options
    // and ticked add-ons all have to go through the bag. Staff cannot order at all.
    const canBuyDirectly =
        !auth?.user?.is_admin &&
        productType !== 'bundle' &&
        (checkout?.variants ?? []).length === 0 &&
        selectedAddons.length === 0;

    const addonsNeedOption = selectedAddons.some((addon) => {
        const source = availableAddons.find(
            (item) => item.id === addon.productId,
        );

        return (
            source !== undefined &&
            source.variants.length > 0 &&
            addon.variantId === undefined
        );
    });

    return (
        <Section tone="cream" className="py-18">
            <Wrap>
                <div className="grid items-start gap-12 lg:grid-cols-2 lg:gap-20">
                    <ProductGallery
                        gallery={product.gallery}
                        productName={product.name}
                        featured={variantPhoto}
                        numbered={isLimitedEdition}
                    />

                    <div>
                        {product.eyebrow ? (
                            <span className="mb-3 block font-sans text-[9px] tracking-[0.28em] text-gold uppercase">
                                {product.eyebrow}
                            </span>
                        ) : null}
                        <p className="mb-1.5 font-serif text-[clamp(28px,3.5vw,48px)] leading-[1.1] font-medium [&_em]:text-gold [&_em]:italic">
                            {product.name}
                        </p>
                        {priceLock === 'no_price' ? null : priceLock ? (
                            <p className="mb-2 font-serif text-[24px] leading-tight font-light text-choc">
                                {priceLockLabel(t, priceLock)}
                            </p>
                        ) : (
                            <div className="mb-1 font-serif text-[40px] leading-none font-light text-choc lining-nums">
                                {priceLabel}
                            </div>
                        )}
                        <div className="mb-7 flex items-center gap-3">
                            <span
                                aria-hidden="true"
                                className="size-1.5 shrink-0 rounded-full bg-gold"
                            />
                            <p className="font-sans text-[9px] tracking-[0.2em] text-stone uppercase">
                                {isLimitedEdition
                                    ? `${numbersAvailable} ${t('Numbers still')} ${t('available')}`
                                    : availabilityLabel}
                                {deliveryLabel ? <> · {deliveryLabel}</> : null}
                            </p>
                        </div>
                        {product.description ||
                        product.long_description_blocks.length > 0 ? (
                            <div className="mb-7 border-b border-gold/20 pb-7">
                                {product.description ? (
                                    <p className="text-[15px] leading-[1.85] text-choc3">
                                        {product.description}
                                    </p>
                                ) : null}
                                <ProductLongDescription
                                    blocks={product.long_description_blocks}
                                />
                            </div>
                        ) : null}

                        {bundleItems.length > 0 ? (
                            <div className="mb-7 border-b border-gold/20 pb-7">
                                <p className="mb-3 font-sans text-[9px] tracking-[0.2em] text-stone uppercase">
                                    {t('This set includes')}
                                </p>
                                <ul className="space-y-2">
                                    {bundleItems.map((item, index) => (
                                        <li
                                            key={`${item.name}-${index}`}
                                            className="flex justify-between gap-4 font-sans text-[13px] text-choc3"
                                        >
                                            <span>{item.name}</span>
                                            <span className="tabular-nums text-stone">
                                                × {item.quantity}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : null}

                        {availableAddons.length > 0 && canReserve ? (
                            <div className="mb-7 border-b border-gold/20 pb-7">
                                <p className="mb-3 font-sans text-[9px] tracking-[0.2em] text-stone uppercase">
                                    {t('Optional add-ons')}
                                </p>
                                <ul className="space-y-4">
                                    {availableAddons.map((addon) => {
                                        const checked =
                                            selectedAddonIds.includes(addon.id);

                                        return (
                                            <li key={addon.id}>
                                                <label className="flex cursor-pointer items-start gap-3">
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1"
                                                        checked={checked}
                                                        onChange={(event) => {
                                                            setSelectedAddonIds(
                                                                (current) =>
                                                                    event.target
                                                                        .checked
                                                                        ? [
                                                                              ...current,
                                                                              addon.id,
                                                                          ]
                                                                        : current.filter(
                                                                              (
                                                                                  id,
                                                                              ) =>
                                                                                  id !==
                                                                                  addon.id,
                                                                          ),
                                                            );
                                                        }}
                                                    />
                                                    <span className="flex-1">
                                                        <span className="block font-sans text-[13px] text-choc">
                                                            {addon.name}
                                                        </span>
                                                        <span className="font-sans text-[12px] text-stone">
                                                            €{' '}
                                                            {
                                                                addon.display_amount
                                                            }
                                                        </span>
                                                    </span>
                                                </label>
                                                {checked &&
                                                addon.variants.length > 0 ? (
                                                    <select
                                                        className="mt-2 ml-7 w-[calc(100%-1.75rem)] border border-gold/30 bg-transparent px-3 py-2 font-sans text-[13px] text-choc"
                                                        value={
                                                            addonVariants[
                                                                addon.id
                                                            ] ?? ''
                                                        }
                                                        onChange={(event) =>
                                                            setAddonVariants(
                                                                (current) => ({
                                                                    ...current,
                                                                    [addon.id]:
                                                                        event
                                                                            .target
                                                                            .value ===
                                                                        ''
                                                                            ? null
                                                                            : Number(
                                                                                  event
                                                                                      .target
                                                                                      .value,
                                                                              ),
                                                                }),
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            {t(
                                                                'Choose an option',
                                                            )}
                                                        </option>
                                                        {addon.variants.map(
                                                            (variant) => (
                                                                <option
                                                                    key={
                                                                        variant.id
                                                                    }
                                                                    value={
                                                                        variant.id
                                                                    }
                                                                    disabled={
                                                                        !variant.in_stock
                                                                    }
                                                                >
                                                                    {
                                                                        variant.name
                                                                    }{' '}
                                                                    · €{' '}
                                                                    {
                                                                        variant.display_amount
                                                                    }
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                ) : null}
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ) : null}

                        {specs.length > 0 ? (
                            <div className="mb-8 flex flex-col">
                                {specs.map((spec) => (
                                    <div
                                        key={spec.id}
                                        className="flex items-baseline justify-between gap-4 border-b border-gold/12 py-3"
                                    >
                                        <span className="font-sans text-[9px] tracking-[0.22em] text-stone uppercase">
                                            {spec.title}
                                        </span>
                                        <span className="text-right font-serif text-[15px] font-medium text-choc">
                                            {spec.body}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        ) : null}

                        {isFoundingProduct && canReserve ? (
                            <div className="mb-6 border border-gold/30 p-4">
                                <p className="font-sans text-[9px] tracking-[0.22em] text-gold uppercase">
                                    {t('Your place in the Register')}
                                </p>
                                <p className="mt-2 text-sm leading-relaxed text-choc3">
                                    {t(
                                        'Every owner of Heritage Nº 001 is inscribed. You choose your own number when you put the racket in your bag.',
                                    )}
                                </p>
                                <p className="mt-3 font-serif text-lg text-choc">
                                    {t(
                                        '{{count}} of {{total}} places remaining',
                                        {
                                            count: foundingRegister.remaining_count,
                                            total: foundingRegister.places_total,
                                        },
                                    )}
                                </p>
                                <Link
                                    href={`/${locale}/founding-circle/register`}
                                    className="mt-3 inline-flex font-sans text-[10px] tracking-[0.16em] text-gold uppercase"
                                >
                                    {t('View the Register')}
                                </Link>
                            </div>
                        ) : null}

                        {canReserve ? (
                            <>
                                {canBuyDirectly ? (
                                    <MaisonButton
                                        variant="filled"
                                        block
                                        disabled={purchasesPaused}
                                        onClick={() => openPurchase(checkout)}
                                        className="mb-3"
                                    >
                                        {isLimitedEdition
                                            ? `${t('Reserve Your Number —')} ${priceLabel}`
                                            : `${t('Order now')} — ${priceLabel}`}
                                    </MaisonButton>
                                ) : null}
                                {purchasesPaused ? (
                                    <p className="mb-3 text-center font-sans text-[10px] tracking-[0.12em] text-choc3">
                                        {t(
                                            'Reservations are temporarily paused.',
                                        )}
                                    </p>
                                ) : (
                                    <AddToCartButton
                                        primary={!canBuyDirectly}
                                        checkout={checkout}
                                        addons={selectedAddons}
                                        variantId={variantId}
                                        onVariantChange={setVariantId}
                                        blockedReason={
                                            addonsNeedOption
                                                ? t(
                                                      'Please choose an option for each selected add-on.',
                                                  )
                                                : null
                                        }
                                    />
                                )}
                            </>
                        ) : lockedOnSale === 'login' ? (
                            <MaisonButton
                                variant="filled"
                                block
                                onClick={() => openAuth('login')}
                                className="mb-3"
                            >
                                {t('Log in to see the price')}
                            </MaisonButton>
                        ) : lockedOnSale === 'on_request' ? (
                            <Link
                                href={maisonUrl('contact', locale)}
                                className="mb-3 block border border-choc px-6 py-3.5 text-center font-sans text-[10px] tracking-[0.2em] text-choc uppercase"
                            >
                                {t('Contact us')}
                            </Link>
                        ) : acceptsNotifyRequests ? (
                            <ProductNotifyForm
                                key={product.slug}
                                slug={product.slug}
                            />
                        ) : (
                            <MaisonButton
                                variant="filled"
                                block
                                onClick={openNewsletter}
                                className="mb-3"
                            >
                                {t('Sign up for the Heritage Letter')}
                            </MaisonButton>
                        )}
                        {(canReserve ||
                            lockedOnSale === 'login' ||
                            lockedOnSale === 'on_request') && (
                            <MaisonButton
                                variant="outlineChoc"
                                block
                                onClick={openNewsletter}
                            >
                                {t('Sign up for the Heritage Letter')}
                            </MaisonButton>
                        )}

                        {guarantees.length > 0 ? (
                            <div className="mt-6 grid grid-cols-1 gap-4 border-t border-gold/15 pt-6 sm:grid-cols-3">
                                {guarantees.map((item) => (
                                    <div key={item.id} className="text-center">
                                        <div className="mb-1.5 text-lg text-gold2">
                                            <SectionIcon icon={item.icon} />
                                        </div>
                                        <div className="font-sans text-[9px] leading-[1.5] tracking-[0.15em] text-stone uppercase">
                                            {item.title}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : null}
                    </div>
                </div>
            </Wrap>
        </Section>
    );
}
