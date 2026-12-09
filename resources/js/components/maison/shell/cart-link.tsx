import { Link, usePage } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { index as cartIndex } from '@/actions/App/Http/Controllers/Maison/CartController';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';

/**
 * The bag in the header. Only a signed-in customer has a cart, so the shared
 * `cart` prop is null for guests and staff and this renders nothing for them.
 */
export function CartLink({ className }: { className?: string }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { cartCount } = usePage().props;

    if (cartCount === null || cartCount === undefined) {
        return null;
    }

    const count = cartCount;

    return (
        <Link
            href={cartIndex.url(locale)}
            aria-label={
                count > 0
                    ? t('Your cart ({{count}})', { count })
                    : t('Your cart')
            }
            className={cn(
                'relative flex size-8 shrink-0 items-center justify-center border border-gold/25 bg-choc3 text-cream transition-colors hover:border-gold/40 hover:bg-choc2',
                className,
            )}
        >
            <ShoppingBag className="size-4" />
            {count > 0 ? (
                <span className="absolute -top-1.5 -right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-gold px-1 font-sans text-[9px] leading-none font-medium text-choc">
                    {count > 9 ? '9+' : count}
                </span>
            ) : null}
        </Link>
    );
}
