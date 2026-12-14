import { router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { store as notifyStore } from '@/actions/App/Http/Controllers/Maison/ProductNotifyController';
import { MaisonLink } from '@/components/maison/maison-link';
import { EditionPickerModal } from '@/components/maison/modals/edition-picker-modal';
import { ProductCover } from '@/components/maison/product/product-catalog-card';
import { useAddToBag } from '@/hooks/use-add-to-bag';
import { useLocale } from '@/hooks/use-locale';
import { maisonUrl } from '@/lib/maison-navigation';
import type { RitualSuggestion } from '@/types/cart';

/**
 * "Maak het ritueel compleet": up to two products picked in the dashboard. One on
 * sale can be added at once (a limited edition asks for its number first); one
 * that is coming soon offers to tell the visitor when it arrives (a visitor
 * without an account is asked for their email first).
 */
export function BagRitual({
    suggestions,
    heading,
}: {
    suggestions: RitualSuggestion[];
    heading: string;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { auth } = usePage().props;
    const { add, processing, error } = useAddToBag();
    const [picking, setPicking] = useState<RitualSuggestion | null>(null);
    const [notified, setNotified] = useState<number[]>([]);
    const [asking, setAsking] = useState<RitualSuggestion | null>(null);
    const [guestEmail, setGuestEmail] = useState('');

    if (suggestions.length === 0) {
        return null;
    }

    function addSuggestion(
        suggestion: RitualSuggestion,
        editionPieceId?: number,
    ): void {
        add(
            {
                productId: suggestion.id,
                productName: suggestion.name,
                amount: suggestion.checkout.amount,
            },
            editionPieceId,
        );
    }

    function sendKeepPosted(suggestion: RitualSuggestion, email: string): void {
        router.post(
            notifyStore.url({ locale, product: suggestion.slug }),
            { email },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    setNotified((current) => [...current, suggestion.id]);
                    setAsking(null);
                },
            },
        );
    }

    function keepPosted(suggestion: RitualSuggestion): void {
        const email = auth?.user?.email;

        if (typeof email === 'string' && email !== '') {
            sendKeepPosted(suggestion, email);

            return;
        }

        setAsking(suggestion);
    }

    function submitGuestEmail(event: FormEvent): void {
        event.preventDefault();

        if (asking) {
            sendKeepPosted(asking, guestEmail);
        }
    }

    return (
        <div className="border-t border-gold/20 py-5">
            <p className="mb-3 font-sans text-[10px] tracking-[0.22em] text-gold uppercase">
                {heading}
            </p>

            <ul className="flex flex-col gap-3">
                {suggestions.map((suggestion) => (
                    <li key={suggestion.id} className="flex items-center gap-3">
                        <div className="relative aspect-square w-14 shrink-0 overflow-hidden bg-cream2">
                            <ProductCover
                                src={suggestion.cover_asset}
                                alt={suggestion.name}
                            />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-serif text-[15px] text-choc">
                                {suggestion.name}
                            </p>
                            {suggestion.display_amount ? (
                                <p className="font-sans text-[11px] text-choc3">
                                    € {suggestion.display_amount}
                                </p>
                            ) : null}
                        </div>
                        {suggestion.kind === 'available' && suggestion.needs_choice ? (
                            <MaisonLink
                                href={`${maisonUrl('products', locale)}/${suggestion.slug}`}
                                className="shrink-0 font-sans text-[10px] tracking-[0.16em] text-gold uppercase underline underline-offset-4 hover:text-choc"
                            >
                                {t('Choose an option')}
                            </MaisonLink>
                        ) : suggestion.kind === 'available' ? (
                            <button
                                type="button"
                                disabled={processing}
                                onClick={() =>
                                    suggestion.type === 'limited_edition'
                                        ? setPicking(suggestion)
                                        : addSuggestion(suggestion)
                                }
                                className="shrink-0 font-sans text-[10px] tracking-[0.16em] text-gold uppercase underline underline-offset-4 hover:text-choc disabled:opacity-50"
                            >
                                {t('Add')}
                            </button>
                        ) : (
                            <button
                                type="button"
                                disabled={notified.includes(suggestion.id)}
                                onClick={() => keepPosted(suggestion)}
                                className="shrink-0 font-sans text-[10px] tracking-[0.16em] text-gold uppercase underline underline-offset-4 hover:text-choc disabled:no-underline disabled:opacity-60"
                            >
                                {notified.includes(suggestion.id)
                                    ? t('We will let you know')
                                    : t('Keep me posted')}
                            </button>
                        )}
                    </li>
                ))}
            </ul>

            {asking ? (
                <form
                    onSubmit={submitGuestEmail}
                    className="mt-3 flex items-center gap-2"
                >
                    <input
                        type="email"
                        required
                        value={guestEmail}
                        onChange={(event) => setGuestEmail(event.target.value)}
                        placeholder={t('Your email address')}
                        aria-label={t('Your email address')}
                        className="min-w-0 flex-1 border border-gold/30 bg-transparent px-3 py-2 font-sans text-[12px] text-choc outline-none focus:border-gold"
                    />
                    <button
                        type="submit"
                        className="shrink-0 font-sans text-[10px] tracking-[0.16em] text-gold uppercase underline underline-offset-4 hover:text-choc"
                    >
                        {t('Keep me posted')}
                    </button>
                </form>
            ) : null}

            {error ? (
                <p role="alert" className="mt-2 text-[12px] text-choc3">
                    {error}
                </p>
            ) : null}

            {picking ? (
                <EditionPickerModal
                    product={picking.checkout}
                    onClose={() => setPicking(null)}
                    onSelect={(edition) => {
                        const chosen = picking;

                        setPicking(null);
                        addSuggestion(chosen, edition.editionPieceId);
                    }}
                />
            ) : null}
        </div>
    );
}
