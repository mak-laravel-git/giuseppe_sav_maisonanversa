import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { store as cartStore } from '@/actions/App/Http/Controllers/Maison/CartController';
import { useShellActions } from '@/components/maison/shell/shell-actions';
import { toNumber, useAnalytics } from '@/hooks/use-analytics';
import { useLocale } from '@/hooks/use-locale';

type BagProduct = {
    productId: number;
    productName: string;
    amount: string;
};

/**
 * Puts a product in the bag (the member's, or the guest bag on this device) and
 * opens the panel. The caller has already settled, for a limited edition, which
 * number.
 */
export function useAddToBag() {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { openBag } = useShellActions();
    const track = useAnalytics();
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);

    function add(
        product: BagProduct,
        editionPieceId?: number,
        productVariantId?: number,
    ): void {
        setError(null);
        setProcessing(true);

        router.post(
            cartStore.url(locale),
            {
                product_id: product.productId,
                ...(editionPieceId ? { edition_piece_id: editionPieceId } : {}),
                ...(productVariantId
                    ? { product_variant_id: productVariantId }
                    : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    track('add_to_cart', {
                        currency: 'EUR',
                        value: toNumber(product.amount),
                        items: [
                            {
                                item_id: String(product.productId),
                                item_name: product.productName,
                                price: toNumber(product.amount),
                                quantity: 1,
                            },
                        ],
                    });
                    openBag();
                },
                onError: (errors) => {
                    const message = errors.cart || Object.values(errors)[0];

                    setError(
                        typeof message === 'string'
                            ? message
                            : t('This could not be added to your bag.'),
                    );
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return { add, processing, error, clearError: () => setError(null) };
}
