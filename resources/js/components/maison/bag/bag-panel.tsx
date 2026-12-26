import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    destroy as cartDestroy,
    index as cartIndex,
    update as cartUpdate,
} from '@/actions/App/Http/Controllers/Maison/CartController';
import { BagGift } from '@/components/maison/bag/bag-gift';
import { BagRitual } from '@/components/maison/bag/bag-ritual';
import { BagSetItems } from '@/components/maison/bag/bag-set-items';
import { HoldCountdown } from '@/components/maison/bag/hold-countdown';
import { MaisonLink } from '@/components/maison/maison-link';
import { ProductCover } from '@/components/maison/product/product-catalog-card';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetTitle,
} from '@/components/ui/sheet';
import { toNumber, useAnalytics } from '@/hooks/use-analytics';
import { useLocale } from '@/hooks/use-locale';
import { foundingProductUrl, maisonUrl } from '@/lib/maison-navigation';
import { priceLockLabel } from '@/lib/price-lock';
import type { BagTexts, CartLine, CartPageData } from '@/types/cart';

/**
 * The shopping bag, as a panel that slides in from the right over a darkened
 * page. It closes with the cross, a click outside or Esc. Everything it shows
 * comes from the shared `bag` prop, so it is right on every page.
 */
export function BagPanel({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { t } = useTranslation();
    const { bag, bagTexts } = usePage().props;

    if (!bag) {
        return null;
    }

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side="right"
                overlayClassName="z-[9500]"
                className="z-[9500] w-full gap-0 border-l border-gold/25 bg-cream p-0 text-choc sm:w-[440px] sm:max-w-[440px]"
            >
                <div className="px-6 pt-6 pb-4">
                    <p className="font-sans text-[10px] tracking-[0.22em] text-gold uppercase">
                        Maison Anversa
                    </p>
                    <SheetTitle className="mt-1 font-serif text-2xl font-normal text-choc">
                        {bagTexts.title}
                    </SheetTitle>
                    <SheetDescription className="sr-only">
                        {t('The products in your bag.')}
                    </SheetDescription>
                </div>

                <BagBody bag={bag} texts={bagTexts} onClose={() => onOpenChange(false)} />
            </SheetContent>
        </Sheet>
    );
}

function BagBody({
    bag,
    texts,
    onClose,
}: {
    bag: CartPageData;
    texts: BagTexts;
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const track = useAnalytics();
    const [errors, setErrors] = useState<Record<number, string>>({});

    function setQuantity(line: CartLine, quantity: number): void {
        setErrors((current) => ({ ...current, [line.id]: '' }));

        router.patch(
            cartUpdate.url({ locale, cartItem: line.id }),
            { quantity },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (found) =>
                    setErrors((current) => ({
                        ...current,
                        [line.id]: found.quantity ?? '',
                    })),
            },
        );
    }

    function remove(line: CartLine): void {
        router.delete(cartDestroy.url({ locale, cartItem: line.id }), {
            preserveScroll: true,
            preserveState: true,
        });
    }

    function checkout(): void {
        track('begin_checkout', {
            currency: 'EUR',
            value: toNumber(bag.total),
            items: bag.lines.map((line) => ({
                item_id: String(line.product.id),
                item_name: line.product.name,
                price: toNumber(line.unit_amount),
                quantity: line.quantity,
            })),
        });

        onClose();
        router.visit(cartIndex.url(locale));
    }

    if (bag.lines.length === 0) {
        return (
            <div className="flex flex-1 flex-col px-6">
                {bag.notices.map((notice) => (
                    <p
                        key={notice}
                        role="status"
                        className="mb-4 bg-gold/10 px-3 py-2 text-[12px] text-choc"
                    >
                        {notice}
                    </p>
                ))}
                <div className="mt-10 text-center">
                    <p className="mb-6 font-serif text-xl text-choc">
                        {texts.empty_message}
                    </p>
                    <MaisonLink
                        href={foundingProductUrl(locale)}
                        onClick={onClose}
                        className="font-sans text-[10px] tracking-[0.18em] text-gold uppercase underline underline-offset-4 hover:text-choc"
                    >
                        {texts.empty_link_label}
                    </MaisonLink>
                </div>
            </div>
        );
    }

    return (
        <>
            <div className="flex-1 overflow-y-auto px-6">
                {bag.notices.map((notice) => (
                    <p
                        key={notice}
                        role="status"
                        className="mb-4 bg-gold/10 px-3 py-2 text-[12px] text-choc"
                    >
                        {notice}
                    </p>
                ))}

                <ul className="divide-y divide-gold/20 border-y border-gold/20">
                    {bag.lines.map((line) => (
                        <BagLineRow
                            key={line.id}
                            line={line}
                            error={errors[line.id] ?? ''}
                            onQuantity={(quantity) =>
                                setQuantity(line, quantity)
                            }
                            onRemove={() => remove(line)}
                            onNavigate={onClose}
                        />
                    ))}
                </ul>

                <BagGift gift={bag.gift} texts={texts} />
                <BagRitual suggestions={bag.ritual} heading={texts.ritual_heading} />
            </div>

            <div className="border-t border-gold/25 bg-cream2/60 px-6 py-5">
                <dl className="flex flex-col gap-1 font-sans text-[11px] text-choc3">
                    <div className="flex justify-between">
                        <dt>{t('Subtotal')}</dt>
                        <dd>€ {bag.display_total}</dd>
                    </div>
                    {bag.shipping_included ? (
                        <div className="flex justify-between">
                            <dt>{texts.shipping_line}</dt>
                            <dd>{t('Included')}</dd>
                        </div>
                    ) : null}
                </dl>

                <div className="mt-3 flex items-end justify-between">
                    <div>
                        <p className="font-serif text-lg text-choc">
                            {t('Total')}
                        </p>
                        <p className="font-sans text-[10px] text-choc3">
                            {t('Incl. VAT')}
                        </p>
                    </div>
                    <p className="font-serif text-2xl text-choc">
                        € {bag.display_total}
                    </p>
                </div>

                <MaisonButton
                    type="button"
                    variant="choc"
                    block
                    disabled={!bag.can_checkout}
                    onClick={checkout}
                    className="mt-4"
                >
                    {texts.checkout_label}
                </MaisonButton>

                <button
                    type="button"
                    onClick={onClose}
                    className="mt-3 block w-full text-center font-sans text-[10px] tracking-[0.18em] text-choc3 uppercase underline underline-offset-4 hover:text-gold"
                >
                    {texts.continue_label}
                </button>

                <p className="mt-3 text-center font-sans text-[10px] text-choc3">
                    {texts.payment_line}
                </p>
            </div>
        </>
    );
}

