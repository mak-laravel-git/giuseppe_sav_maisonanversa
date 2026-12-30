import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { RefundBreakdown } from '@/components/maison/returns/refund-breakdown';
import type { RefundBreakdownData } from '@/components/maison/returns/refund-breakdown';
import { ReturnLinesList } from '@/components/maison/returns/return-lines-list';
import type { ReturnLine } from '@/components/maison/returns/return-lines-list';
import { TrackingNumber } from '@/components/maison/returns/tracking-number';
import {
    MemberPageHeader,
    MemberPanel,
    MemberSectionTitle,
    MemberStatusPill,
} from '@/components/member/member-ui';

type ReturnPayload = {
    id: number;
    number: string;
    status: string;
    status_label: string;
    ship_by: string | null;
    return_address: string;
    reason?: string | null;
    comment?: string | null;
    lines: ReturnLine[];
    can_add_tracking: boolean;
    can_cancel: boolean;
    awaiting_approval?: boolean;
    ship_within_days?: number;
    carrier: string | null;
    tracking_number: string | null;
    refund?: RefundBreakdownData | null;
    carrier_label?: string | null;
    tracking_url?: string | null;
    resolved_at?: string | null;
    payment_method?: string | null;
    is_refunded?: boolean;
    show_ship_instructions?: boolean;
    order: { id: number; reference?: string; label?: string };
};

