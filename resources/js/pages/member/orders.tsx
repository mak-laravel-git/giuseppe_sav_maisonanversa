import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    MemberPageHeader,
    MemberPanel,
    MemberStatusPill,
} from '@/components/member/member-ui';

type OrderSummaryItem = {
    name: string;
    qty: number;
    edition_number: string | null;
    sku?: string | null;
};

type Order = {
    id: string;
    reference?: string;
    label: string;
    items?: OrderSummaryItem[];
    date: string;
    amount: string;
    status: string;
    status_key: string;
    method: string;
};

function orderDetailHref(locale: string, orderId: string): string {
    return `/${locale}/member/orders/${orderId}`;
}

function OrderItemNames({ items }: { items: OrderSummaryItem[] }) {
    const { t } = useTranslation();

    if (items.length < 2) {
        return null;
    }

    return (
        <ul className="mt-2 space-y-0.5 font-sans text-[12px] text-sand">
            {items.map((item, index) => (
                <li key={`${item.name}-${index}`}>
                    {item.qty > 1 ? `${item.qty} × ` : ''}
                    {item.name}
                    {item.edition_number ? ` — Nº ${item.edition_number}` : ''}
                    {item.sku ? ` — ${t('SKU')}: ${item.sku}` : ''}
                </li>
            ))}
        </ul>
    );
}

const orderReferenceLinkClassName =
    'font-sans text-[12px] text-sand underline-offset-2 no-underline transition-colors hover:text-gold hover:underline';

export default function MemberOrders({ orders }: { orders: Order[] }) {
    const { t } = useTranslation();
    const { locale } = usePage().props;

    return (
        <>
            <Head title={t('Orders')} />
            <MemberPageHeader
                eyebrow={t('Account')}
                title={t('Orders & payments')}
                description={t(
                    'Your purchases, payments and shipping status in one overview.',
                )}
            />

            <MemberPanel className="p-0 md:overflow-x-auto">
                <div className="divide-y divide-gold/10 md:hidden">
                    {orders.map((order) => (
                        <div key={order.id} className="space-y-3 px-5 py-5">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="text-[15px] text-cream">
                                        {order.label}
                                    </p>
                                    <OrderItemNames items={order.items ?? []} />
                                    <p className="mt-1 font-sans text-[11px] text-stone">
                                        <Link
                                            href={orderDetailHref(
                                                locale,
                                                order.id,
                                            )}
                                            className="text-sand no-underline underline-offset-2 transition-colors hover:text-gold hover:underline"
                                        >
                                            {order.reference ?? order.id}
                                        </Link>{' '}
                                        · {order.method}
                                    </p>
                                </div>
                                <p className="shrink-0 font-serif text-[18px] text-cream">
                                    {order.amount}
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-3">
                                    <MemberStatusPill
                                        tone={
                                            order.status_key === 'paid'
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {order.status}
                                    </MemberStatusPill>
                                    <p className="text-[13px] text-sand">
                                        {order.date}
                                    </p>
                                </div>
                                <Link
                                    href={orderDetailHref(locale, order.id)}
                                    className="inline-flex min-h-9 items-center border border-gold/40 px-3 font-sans text-[10px] tracking-[0.16em] text-gold uppercase no-underline transition-colors hover:bg-gold hover:text-choc"
                                >
                                    {t('View')}
                                </Link>
                            </div>
                        </div>
                    ))}
                </div>

                <table className="hidden w-full min-w-180 text-left md:table">
                    <thead>
                        <tr className="border-b border-gold/20 font-sans text-[9px] tracking-[0.2em] text-gold uppercase">
                            <th className="px-6 py-4 font-medium">
                                {t('Reference')}
                            </th>
                            <th className="px-6 py-4 font-medium">
                                {t('Item')}
                            </th>
                            <th className="px-6 py-4 font-medium">
                                {t('Date')}
                            </th>
                            <th className="px-6 py-4 font-medium">
                                {t('Amount')}
                            </th>
                            <th className="px-6 py-4 font-medium">
                                {t('Status')}
                            </th>
                            <th className="px-6 py-4 text-right font-medium">
                                {t('Action')}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        {orders.map((order) => (
                            <tr
                                key={order.id}
                                className="border-b border-gold/10 last:border-0"
                            >
                                <td className="px-6 py-4">
                                    <Link
                                        href={orderDetailHref(locale, order.id)}
                                        className={orderReferenceLinkClassName}
                                    >
                                        {order.reference ?? order.id}
                                    </Link>
                                </td>
                                <td className="px-6 py-4">
                                    <p className="text-[15px] text-cream">
                                        {order.label}
                                    </p>
                                    <OrderItemNames items={order.items ?? []} />
                                    <p className="font-sans text-[11px] text-stone">
                                        {order.method}
                                    </p>
                                </td>
                                <td className="px-6 py-4 text-[14px] text-sand">
                                    {order.date}
                                </td>
                                <td className="px-6 py-4 font-serif text-[18px] text-cream">
                                    {order.amount}
                                </td>
                                <td className="px-6 py-4">
                                    <MemberStatusPill
                                        tone={
                                            order.status_key === 'paid'
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {order.status}
                                    </MemberStatusPill>
                                </td>
                                <td className="px-6 py-4 text-right">
                                    <Link
                                        href={orderDetailHref(locale, order.id)}
                                        className="inline-flex min-h-9 items-center border border-gold/40 px-3 font-sans text-[10px] tracking-[0.16em] text-gold uppercase no-underline transition-colors hover:bg-gold hover:text-choc"
                                    >
                                        {t('View')}
                                    </Link>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </MemberPanel>
        </>
    );
}
