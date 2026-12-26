import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import {
    checkout as cartCheckout,
    destroy as cartDestroy,
    gift as cartGift,
    update as cartUpdate,
} from '@/actions/App/Http/Controllers/Maison/CartController';
import { BagGift } from '@/components/maison/bag/bag-gift';
import { BagSetItems } from '@/components/maison/bag/bag-set-items';
import { HoldCountdown } from '@/components/maison/bag/hold-countdown';
import { MaisonLink } from '@/components/maison/maison-link';
import { EditionPickerModal } from '@/components/maison/modals/edition-picker-modal';
import {
    modalInputClassName,
    modalNoteClassName,
} from '@/components/maison/modals/maison-modal';
import { ProductCover } from '@/components/maison/product/product-catalog-card';
import { MaisonSeoHead } from '@/components/maison/seo/maison-seo-head';
import type { OrderProductContext } from '@/components/maison/shell/shell-actions';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { PageHero } from '@/components/maison/ui/page-hero';
import { Section, Wrap } from '@/components/maison/ui/section';
import { useLocale } from '@/hooks/use-locale';
import { foundingProductUrl, maisonUrl } from '@/lib/maison-navigation';
import { priceLockLabel } from '@/lib/price-lock';
import { localizedCountries } from '@/lib/shipping-countries';
import { cn } from '@/lib/utils';
import { returns as returnsPage } from '@/routes/maison';
import type { CartLine, CartPageData } from '@/types/cart';

/**
 * The member's cart: what they mean to buy, then one set of details and one
 * payment for all of it. Nothing is held until they press the payment button;
 * that is when stock and the chosen edition numbers are taken.
 */
export default function Cart({ cart }: { cart: CartPageData }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { bagTexts } = usePage().props;

    return (
        <>
            <MaisonSeoHead />

            <PageHero
                eyebrow={t('Checkout')}
                title={
                    <>
                        {t('Your')} <em>{t('bag')}</em>
                    </>
                }
                subtitle={t(
                    'Everything in your bag is paid once and shipped together.',
                )}
            />

            <Section tone="cream" className="py-16">
                <Wrap>
                    {cart.lines.length === 0 ? (
                        <div className="mx-auto max-w-xl text-center">
                            <p className="mb-6 font-serif text-xl text-choc">
                                {bagTexts.empty_message}
                            </p>
                            <MaisonButton
                                as={MaisonLink}
                                href={foundingProductUrl(locale)}
                                variant="choc"
                            >
                                {bagTexts.empty_link_label}
                            </MaisonButton>
                        </div>
                    ) : (
                        <CartContents cart={cart} />
                    )}
                </Wrap>
            </Section>
        </>
    );
}

