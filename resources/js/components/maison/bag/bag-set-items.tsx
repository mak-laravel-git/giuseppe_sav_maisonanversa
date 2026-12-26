import { useTranslation } from 'react-i18next';
import type { CartLine } from '@/types/cart';

/** The products inside a set, listed under its name in the bag and the cart. */
export function BagSetItems({ items }: { items: CartLine['bundle_items'] }) {
    const { t } = useTranslation();

    if (items.length === 0) {
        return null;
    }

    return (
        <ul
            aria-label={t('This set includes')}
            className="mt-2 space-y-1 border-l border-gold/30 pl-3"
        >
            {items.map((item, index) => (
                <li
                    key={`${item.name}-${index}`}
                    className="flex justify-between gap-3 text-[12px] leading-snug text-choc3"
                >
                    <span className="min-w-0 break-words">{item.name}</span>
                    <span className="shrink-0 text-stone tabular-nums">
                        × {item.quantity}
                    </span>
                </li>
            ))}
        </ul>
    );
}
