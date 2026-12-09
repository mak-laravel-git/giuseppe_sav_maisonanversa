import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

export type ReturnLine = {
    name: string;
    quantity: number;
    unit_price: string;
    amount: string;
    edition_number: string | null;
};

/**
 * The products a return is about, each with how many and for how much.
 */
export function ReturnLinesList({
    lines,
    tone = 'member',
}: {
    lines: ReturnLine[];
    tone?: 'member' | 'light' | 'admin';
}) {
    const { t } = useTranslation();

    return (
        <ul
            className={cn(
                'divide-y',
                tone === 'member' && 'divide-gold/15 text-cream',
                tone === 'light' && 'divide-choc/10 text-choc',
                tone === 'admin' && 'text-sm',
            )}
        >
            {lines.map((line) => (
                <li
                    key={`${line.name}-${line.edition_number ?? ''}`}
                    className="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0"
                >
                    <div>
                        <p>
                            {line.name}
                            {line.edition_number
                                ? ` — Nº ${line.edition_number}`
                                : ''}
                        </p>
                        <p
                            className={cn(
                                'mt-1 text-xs',
                                tone === 'member' && 'text-sand',
                                tone === 'light' && 'text-choc3',
                                tone === 'admin' && 'text-muted-foreground',
                            )}
                        >
                            {t('Qty')} {line.quantity} · {line.unit_price}
                        </p>
                    </div>
                    <p className="font-medium">{line.amount}</p>
                </li>
            ))}
        </ul>
    );
}