function CartContents({ cart }: { cart: CartPageData }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { bag, bagTexts } = usePage().props;
    // The shared bag is what the side panel reloads too, so both stay in step.
    const savedGift = bag?.gift ?? cart.gift;
    const [gift, setGift] = useState({
        is_gift: savedGift.is_gift,
        message: savedGift.message,
    });
    const [savingGift, setSavingGift] = useState(false);
    const { auth, checkout, errors } = usePage<{
        auth?: { user?: { name?: string; email?: string } | null };
        checkout?: { shippingCountries?: Record<string, string> };
        errors: Record<string, string>;
    }>().props;
    const shippingCountries = checkout?.shippingCountries ?? {
        BE: 'Belgium',
        NL: 'Netherlands',
        FR: 'France',
        DE: 'Germany',
    };

    const [pickingFor, setPickingFor] = useState<CartLine | null>(null);
    const [quantityErrors, setQuantityErrors] = useState<
        Record<number, string>
    >({});

    const form = useForm({
        name: auth?.user?.name ?? '',
        email: auth?.user?.email ?? '',
        phone: '',
        shipping_line1: '',
        shipping_line2: '',
        shipping_city: '',
        shipping_postal_code: '',
        shipping_country: 'BE',
        accept_terms: false,
    });

    const needsNumber = cart.lines.filter(
        (line) => line.is_limited && line.edition === null,
    );
    const canPay =
        cart.can_checkout &&
        needsNumber.length === 0 &&
        form.data.accept_terms &&
        !savingGift &&
        !form.processing;

    function setQuantity(line: CartLine, quantity: number): void {
        setQuantityErrors((current) => ({ ...current, [line.id]: '' }));

        router.patch(
            cartUpdate.url({ locale, cartItem: line.id }),
            { quantity },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (found) =>
                    setQuantityErrors((current) => ({
                        ...current,
                        [line.id]: found.quantity ?? '',
                    })),
            },
        );
    }

    function chooseNumber(line: CartLine, editionPieceId: number): void {
        router.patch(
            cartUpdate.url({ locale, cartItem: line.id }),
            { edition_piece_id: editionPieceId },
            { preserveScroll: true, preserveState: true },
        );
    }

    function remove(line: CartLine): void {
        router.delete(cartDestroy.url({ locale, cartItem: line.id }), {
            preserveScroll: true,
            preserveState: true,
        });
    }

    function pay(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!canPay) {
            return;
        }

        form.transform((data) => ({
            ...data,
            phone: data.phone.trim() || null,
            shipping_line2: data.shipping_line2.trim() || null,
            shipping_country: data.shipping_country.trim().toUpperCase(),
        }));

        // The server reads the gift from the bag, so it is saved first: paying
        // straight after typing would otherwise cancel the pending save.
        setSavingGift(true);
        router.put(cartGift.url(locale), gift, {
            preserveScroll: true,
            preserveState: true,
            only: ['bag'],
            onSuccess: () =>
                form.post(cartCheckout.url(locale), { preserveScroll: true }),
            onFinish: () => setSavingGift(false),
        });
    }

    const topErrors = [
        errors.checkout,
        errors.cart,
        errors.accept_terms,
    ].flatMap((message) => (message ? [String(message)] : []));

    return (
        <div className="grid items-start gap-12 lg:grid-cols-[1.2fr_1fr] lg:gap-16">
            <div>
                <ul className="divide-y divide-gold/20 border-y border-gold/20">
                    {cart.lines.map((line) => (
                        <CartLineRow
                            key={line.id}
                            line={line}
                            error={
                                quantityErrors[line.id] ||
                                errors[`lines.${line.product.id}`] ||
                                errors[`edition_pieces.${line.product.id}`] ||
                                ''
                            }
                            onQuantity={(quantity) =>
                                setQuantity(line, quantity)
                            }
                            onRemove={() => remove(line)}
                            onChoose={() => setPickingFor(line)}
                        />
                    ))}
                </ul>

                <p className="mt-6 text-right font-serif text-2xl text-choc">
                    <span className="mr-3 font-sans text-[10px] tracking-[0.22em] text-stone uppercase">
                        {t('Total')}
                    </span>
                    € {cart.display_total}
                </p>
                <p className="text-right font-sans text-[10px] text-choc3">
                    {t('Incl. VAT')} € {cart.vat.display_amount} (
                    {Number(cart.vat.rate)}%)
                </p>
            </div>

            <form
                onSubmit={pay}
                className="flex flex-col gap-3.5 border border-gold/25 p-6"
            >
                <p className="font-sans text-[10px] tracking-[0.22em] text-gold uppercase">
                    {t('Delivery details')}
                </p>
                {!auth?.user ? (
                    <p className={modalNoteClassName}>
                        {t(
                            'You are checking out as a guest. After paying you receive an email with a link to open an account with this email address.',
                        )}
                    </p>
                ) : null}

                <input
                    type="text"
                    required
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    placeholder={t('Full name')}
                    aria-label={t('Full name')}
                    className={modalInputClassName}
                />
                <FieldError message={form.errors.name} />
                <input
                    type="email"
                    required
                    value={form.data.email}
                    onChange={(event) =>
                        form.setData('email', event.target.value)
                    }
                    placeholder={t('Email address')}
                    aria-label={t('Email address')}
                    className={modalInputClassName}
                />
                <FieldError message={form.errors.email} />
                <input
                    type="tel"
                    value={form.data.phone}
                    onChange={(event) =>
                        form.setData('phone', event.target.value)
                    }
                    placeholder={t('Phone number (optional)')}
                    aria-label={t('Phone number (optional)')}
                    className={modalInputClassName}
                />

                <p className="mt-1 font-sans text-[10px] tracking-[0.16em] text-choc3 uppercase">
                    {t('Shipping address')}
                </p>
                <input
                    type="text"
                    required
                    value={form.data.shipping_line1}
                    onChange={(event) =>
                        form.setData('shipping_line1', event.target.value)
                    }
                    placeholder={t('Street and number')}
                    aria-label={t('Street and number')}
                    className={modalInputClassName}
                />
                <FieldError message={form.errors.shipping_line1} />
                <input
                    type="text"
                    value={form.data.shipping_line2}
                    onChange={(event) =>
                        form.setData('shipping_line2', event.target.value)
                    }
                    placeholder={t('Address line 2 (optional)')}
                    aria-label={t('Address line 2 (optional)')}
                    className={modalInputClassName}
                />
                <div className="grid grid-cols-2 gap-3">
                    <input
                        type="text"
                        required
                        value={form.data.shipping_postal_code}
                        onChange={(event) =>
                            form.setData(
                                'shipping_postal_code',
                                event.target.value,
                            )
                        }
                        placeholder={t('Postal code')}
                        aria-label={t('Postal code')}
                        className={modalInputClassName}
                    />
                    <input
                        type="text"
                        required
                        value={form.data.shipping_city}
                        onChange={(event) =>
                            form.setData('shipping_city', event.target.value)
                        }
                        placeholder={t('City')}
                        aria-label={t('City')}
                        className={modalInputClassName}
                    />
                </div>
                <FieldError
                    message={
                        form.errors.shipping_postal_code ||
                        form.errors.shipping_city
                    }
                />
                <select
                    required
                    value={form.data.shipping_country}
                    onChange={(event) =>
                        form.setData('shipping_country', event.target.value)
                    }
                    className={cn(modalInputClassName, 'cursor-pointer')}
                    aria-label={t('Country')}
                >
                    {localizedCountries(shippingCountries, locale).map(
                        ([code, label]) => (
                            <option key={code} value={code}>
                                {label} ({code})
                            </option>
                        ),
                    )}
                </select>
                <FieldError message={form.errors.shipping_country} />

                <BagGift gift={savedGift} texts={bagTexts} onChange={setGift} />

                <label className="flex cursor-pointer items-start gap-3">
                    <input
                        type="checkbox"
                        required
                        checked={form.data.accept_terms}
                        onChange={(event) =>
                            form.setData('accept_terms', event.target.checked)
                        }
                        className="mt-1"
                    />
                    <span className="text-[13px] leading-[1.5] text-choc3">
                        {t('I have read the')}{' '}
                        <MaisonLink
                            to="terms"
                            className="underline underline-offset-2 hover:text-gold"
                        >
                            {t('Terms & Conditions')}
                        </MaisonLink>{' '}
                        {t('and the')}{' '}
                        <a
                            href={returnsPage.url(locale)}
                            className="underline underline-offset-2 hover:text-gold"
                        >
                            {t('Return Policy')}
                        </a>{' '}
                        {t('and agree to them.')}
                    </span>
                </label>

                {needsNumber.length > 0 ? (
                    <p role="status" className="text-[13px] text-choc3">
                        {t('Please choose an available edition number.')}
                    </p>
                ) : null}

                {topErrors.map((message) => (
                    <p
                        key={message}
                        role="alert"
                        className="text-[13px] text-choc3"
                    >
                        {message}
                    </p>
                ))}

                {!cart.purchases_enabled ? (
                    <p role="status" className="text-[13px] text-choc3">
                        {t('Reservations are temporarily paused.')}
                    </p>
                ) : null}

                <MaisonButton
                    type="submit"
                    variant="filled"
                    block
                    disabled={!canPay}
                >
                    {savingGift || form.processing
                        ? t('Working...')
                        : `${t('Go to payment —')} € ${cart.display_total}`}
                </MaisonButton>

                <p className={modalNoteClassName}>
                    {t(
                        'You will be redirected to our secure payment page. Payment via Stripe.',
                    )}
                </p>
                <p className={modalNoteClassName}>
                    {t(
                        'Stock and edition numbers are held for you when you go to payment.',
                    )}
                </p>
            </form>

            {pickingFor ? (
                <EditionPickerModal
                    product={pickerProduct(pickingFor)}
                    onClose={() => setPickingFor(null)}
                    onSelect={(edition) => {
                        chooseNumber(pickingFor, edition.editionPieceId);
                        setPickingFor(null);
                    }}
                />
            ) : null}
        </div>
    );
}

