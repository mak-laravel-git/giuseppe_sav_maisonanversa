import { router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { store as checkoutStore } from '@/actions/App/Http/Controllers/Maison/CheckoutController';
import {
    deliveryFieldNames,
    DeliveryFields,
    initialDeliveryDetails,
} from '@/components/maison/checkout/delivery-fields';
import type {
    DeliveryDetails,
    SavedAddress,
} from '@/components/maison/checkout/delivery-fields';
import { MaisonLink } from '@/components/maison/maison-link';
import {
    MaisonModal,
    modalInputClassName,
    modalNoteClassName,
} from '@/components/maison/modals/maison-modal';
import type { OrderProductContext } from '@/components/maison/shell/shell-actions';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { useCheckoutDisplay } from '@/hooks/use-checkout-display';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';
import { returns as returnsPage } from '@/routes/maison';

type OrderModalProps = {
    onClose: () => void;
    /** Per-product checkout context; omitted falls back to the founding SKU. */
    product?: OrderProductContext;
};

type Step = 1 | 2;

/**
 * Checkout flow: contact + shipping details, then payment summary.
 * Limited editions expect an edition selected upstream in the picker.
 */
export function OrderModal({ onClose, product }: OrderModalProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const {
        productId,
        priceLabel,
        productName,
        productType,
        deliveryLabel,
        shippingEuIncluded,
        shippingEstimateMin,
        shippingEstimateMax,
    } = useCheckoutDisplay(product);
    const isLimitedEdition = productType === 'limited_edition';
    const selectedEditionLabel =
        product?.editionLabel ??
        (product?.editionNumber != null
            ? t('Nº {{number}}', {
                  number: String(product.editionNumber).padStart(3, '0'),
              })
            : null);
    const { auth, checkout } = usePage<{
        auth?: { user?: { name?: string; email?: string } | null };
        checkout?: {
            shippingCountries?: Record<string, string>;
            savedAddress?: SavedAddress | null;
        };
    }>().props;
    const shippingCountries = checkout?.shippingCountries ?? {
        BE: 'Belgium',
        NL: 'Netherlands',
        FR: 'France',
        DE: 'Germany',
    };
    const [step, setStep] = useState<Step>(1);
    const [details, setDetails] = useState(() =>
        initialDeliveryDetails(auth?.user, checkout?.savedAddress),
    );
    const [fieldErrors, setFieldErrors] = useState<
        Partial<Record<keyof DeliveryDetails, string>>
    >({});
    const [giftWrap, setGiftWrap] = useState(false);
    const [giftMessage, setGiftMessage] = useState('');
    const [acceptTerms, setAcceptTerms] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const steps = useMemo(
        () =>
            [
                { n: 1 as Step, label: t('Details') },
                { n: 2 as Step, label: t('Payment') },
            ] as const,
        [t],
    );

    function onStepOne(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        setError(null);

        if (
            !details.name.trim() ||
            !details.email.trim() ||
            !details.shipping_line1.trim() ||
            !details.shipping_city.trim() ||
            !details.shipping_postal_code.trim() ||
            !details.shipping_country.trim()
        ) {
            setError(t('Please enter your contact and shipping details.'));

            return;
        }

        setStep(2);
    }

    function onPay(): void {
        if (processing) {
            return;
        }

        if (isLimitedEdition && !product?.editionPieceId) {
            setError(t('Please choose an available edition number.'));

            return;
        }

        if (!acceptTerms) {
            setError(
                t(
                    'I have read the Terms & Conditions and the Return Policy and agree to them.',
                ),
            );

            return;
        }

        setError(null);
        setProcessing(true);

        router.post(
            checkoutStore.url(locale),
            {
                ...(productId !== null ? { product_id: productId } : {}),
                ...(product?.editionPieceId
                    ? { edition_piece_id: product.editionPieceId }
                    : {}),
                name: details.name.trim(),
                email: details.email.trim(),
                phone: details.phone.trim() || null,
                shipping_line1: details.shipping_line1.trim(),
                shipping_line2: details.shipping_line2.trim() || null,
                shipping_city: details.shipping_city.trim(),
                shipping_postal_code: details.shipping_postal_code.trim(),
                shipping_country: details.shipping_country.trim().toUpperCase(),
                gift_wrap: giftWrap,
                gift_message: giftMessage.trim() || null,
                accept_terms: acceptTerms,
            },
            {
                onError: (errors) => {
                    // A refused address is corrected where it was typed.
                    if (deliveryFieldNames.some((field) => errors[field])) {
                        setFieldErrors(errors);
                        setStep(1);
                        setProcessing(false);

                        return;
                    }

                    const message =
                        errors.checkout ||
                        errors.edition_piece_id ||
                        errors.accept_terms ||
                        Object.values(errors)[0];

                    setError(
                        typeof message === 'string'
                            ? message
                            : t(
                                  'Payment could not be started. Please try again.',
                              ),
                    );
                    setProcessing(false);
                },
                onFinish: () => {
                    setProcessing(false);
                },
            },
        );
    }

    return (
        <MaisonModal
            label={t(isLimitedEdition ? 'Reserve Your Number' : 'Order now')}
            onClose={onClose}
            panelClassName="max-w-[640px]"
        >
            <h2 className="mb-1.5 font-serif text-[32px] font-medium text-choc">
                {t(isLimitedEdition ? 'Reserve Your Number' : 'Order now')}
            </h2>
            <span className="mb-4 block font-sans text-[9px] tracking-[0.25em] text-gold2 uppercase">
                {`${productName} · ${priceLabel}`}
                {selectedEditionLabel ? ` · ${selectedEditionLabel}` : ''}
            </span>

            <div className="mb-5 flex gap-2">
                {steps.map(({ n, label }, index) => (
                    <div
                        key={n}
                        className={cn(
                            'flex-1 border-b pb-2.5 text-center font-sans text-[9px] tracking-[0.18em] text-stone uppercase',
                            step === n && 'border-gold text-choc',
                            step > n && 'border-gold/25',
                            step < n && 'border-gold/25',
                        )}
                    >
                        <span
                            className={cn(
                                'mb-1 block font-serif text-lg text-gold',
                                step > n && 'opacity-55',
                            )}
                        >
                            {index + 1}
                        </span>
                        {label}
                    </div>
                ))}
            </div>

            {step === 1 ? (
                <form onSubmit={onStepOne} className="flex flex-col gap-3.5">
                    <DeliveryFields
                        idPrefix="order"
                        values={details}
                        errors={fieldErrors}
                        countries={shippingCountries}
                        onChange={(field, value) => {
                            setDetails((current) => ({
                                ...current,
                                [field]: value,
                            }));
                            setFieldErrors((current) => ({
                                ...current,
                                [field]: undefined,
                            }));
                        }}
                    />

                    {error && (
                        <p role="alert" className="text-[13px] text-choc3">
                            {error}
                        </p>
                    )}

                    <MaisonButton type="submit" variant="filled" block>
                        {t('Next — Payment')}
                    </MaisonButton>
                </form>
            ) : (
                <div>
                    <OrderSummary
                        product={product}
                        name={details.name}
                        email={details.email}
                        phone={details.phone}
                        shippingLine1={details.shipping_line1}
                        shippingLine2={details.shipping_line2}
                        shippingCity={details.shipping_city}
                        shippingPostalCode={details.shipping_postal_code}
                        shippingCountry={details.shipping_country}
                        giftWrap={giftWrap}
                        giftMessage={giftMessage}
                        editionLabel={selectedEditionLabel}
                    />

                    {isLimitedEdition && (
                        <p className={cn(modalNoteClassName, 'mb-4 text-left')}>
                            {t(
                                'The Founding Edition is produced in a single limited production run. Delivery times are indicative.',
                            )}
                        </p>
                    )}

                    <label className="mb-4 flex cursor-pointer items-start gap-3">
                        <input
                            type="checkbox"
                            checked={giftWrap}
                            onChange={(event) =>
                                setGiftWrap(event.target.checked)
                            }
                            className="mt-1"
                        />
                        <span className="text-[13px] leading-[1.5] text-choc3">
                            {t('Add gift wrapping')}
                        </span>
                    </label>

                    {giftWrap && (
                        <div className="mb-4">
                            <label
                                htmlFor="ord-gift"
                                className="mb-2 block font-sans text-[10px] tracking-[0.18em] text-choc3 uppercase"
                            >
                                {t('Gift message (optional)')}
                            </label>
                            <textarea
                                id="ord-gift"
                                value={giftMessage}
                                onChange={(event) =>
                                    setGiftMessage(event.target.value)
                                }
                                className={cn(
                                    modalInputClassName,
                                    'min-h-[72px] w-full max-w-full resize-y font-sans text-[13px] break-words',
                                )}
                            />
                        </div>
                    )}

                    <label className="mb-4 flex cursor-pointer items-start gap-3">
                        <input
                            type="checkbox"
                            required
                            checked={acceptTerms}
                            onChange={(event) =>
                                setAcceptTerms(event.target.checked)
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

                    {error && (
                        <p role="alert" className="mb-3 text-[13px] text-choc3">
                            {error}
                        </p>
                    )}

                    <div className="flex items-center gap-2.5">
                        <MaisonButton
                            type="button"
                            variant="outlineChoc"
                            onClick={() => setStep(1)}
                            disabled={processing}
                        >
                            {t('← Back')}
                        </MaisonButton>
                        <MaisonButton
                            type="button"
                            variant="filled"
                            block
                            disabled={processing || !acceptTerms}
                            onClick={onPay}
                        >
                            {processing
                                ? t('Working...')
                                : `${t('Go to payment —')} ${priceLabel}`}
                        </MaisonButton>
                    </div>

                    <p className={cn(modalNoteClassName, 'mt-3')}>
                        {t(
                            'You will be redirected to our secure payment page. Payment via Stripe.',
                        )}
                    </p>
                    {deliveryLabel ? (
                        <p className={cn(modalNoteClassName, 'mt-2')}>
                            {deliveryLabel}
                        </p>
                    ) : null}
                    <p className={cn(modalNoteClassName, 'mt-2')}>
                        {shippingEuIncluded
                            ? t('Shipping included in the EU (indicative).')
                            : t(
                                  'Shipping charged later — estimate {{min}}–{{max}} €.',
                                  {
                                      min: shippingEstimateMin,
                                      max: shippingEstimateMax,
                                  },
                              )}
                    </p>
                </div>
            )}

            <p className={modalNoteClassName}>
                {t('Secure payment via Stripe · SSL encrypted ·')}{' '}
                <MaisonLink
                    to="terms"
                    className="underline underline-offset-2 hover:text-gold"
                    onClick={onClose}
                >
                    {t('Terms')}
                </MaisonLink>
            </p>
        </MaisonModal>
    );
}

function OrderSummary({
    product,
    name,
    email,
    phone,
    shippingLine1,
    shippingLine2,
    shippingCity,
    shippingPostalCode,
    shippingCountry,
    giftWrap,
    giftMessage,
    editionLabel,
}: {
    product?: OrderProductContext;
    name: string;
    email: string;
    phone: string;
    shippingLine1: string;
    shippingLine2: string;
    shippingCity: string;
    shippingPostalCode: string;
    shippingCountry: string;
    giftWrap: boolean;
    giftMessage: string;
    editionLabel: string | null;
}) {
    const { t } = useTranslation();
    const { priceLabel, productName, productType } =
        useCheckoutDisplay(product);
    const isLimitedEdition = productType === 'limited_edition';
    const trimmedPhone = phone.trim();
    const trimmedMessage = giftMessage.trim();
    const shippingValue = [
        shippingLine1.trim(),
        shippingLine2.trim(),
        `${shippingPostalCode.trim()} ${shippingCity.trim()}`.trim(),
        shippingCountry.trim().toUpperCase(),
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <div className="mb-4 overflow-hidden rounded border border-gold/22 bg-black/3 p-4.5">
            <SummaryRow label={t('Product')} value={productName} />
            <SummaryRow label={t('Holder')} value={name.trim()} />
            {isLimitedEdition && editionLabel && (
                <SummaryRow label={t('Edition number')} value={editionLabel} />
            )}
            <SummaryRow label={t('Email')} value={email.trim()} />
            {trimmedPhone && (
                <SummaryRow label={t('Phone')} value={trimmedPhone} />
            )}
            <SummaryRow label={t('Shipping address')} value={shippingValue} />
            {giftWrap && (
                <>
                    <SummaryRow
                        label={t('Gift packaging')}
                        value={t('Yes · no price on packing slip')}
                    />
                    {trimmedMessage && (
                        <SummaryRow
                            label={t('Message')}
                            value={trimmedMessage}
                        />
                    )}
                </>
            )}
            <SummaryRow label={t('Total')} value={priceLabel} total />
            <p className="-mt-1 text-right font-sans text-[10px] text-choc3">
                {t('incl. 21% VAT')}
            </p>
        </div>
    );
}

function SummaryRow({
    label,
    value,
    total = false,
}: {
    label: string;
    value: string;
    total?: boolean;
}) {
    return (
        <div
            className={cn(
                'flex justify-between gap-4 border-b border-gold/14 py-1.75 font-sans text-xs text-choc3',
                total && 'border-b-0 pt-3',
            )}
        >
            <span className="shrink-0">{label}</span>
            <strong
                className={cn(
                    'min-w-0 flex-1 text-right font-medium break-words text-choc',
                    total && 'font-serif text-lg text-gold',
                )}
            >
                {value}
            </strong>
        </div>
    );
}