export default function MemberReturnShow({
    return: orderReturn,
}: {
    return: ReturnPayload;
}) {
    const { t } = useTranslation();
    const { locale } = usePage().props;
    const showShip = orderReturn.show_ship_instructions ?? true;
    const isRefunded = orderReturn.is_refunded ?? false;
    const [editingTracking, setEditingTracking] = useState(
        !orderReturn.tracking_number,
    );

    useEffect(() => {
        if (orderReturn.tracking_number) {
            setEditingTracking(false);
        }
    }, [orderReturn.tracking_number, orderReturn.carrier]);

    const showTrackingForm =
        orderReturn.can_add_tracking &&
        (editingTracking || !orderReturn.tracking_number);

    return (
        <>
            <Head title={orderReturn.number} />
            <div className="mb-6">
                <Link
                    href={`/${locale}/member/orders/${orderReturn.order.id}`}
                    className="font-sans text-[10px] tracking-[0.18em] text-gold uppercase no-underline hover:text-cream"
                >
                    ← {t('Back to order')}
                </Link>
            </div>

            <MemberPageHeader
                eyebrow={t('Return')}
                title={orderReturn.number}
                description={orderReturn.order.reference}
            />

            <div className="mb-6">
                <MemberStatusPill tone="neutral">
                    {t(orderReturn.status_label)}
                </MemberStatusPill>
            </div>

            <MemberPanel className="mb-6">
                <MemberSectionTitle title={t('Items')} />
                <ReturnLinesList lines={orderReturn.lines} />
                {orderReturn.reason ? (
                    <p className="mt-4 font-sans text-sm text-sand">
                        {t('Reason')}: {t(orderReturn.reason)}
                        {orderReturn.comment ? ` — ${orderReturn.comment}` : ''}
                    </p>
                ) : null}
            </MemberPanel>

            <div className="grid gap-6 lg:grid-cols-2">
                <MemberPanel>
                    {isRefunded ? (
                        <>
                            <MemberSectionTitle title={t('Refund completed')} />
                            <p className="text-sand">
                                {t(
                                    'Your refund has been processed. The amount will appear on your account within a few business days.',
                                )}
                            </p>
                            <dl className="mt-4 space-y-2 font-sans text-sm">
                                {orderReturn.refund ? (
                                    <RefundBreakdown
                                        refund={orderReturn.refund}
                                    />
                                ) : null}
                                {orderReturn.resolved_at ? (
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-sand">
                                            {t('Date')}
                                        </dt>
                                        <dd className="text-cream">
                                            {orderReturn.resolved_at}
                                        </dd>
                                    </div>
                                ) : null}
                                {orderReturn.payment_method ? (
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-sand">
                                            {t('Payment method')}
                                        </dt>
                                        <dd className="text-cream">
                                            {t(orderReturn.payment_method)}
                                        </dd>
                                    </div>
                                ) : null}
                            </dl>
                        </>
                    ) : orderReturn.awaiting_approval ? (
                        <>
                            <MemberSectionTitle
                                title={t('Awaiting approval')}
                            />
                            <p className="text-sand">
                                {t(
                                    'Your return request is waiting for approval. You can ship once it is approved.',
                                )}
                            </p>
                        </>
                    ) : showShip ? (
                        <>
                            <MemberSectionTitle title={t('Instructions')} />
                            <p className="text-sand">
                                {t('Ship the item within {{days}} days to:', {
                                    days: orderReturn.ship_within_days ?? 14,
                                })}
                            </p>
                            <p className="mt-2 whitespace-pre-line text-cream">
                                {orderReturn.return_address}
                            </p>
                            {orderReturn.ship_by ? (
                                <p className="mt-4 font-sans text-sm text-gold">
                                    {t('Ship by')} {orderReturn.ship_by}
                                </p>
                            ) : null}
                        </>
                    ) : (
                        <>
                            <MemberSectionTitle title={t('Status')} />
                            <p className="text-sand">
                                {t(orderReturn.status_label)}
                            </p>
                        </>
                    )}
                </MemberPanel>

                <MemberPanel>
                    <MemberSectionTitle title={t('Tracking')} />
                    {orderReturn.awaiting_approval ? (
                        <p className="text-sand">
                            {t('Tracking will be available after approval.')}
                        </p>
                    ) : showTrackingForm ? (
                        <Form
                            action={`/${locale}/member/returns/${orderReturn.id}/tracking`}
                            method="post"
                            className="space-y-3"
                        >
                            <input type="hidden" name="_method" value="patch" />
                            <input
                                name="carrier"
                                placeholder={t('Carrier')}
                                defaultValue={orderReturn.carrier ?? ''}
                                required
                                className="w-full border border-gold/25 bg-choc px-3 py-3 font-sans text-sm text-cream"
                            />
                            <input
                                name="tracking_number"
                                placeholder={t('Tracking number')}
                                defaultValue={orderReturn.tracking_number ?? ''}
                                required
                                className="w-full border border-gold/25 bg-choc px-3 py-3 font-sans text-sm text-cream"
                            />
                            <div className="flex flex-wrap gap-3">
                                <button
                                    type="submit"
                                    className="inline-flex min-h-11 items-center justify-center border border-cream px-5 font-sans text-[10px] tracking-[0.2em] text-cream uppercase"
                                >
                                    {orderReturn.tracking_number
                                        ? t('Save tracking')
                                        : t('Add tracking number')}
                                </button>
                                {orderReturn.tracking_number ? (
                                    <button
                                        type="button"
                                        className="inline-flex min-h-11 items-center justify-center border border-gold/40 px-5 font-sans text-[10px] tracking-[0.2em] text-sand uppercase"
                                        onClick={() =>
                                            setEditingTracking(false)
                                        }
                                    >
                                        {t('Cancel')}
                                    </button>
                                ) : null}
                            </div>
                        </Form>
                    ) : orderReturn.tracking_number ? (
                        <div className="space-y-4">
                            <dl className="space-y-2 font-sans text-sm">
                                <div className="flex justify-between gap-4">
                                    <dt className="text-sand">
                                        {t('Carrier')}
                                    </dt>
                                    <dd className="text-cream">
                                        {orderReturn.carrier_label || '—'}
                                    </dd>
                                </div>
                                <div className="flex justify-between gap-4">
                                    <dt className="text-sand">
                                        {t('Tracking number')}
                                    </dt>
                                    <dd className="break-all text-cream">
                                        <TrackingNumber
                                            number={orderReturn.tracking_number}
                                            url={orderReturn.tracking_url}
                                        />
                                    </dd>
                                </div>
                            </dl>
                            {orderReturn.can_add_tracking ? (
                                <button
                                    type="button"
                                    className="inline-flex min-h-11 items-center justify-center border border-cream px-5 font-sans text-[10px] tracking-[0.2em] text-cream uppercase"
                                    onClick={() => setEditingTracking(true)}
                                >
                                    {t('Edit tracking')}
                                </button>
                            ) : null}
                        </div>
                    ) : (
                        <p className="text-sand">{t('No tracking yet')}</p>
                    )}

                    {orderReturn.can_cancel ? (
                        <button
                            type="button"
                            className="mt-6 font-sans text-[10px] tracking-[0.18em] text-sand uppercase underline"
                            onClick={() =>
                                router.delete(
                                    `/${locale}/member/returns/${orderReturn.id}`,
                                )
                            }
                        >
                            {t('Cancel return')}
                        </button>
                    ) : null}
                </MemberPanel>
            </div>
        </>
    );
}