function pickerProduct(line: CartLine): OrderProductContext {
    return {
        productId: line.product.id,
        productSlug: line.product.slug,
        productName: line.product.name,
        productType: line.product.type,
        currency: 'eur',
        amount: line.unit_amount,
        displayAmount: line.display_unit_amount,
        deliveryLabel: null,
    };
}

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p role="alert" className="-mt-2 text-[12px] text-choc3">
            {message}
        </p>
    );
}

function CartLineRow({
    line,
    error,
    onQuantity,
    onRemove,
    onChoose,
}: {
    line: CartLine;
    error: string;
    onQuantity: (quantity: number) => void;
    onRemove: () => void;
    onChoose: () => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const chosen = line.edition;
    const message =
        line.problem ??
        (line.edition_lost
            ? t(
                  'This edition number is no longer available. Please choose another.',
              )
            : error);

    return (
        <li className="flex gap-5 py-6">
            <div className="group relative aspect-[3/4] w-24 shrink-0 self-start overflow-hidden bg-cream2 sm:w-28">
                <ProductCover
                    src={line.product.cover_asset}
                    alt={line.product.name}
                />
            </div>

            <div className="min-w-0 flex-1">
                <div className="flex items-start justify-between gap-4">
                    <MaisonLink
                        href={`${maisonUrl('products', locale)}/${line.product.slug}`}
                        className="font-serif text-lg leading-snug text-choc hover:text-gold"
                    >
                        {line.product.name}
                    </MaisonLink>
                    <p className="shrink-0 font-serif text-lg text-choc">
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

                {line.sku ? (
                    <p className="mt-0.5 font-sans text-[11px] text-choc3">
                        {t('SKU')}: {line.sku}
                    </p>
                ) : null}

                {line.edition && line.hold_expires_at ? (
                    <HoldCountdown
                        expiresAt={line.hold_expires_at}
                        number={line.edition.number}
                    />
                ) : null}

                {line.price_lock === null && !line.is_limited ? (
                    <p className="mt-1 font-sans text-[11px] text-choc3">
                        € {line.display_unit_amount} · {t('each')}
                    </p>
                ) : null}

                {message ? (
                    <p role="alert" className="mt-2 text-[13px] text-choc3">
                        {message}
                    </p>
                ) : line.limit_message ? (
                    <p role="status" className="mt-2 text-[13px] text-choc3">
                        {line.limit_message}
                    </p>
                ) : null}

                <div className="mt-4 flex flex-wrap items-center gap-4">
                    {line.is_limited ? (
                        <>
                            <span className="font-sans text-[10px] tracking-[0.18em] text-stone uppercase">
                                {chosen
                                    ? t('Edition number')
                                    : t('Limited edition')}
                            </span>
                            {chosen ? (
                                <span className="font-serif text-base text-gold">
                                    {chosen.label}
                                </span>
                            ) : null}
                            <button
                                type="button"
                                onClick={onChoose}
                                className="font-sans text-[10px] tracking-[0.16em] text-gold uppercase underline underline-offset-4 hover:text-choc"
                            >
                                {chosen
                                    ? t('Change number')
                                    : t('Choose your edition number')}
                            </button>
                        </>
                    ) : (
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
                                className="size-9 text-choc hover:bg-gold/10 disabled:opacity-40"
                            >
                                −
                            </button>
                            <span className="min-w-9 text-center font-sans text-sm text-choc">
                                {line.quantity}
                            </span>
                            <button
                                type="button"
                                aria-label={t('Increase quantity')}
                                disabled={line.quantity >= line.max_quantity}
                                onClick={() => onQuantity(line.quantity + 1)}
                                className="size-9 text-choc hover:bg-gold/10 disabled:opacity-40"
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
