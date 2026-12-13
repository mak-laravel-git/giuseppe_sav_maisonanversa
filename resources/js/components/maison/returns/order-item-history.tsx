import { Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { OrderItemLine } from '@/types/order';

/**
 * The lines of an order with their price, and under each the returns made for
 * it: which return, its status, how many and for how much. A returned item shows
 * when it went back into stock. `tone` follows the surface it sits on: the member
 * area is dark, the admin uses the app's own card tokens.
 */
export function OrderItemHistory({
    items,
    tone = 'member',
    linkReturns = false,
}: {
    items: OrderItemLine[];
    tone?: 'member' | 'admin';
    /** Link each return to the member's own return page. */
    linkReturns?: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = usePage().props;
    const member = tone === 'member';

    return (
        <ul className={cn('space-y-4', !member && 'space-y-0 divide-y')}>
            {items.map((item) => (
                <li
                    key={item.id}
                    className={cn(
                        member
                            ? 'border-b border-gold/10 pb-4 last:border-0 last:pb-0'
                            : 'py-3 first:pt-0 last:pb-0',
                    )}
                >
                    <div className="flex items-start justify-between gap-4">
                        <div>
                            <p
                                className={cn(
                                    member
                                        ? 'text-[15px] text-cream'
                                        : 'text-sm font-medium',
                                )}
                            >
                                {item.name}
                                {item.edition_number
                                    ? ` — Nº ${item.edition_number}`
                                    : ''}
                            </p>
                            {item.sku ? (
                                <p
                                    className={cn(
                                        'mt-1',
                                        member
                                            ? 'font-sans text-[11px] text-stone'
                                            : 'text-xs text-muted-foreground',
                                    )}
                                >
                                    {t('SKU')}: {item.sku}
                                </p>
                            ) : null}
                            <p
                                className={cn(
                                    'mt-1',
                                    member
                                        ? 'font-sans text-[11px] text-stone uppercase'
                                        : 'text-xs text-muted-foreground',
                                )}
                            >
                                {t('Qty')} {item.qty} · {item.unit_price}
                                {item.vat_amount !== null &&
                                    ` · ${t('Incl. VAT')} ${item.vat_amount}`}
                            </p>
                            {(item.bundle_contents?.length ?? 0) > 0 ? (
                                <ul
                                    className={cn(
                                        'mt-2 space-y-0.5',
                                        member
                                            ? 'font-sans text-[11px] text-stone'
                                            : 'text-xs text-muted-foreground',
                                    )}
                                >
                                    <li className="uppercase tracking-[0.12em]">
                                        {t('This set includes')}
                                    </li>
                                    {item.bundle_contents?.map(
                                        (child, index) => (
                                            <li
                                                key={`${child.name}-${index}`}
                                            >
                                                {child.name} × {child.quantity}
                                                {child.sku
                                                    ? ` · ${t('SKU')}: ${child.sku}`
                                                    : ''}
                                            </li>
                                        ),
                                    )}
                                </ul>
                            ) : null}
                        </div>
                        <p
                            className={
                                member
                                    ? 'font-serif text-[20px] text-cream'
                                    : 'text-sm font-medium'
                            }
                        >
                            {item.price}
                        </p>
                    </div>

                    {item.returns.length > 0 ? (
                        <ul className="mt-3 space-y-1.5">
                            {item.returns.map((line) => (
                                <li
                                    key={`${line.return_id}-${line.quantity}`}
                                    className={cn(
                                        'flex flex-wrap items-center gap-x-3 gap-y-1 border-l-2 pl-3 text-xs',
                                        member
                                            ? 'border-gold/40 text-sand'
                                            : 'border-primary/40 text-muted-foreground',
                                    )}
                                >
                                    {linkReturns && line.return_id ? (
                                        <Link
                                            href={`/${locale}/member/returns/${line.return_id}`}
                                            className="font-medium underline-offset-2 hover:underline"
                                        >
                                            {line.number}
                                        </Link>
                                    ) : (
                                        <span className="font-medium">
                                            {line.number}
                                        </span>
                                    )}
                                    <span>
                                        {line.status ? t(line.status) : ''}
                                    </span>
                                    {line.bundle_child_name ? (
                                        <span>{line.bundle_child_name}</span>
                                    ) : null}
                                    <span>
                                        {line.quantity}× · {line.amount}
                                    </span>
                                    {line.edition_number ? (
                                        <span>Nº {line.edition_number}</span>
                                    ) : null}
                                    {line.back_in_stock ? (
                                        <span
                                            className={
                                                member
                                                    ? 'text-gold'
                                                    : 'font-medium text-foreground'
                                            }
                                        >
                                            {t('Back in stock')}
                                        </span>
                                    ) : null}
                                </li>
                            ))}
                        </ul>
                    ) : null}
                </li>
            ))}
        </ul>
    );
}
