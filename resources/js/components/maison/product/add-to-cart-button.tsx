import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { EditionPickerModal } from '@/components/maison/modals/edition-picker-modal';
import type { OrderProductContext } from '@/components/maison/shell/shell-actions';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import {
    type BagAddonSelection,
    useAddToBag,
} from '@/hooks/use-add-to-bag';

/**
 * Puts the product in the bag, for a member or a visitor without an account
 * (who keeps a bag on their device). A limited edition first asks which number
 * they want, and that number is held for them once it is in the bag. Staff have
 * no bag, so they see nothing. While purchases are switched off there is no
 * button at all.
 *
 * `checkout` is the product being viewed; without it the shared (founding)
 * product is meant. Optional `addons` are extras already chosen on the page.
 */
export function AddToCartButton({
    checkout,
    addons = [],
    blockedReason = null,
    variantId,
    onVariantChange,
    primary = false,
}: {
    /** The only way to buy on this page, so it is drawn as the main button. */
    primary?: boolean;
    checkout?: OrderProductContext;
    addons?: BagAddonSelection[];
    blockedReason?: string | null;
    /** The chosen option is held by the page, which also shows its photo. */
    variantId: number | null;
    onVariantChange: (variantId: number | null) => void;
}) {
    const { t } = useTranslation();
    const { auth, checkout: sharedCheckout } = usePage().props;
    const { add, processing, error } = useAddToBag();
    const [picking, setPicking] = useState(false);
    const [choiceError, setChoiceError] = useState(false);
    const [blockedVisible, setBlockedVisible] = useState(false);

    useEffect(() => {
        if (!blockedReason) {
            setBlockedVisible(false);
        }
    }, [blockedReason]);

    const product = checkout ?? sharedCheckout;
    const productId = product?.productId ?? null;
    const isLimited = product?.productType === 'limited_edition';
    const variants = product?.variants ?? [];
    const chosenVariant = variants.find((variant) => variant.id === variantId);

    if (
        productId === null ||
        auth?.user?.is_admin ||
        sharedCheckout?.enabled === false
    ) {
        return null;
    }

    function start(): void {
        if (blockedReason) {
            setBlockedVisible(true);

            return;
        }

        if (variants.length > 0 && chosenVariant === undefined) {
            setChoiceError(true);

            return;
        }

        if (isLimited) {
            setPicking(true);

            return;
        }

        addProduct();
    }

    function addProduct(editionPieceId?: number): void {
        if (productId === null || !product) {
            return;
        }

        add(
            {
                productId,
                productName: product.productName,
                amount: chosenVariant?.amount ?? product.amount,
            },
            editionPieceId,
            chosenVariant?.id,
            addons,
        );
    }

    return (
        <>
            {variants.length > 0 ? (
                <div className="mb-3">
                    <label
                        htmlFor="product-variant"
                        className="mb-1 block font-sans text-[10px] tracking-[0.16em] text-stone uppercase"
                    >
                        {t('Choose an option')}
                    </label>
                    <select
                        id="product-variant"
                        value={variantId ?? ''}
                        onChange={(event) => {
                            setChoiceError(false);
                            onVariantChange(
                                event.target.value === ''
                                    ? null
                                    : Number(event.target.value),
                            );
                        }}
                        className="w-full border border-gold/30 bg-transparent px-3 py-2 font-sans text-[13px] text-choc"
                    >
                        <option value="">{t('Choose an option')}</option>
                        {variants.map((variant) => (
                            <option
                                key={variant.id}
                                value={variant.id}
                                disabled={!variant.in_stock}
                            >
                                {variant.name} · € {variant.display_amount}
                                {variant.in_stock ? '' : ` (${t('Sold out')})`}
                            </option>
                        ))}
                    </select>
                    {chosenVariant?.sku ? (
                        <p className="mt-1 font-sans text-[11px] text-choc3">
                            {t('SKU')}: {chosenVariant.sku}
                        </p>
                    ) : null}
                    {choiceError ? (
                        <p
                            role="alert"
                            className="mt-1 font-sans text-[10px] tracking-[0.12em] text-choc3"
                        >
                            {t('Please choose an option.')}
                        </p>
                    ) : null}
                </div>
            ) : product?.sku ? (
                <p className="mb-3 font-sans text-[11px] text-choc3">
                    {t('SKU')}: {product.sku}
                </p>
            ) : null}
            <MaisonButton
                variant={primary ? 'filled' : 'outlineChoc'}
                block
                disabled={processing}
                onClick={start}
                className="mb-3"
            >
                {processing ? t('Working...') : t('Add to bag')}
            </MaisonButton>
            {picking && product ? (
                <EditionPickerModal
                    product={product}
                    onClose={() => setPicking(false)}
                    onSelect={(edition) => {
                        setPicking(false);
                        addProduct(edition.editionPieceId);
                    }}
                />
            ) : null}
            {blockedVisible && blockedReason ? (
                <p
                    role="alert"
                    className="mb-3 text-center font-sans text-[10px] tracking-[0.12em] text-choc3"
                >
                    {blockedReason}
                </p>
            ) : null}
            {error ? (
                <p
                    role="alert"
                    className="mb-3 text-center font-sans text-[10px] tracking-[0.12em] text-choc3"
                >
                    {error}
                </p>
            ) : null}
        </>
    );
}
