import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';

/** What was paid and what went back; amounts are ready to show. */
export type RefundBreakdownData = {
    kind: 'full' | 'deduction' | 'goodwill';
    paid: string | null;
    deduction: string | null;
    refunded: string;
    reason: string | null;
    label: string | null;
};

/**
 * The rows of a refund, for inside a description list: paid, what was kept and
 * why, and what went back. A full refund is one row.
 */
export function RefundBreakdown({
    refund,
    tone = 'member',
}: {
    refund: RefundBreakdownData;
    tone?: 'member' | 'light' | 'admin';
}) {
    const { t } = useTranslation();
    const label = cn(
        tone === 'member' && 'text-sand',
        tone === 'light' && 'text-[#8A7363]',
        tone === 'admin' && 'text-muted-foreground',
    );
    const value = cn(
        'text-right whitespace-nowrap',
        tone === 'member' && 'text-cream',
        tone === 'admin' && 'font-medium',
    );
    const row = 'flex justify-between gap-4';

    return (
        <>
            {refund.paid ? (
                <div className={row}>
                    <dt className={label}>{t('Paid amount')}</dt>
                    <dd className={value}>{refund.paid}</dd>
                </div>
            ) : null}
            {refund.deduction ? (
                <div className={row}>
                    <dt className={label}>
                        {t('Deduction')}
                        {refund.reason ? ` (${refund.reason})` : ''}
                    </dt>
                    <dd className={value}>− {refund.deduction}</dd>
                </div>
            ) : null}
            <div className={row}>
                <dt className={label}>
                    {t('Refunded')}
                    {refund.kind === 'goodwill' && refund.reason
                        ? ` (${refund.reason})`
                        : ''}
                </dt>
                <dd className={cn(value, 'font-medium')}>{refund.refunded}</dd>
            </div>
        </>
    );
}
