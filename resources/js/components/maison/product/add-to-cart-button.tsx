import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { store as cartStore } from '@/actions/App/Http/Controllers/Maison/CartController';
import { EditionPickerModal } from '@/components/maison/modals/edition-picker-modal';
import { useShellActions } from '@/components/maison/shell/shell-actions';
import type { OrderProductContext } from '@/components/maison/shell/shell-actions';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { useLocale } from '@/hooks/use-locale';

/**
 * Puts the product in the member's cart. A limited edition first asks which
 * number they want. A guest is asked to log in first; staff have no cart, so
 * they see nothing.
 *
 * `checkout` is the product being viewed; without it the shared (founding)
 * product is meant.
 */
export function AddToCartButton({
    checkout,
}: {
    checkout?: OrderProductContext;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { openAuth } = useShellActions();
    const { auth, checkout: sharedCheckout } = usePage().props;
    const [processing, setProcessing] = useState(false);
    const [picking, setPicking] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const product = checkout ?? sharedCheckout;
    const productId = product?.productId ?? null;
    const isLimited = product?.productType !== 'simple';

    if (productId === null || auth?.user?.is_admin) {
        return null;
    }

    function start(): void {
        if (!auth?.user) {
            openAuth('login');

            return;
        }

        if (isLimited) {
            setPicking(true);

            return;
        }

        add();
    }

    function add(editionPieceId?: number): void {
        setError(null);
        setProcessing(true);

        router.post(
            cartStore.url(locale),
            {
                product_id: productId,
                ...(editionPieceId ? { edition_piece_id: editionPieceId } : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => {
                    const message = errors.cart || Object.values(errors)[0];

                    setError(
                        typeof message === 'string'
                            ? message
                            : t('This could not be added to your cart.'),
                    );
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <>
            <MaisonButton
                variant="outlineChoc"
                block
                disabled={processing}
                onClick={start}
                className="mb-3"
            >
                {processing ? t('Working...') : t('Add to cart')}
            </MaisonButton>
            {picking && product ? (
                <EditionPickerModal
                    product={product}
                    onClose={() => setPicking(false)}
                    onSelect={(edition) => {
                        setPicking(false);
                        add(edition.editionPieceId);
                    }}
                />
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
