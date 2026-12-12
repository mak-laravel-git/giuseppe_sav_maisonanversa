import { usePage } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { useShellActions } from '@/components/maison/shell/shell-actions';
import { cn } from '@/lib/utils';

/**
 * The bag in the header: the icon, "Bag" beside it on wide screens, and a small
 * gold circle with the number of lines (hidden while the bag is empty). It opens
 * the slide-in panel. A member and a visitor without an account both have a
 * bag (staff do not), and nobody sees it while purchases are switched off.
 */
export function CartLink({ className }: { className?: string }) {
    const { t } = useTranslation();
    const { openBag } = useShellActions();
    const { cartCount, checkout } = usePage().props;

    if (
        cartCount === null ||
        cartCount === undefined ||
        checkout?.enabled === false
    ) {
        return null;
    }

    const count = cartCount;

    return (
        <button
            type="button"
            onClick={openBag}
            aria-haspopup="dialog"
            aria-label={
                count > 0 ? t('Your bag ({{count}})', { count }) : t('Your bag')
            }
            className={cn(
                'relative inline-flex min-h-8 shrink-0 items-center justify-center gap-2 text-cream transition-colors hover:text-gold',
                'max-ma-lg:size-8 max-ma-lg:border max-ma-lg:border-gold/25 max-ma-lg:bg-choc3 max-ma-lg:hover:border-gold/40 max-ma-lg:hover:bg-choc2',
                className,
            )}
        >
            <ShoppingBag className="size-4" />
            <span className="hidden font-sans text-[10px] font-light tracking-[0.2em] uppercase ma-lg:inline">
                {t('Bag')}
            </span>
            {count > 0 ? (
                <span className="absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-gold px-1 font-sans text-[9px] leading-none font-medium text-choc ma-lg:static ma-lg:-mt-2 ma-lg:-ml-1">
                    {count > 9 ? '9+' : count}
                </span>
            ) : null}
        </button>
    );
}