function BagLineRow({
    line,
    error,
    onQuantity,
    onRemove,
    onNavigate,
}: {
    line: CartLine;
    error: string;
    onQuantity: (quantity: number) => void;
    onRemove: () => void;
    onNavigate: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const message = line.problem ?? error;

    return (
        <li className="flex gap-4 py-5">
            <div className="relative aspect-square w-20 shrink-0 self-start overflow-hidden bg-cream2">
                <ProductCover
                    src={line.product.cover_asset}
                    alt={line.product.name}
                />
            </div>

            <div className="min-w-0 flex-1">
                <div className="flex items-start justify-between gap-3">
                    <MaisonLink
                        href={`${maisonUrl('products', locale)}/${line.product.slug}`}
                        onClick={onNavigate}
                        className="font-serif text-[15px] leading-snug text-choc hover:text-gold"
                    >
                        {line.product.name}
                    </MaisonLink>
                    <p className="shrink-0 font-serif text-[15px] text-choc">
                        {line.price_lock === null
                            ? `€ ${line.display_line_amount}`
                            : priceLockLabel(t, line.price_lock)}
                    </p>
                </div>

                {line.subtitle ? (
                    <p className="mt-0.5 font-sans text-[10px] tracking-[0.14em] text-stone uppercase">
                        {line.subtitle}
                    </p>
                ) : null}

                <BagSetItems items={line.bundle_items} />

                {line.edition && line.hold_expires_at ? (
                    <HoldCountdown
                        expiresAt={line.hold_expires_at}
                        number={line.edition.number}
                    />
                ) : null}

                {message ? (
                    <p role="alert" className="mt-2 text-[12px] text-choc3">
                        {message}
                    </p>
                ) : line.limit_message ? (
                    <p role="status" className="mt-2 text-[12px] text-choc3">
                        {line.limit_message}
                    </p>
                ) : null}

                <div className="mt-3 flex items-center gap-4">
                    {line.is_limited ? null : (
                        <div
                            className="inline-flex items-center border border-gold/30"
                            role="group"
                            aria-label={t('Quantity')}
                        >
                            <button
                                type="button"
                                aria-label={t('Decrease quantity')}
                                disabled={line.quantity <= 1}
                                onClick={() => onQuantity(line.quantity - 1)}
                                className="size-7 text-choc hover:bg-gold/10 disabled:opacity-40"
                            >
                                −
                            </button>
                            <span className="min-w-7 text-center font-sans text-[13px] text-choc">
                                {line.quantity}
                            </span>
                            <button
                                type="button"
                                aria-label={t('Increase quantity')}
                                disabled={line.quantity >= line.max_quantity}
                                onClick={() => onQuantity(line.quantity + 1)}
                                className="size-7 text-choc hover:bg-gold/10 disabled:opacity-40"
                            >
                                +
                            </button>
                        </div>
                    )}

                    <button
                        type="button"
                        onClick={onRemove}
                        className="ml-auto font-sans text-[10px] tracking-[0.16em] text-stone uppercase underline underline-offset-4 hover:text-choc"
                    >
                        {t('Remove')}
                    </button>
                </div>
            </div>
        </li>
    );
}
