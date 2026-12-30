import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { OrderItemHistory } from '@/components/maison/returns/order-item-history';
import { TrackingNumber } from '@/components/maison/returns/tracking-number';
import {
    MemberPageHeader,
    MemberPanel,
    MemberSectionTitle,
    MemberStatusPill,
} from '@/components/member/member-ui';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';

import type { OrderItemLine } from '@/types/order';

type OrderDetail = {
    id: string;
    reference?: string;
    label: string;
    date: string;
    amount: string;
    status: string;
    status_key: string;
    method: string;
    summary: string;
    items: OrderItemLine[];
    shipping?: {
        line1: string;
        line2?: string | null;
        city: string;
        postal_code: string;
        country: string;
    };
    payment: { refunded: string | null } | null;
    tracking: { carrier: string; number: string; url: string | null } | null;
    timeline: { label: string; at: string; done: boolean }[];
    events?: {
        id: string;
        status: string;
        message: string | null;
        at: string;
    }[];
    cancellation: { at: string; amount: string } | null;
};

type ReturnsState = {
    can_cancel: boolean;
    can_return: boolean;
    period_ended: boolean;
    request_deadline: string | null;
    open_return: {
        id: number;
        number: string;
        status: string;
        status_label: string;
    } | null;
};

export default function MemberOrderShow({
    order,
    returns,
}: {
    order: OrderDetail;
    returns?: ReturnsState;
}) {
    const { t } = useTranslation();
    const { locale } = usePage().props;

    return (
        <>
            <Head title={`${t('Order')} ${order.reference ?? order.id}`} />
            <div className="mb-6">
                <Link
                    href={`/${locale}/member/orders`}
                    className="font-sans text-[10px] tracking-[0.18em] text-gold uppercase no-underline hover:text-cream"
                >
                    ← {t('Back to orders')}
                </Link>
            </div>

            <MemberPageHeader
                eyebrow={t('Order detail')}
                title={order.label}
                description={order.summary}
            />

            <div className="mb-6 flex flex-wrap items-center gap-3">
                <MemberStatusPill
                    tone={
                        ['paid', 'processing', 'shipped', 'delivered'].includes(
                            order.status_key,
                        )
                            ? 'success'
                            : 'neutral'
                    }
                >
                    {order.status}
                </MemberStatusPill>
                <p className="font-sans text-[11px] tracking-[0.14em] text-sand uppercase">
                    {order.reference ?? order.id}
                </p>
                <p className="font-sans text-[11px] tracking-[0.14em] text-stone uppercase">
                    {order.date}
                </p>
            </div>

            {order.cancellation ? (
                <MemberPanel className="mb-6">
                    <MemberSectionTitle title={t('Order cancelled')} />
                    <p className="text-[14px] text-sand">
                        {t(
                            'You cancelled this order on {{date}}. We refunded {{amount}} to your original payment method. Depending on your bank, it takes 5 to 10 business days to appear.',
                            {
                                date: order.cancellation.at,
                                amount: order.cancellation.amount,
                            },
                        )}
                    </p>
                </MemberPanel>
            ) : null}

            {returns && !order.cancellation ? (
                <MemberPanel className="mb-6">
                    <MemberSectionTitle title={t('Return')} />
                    {returns.can_cancel ? (
                        <CancelOrderButton
                            url={`/${locale}/member/orders/${order.id}/cancel`}
                            amount={order.amount}
                        />
                    ) : null}
                    {returns.can_return ? (
                        <div className="space-y-3">
                            {returns.request_deadline ? (
                                <p className="font-sans text-sm text-sand">
                                    {t('Returns accepted until {{date}}', {
                                        date: returns.request_deadline,
                                    })}
                                </p>
                            ) : null}
                            <Link
                                href={`/${locale}/member/orders/${order.id}/returns/create`}
                                className="inline-flex min-h-11 items-center justify-center border border-cream px-5 font-sans text-[10px] tracking-[0.2em] text-cream uppercase no-underline"
                            >
                                {t('Returns')}
                            </Link>
                        </div>
                    ) : null}
                    {returns.open_return ? (
                        <div className="space-y-3">
                            <p className="text-cream">
                                {t(returns.open_return.status_label)} ·{' '}
                                {returns.open_return.number}
                            </p>
                            <Link
                                href={`/${locale}/member/returns/${returns.open_return.id}`}
                                className="inline-flex min-h-11 items-center justify-center border border-cream px-5 font-sans text-[10px] tracking-[0.2em] text-cream uppercase no-underline"
                            >
                                {t('Add tracking number')}
                            </Link>
                        </div>
                    ) : null}
                    {returns.period_ended ? (
                        <div className="space-y-2">
                            <p className="text-sand">
                                {t(
                                    'The return window for this order has ended.',
                                )}
                            </p>
                            <Link
                                href={`/${locale}/contact`}
                                className="font-sans text-[10px] tracking-[0.18em] text-gold uppercase"
                            >
                                {t('Issue with your product? Contact us')}
                            </Link>
                        </div>
                    ) : null}
                </MemberPanel>
            ) : null}

            <div className="grid gap-6 lg:grid-cols-5">
                <MemberPanel className="lg:col-span-3">
                    <MemberSectionTitle title={t('Line items')} />
                    <OrderItemHistory items={order.items} linkReturns />
                    <div className="mt-6 flex items-center justify-between border-t border-gold/20 pt-4">
                        <p className="font-sans text-[10px] tracking-[0.18em] text-gold uppercase">
                            {t('Total')}
                        </p>
                        <p className="font-serif text-[28px] text-cream">
                            {order.amount}
                        </p>
                    </div>
                </MemberPanel>

                <div className="space-y-6 lg:col-span-2">
                    <MemberPanel>
                        <MemberSectionTitle title={t('Payment')} />
                        <dl className="space-y-3 text-[14px]">
                            <div>
                                <dt className="font-sans text-[9px] tracking-[0.18em] text-gold uppercase">
                                    {t('Method')}
                                </dt>
                                <dd className="mt-1 text-cream">
                                    {order.method}
                                </dd>
                            </div>
                            <div>
                                <dt className="font-sans text-[9px] tracking-[0.18em] text-gold uppercase">
                                    {t('Amount')}
                                </dt>
                                <dd className="mt-1 font-serif text-[22px] text-cream">
                                    {order.amount}
                                </dd>
                            </div>
                            {order.payment?.refunded ? (
                                <div>
                                    <dt className="font-sans text-[9px] tracking-[0.18em] text-gold uppercase">
                                        {t('Refunded')}
                                    </dt>
                                    <dd className="mt-1 font-serif text-[22px] text-cream">
                                        {order.payment.refunded}
                                    </dd>
                                </div>
                            ) : null}
                        </dl>
                    </MemberPanel>

                    {order.tracking ? (
                        <MemberPanel>
                            <MemberSectionTitle title={t('Your parcel')} />
                            <dl className="space-y-3 text-[14px]">
                                <div>
                                    <dt className="font-sans text-[9px] tracking-[0.18em] text-gold uppercase">
                                        {t('Carrier')}
                                    </dt>
                                    <dd className="mt-1 text-cream">
                                        {order.tracking.carrier}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="font-sans text-[9px] tracking-[0.18em] text-gold uppercase">
                                        {t('Tracking number')}
                                    </dt>
                                    <dd className="mt-1 break-all text-cream">
                                        <TrackingNumber
                                            number={order.tracking.number}
                                            url={order.tracking.url}
                                        />
                                    </dd>
                                </div>
                            </dl>
                            {order.tracking.url ? (
                                <a
                                    href={order.tracking.url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="mt-4 inline-flex min-h-11 items-center justify-center border border-cream px-5 font-sans text-[10px] tracking-[0.2em] text-cream uppercase no-underline"
                                >
                                    {t('Track your parcel')}
                                </a>
                            ) : null}
                        </MemberPanel>
                    ) : null}

                    {order.shipping && (
                        <MemberPanel>
                            <MemberSectionTitle title={t('Shipping address')} />
                            <p className="text-[14px] text-sand">
                                {order.shipping.line1}
                                {order.shipping.line2
                                    ? `, ${order.shipping.line2}`
                                    : ''}
                                <br />
                                {order.shipping.postal_code}{' '}
                                {order.shipping.city}
                                <br />
                                {order.shipping.country}
                            </p>
                        </MemberPanel>
                    )}
                </div>
            </div>

            <MemberPanel className="mt-6">
                <MemberSectionTitle title={t('Timeline')} />
                <ol className="space-y-4">
                    {order.timeline.map((step) => (
                        <li key={step.label} className="flex items-start gap-4">
                            <span
                                aria-hidden="true"
                                className={
                                    step.done
                                        ? 'mt-1.5 size-2.5 shrink-0 bg-gold'
                                        : 'mt-1.5 size-2.5 shrink-0 border border-gold/40'
                                }
                            />
                            <div>
                                <p className="text-[15px] text-cream">
                                    {step.label}
                                </p>
                                <p className="mt-0.5 font-sans text-[11px] tracking-[0.12em] text-stone uppercase">
                                    {step.at || '—'}
                                </p>
                            </div>
                        </li>
                    ))}
                </ol>
            </MemberPanel>

            {order.events && order.events.length > 0 && (
                <MemberPanel className="mt-6">
                    <MemberSectionTitle title={t('Updates')} />
                    <ul className="space-y-4">
                        {order.events.map((event) => (
                            <li
                                key={event.id}
                                className="border-b border-gold/10 pb-4 last:border-0 last:pb-0"
                            >
                                <div className="flex items-center justify-between gap-3">
                                    <p className="font-sans text-[11px] tracking-[0.14em] text-gold uppercase">
                                        {event.status}
                                    </p>
                                    <p className="font-sans text-[11px] text-stone">
                                        {event.at}
                                    </p>
                                </div>
                                <p className="mt-2 text-[14px] text-sand">
                                    {event.message || '—'}
                                </p>
                            </li>
                        ))}
                    </ul>
                </MemberPanel>
            )}
        </>
    );
}

/** Cancelling refunds the order at once, so it asks first. */
function CancelOrderButton({ url, amount }: { url: string; amount: string }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    function cancelOrder(): void {
        router.post(
            url,
            {},
            {
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setOpen(false);
                },
            },
        );
    }

    return (
        <AlertDialog open={open} onOpenChange={setOpen}>
            <AlertDialogTrigger asChild>
                <button
                    type="button"
                    className="inline-flex min-h-11 items-center justify-center border border-cream px-5 font-sans text-[10px] tracking-[0.2em] text-cream uppercase"
                >
                    {t('Cancel order')}
                </button>
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {t('Cancel this order?')}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {t(
                            'We refund {{amount}} to your original payment method. If your order has an edition number, it becomes available to others again. This cannot be undone.',
                            { amount },
                        )}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={processing}>
                        {t('Keep order')}
                    </AlertDialogCancel>
                    <Button
                        variant="destructive"
                        disabled={processing}
                        onClick={cancelOrder}
                    >
                        {processing ? t('Working...') : t('Cancel order')}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
