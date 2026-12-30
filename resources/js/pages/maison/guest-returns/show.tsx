import { Form, Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { RefundBreakdown } from '@/components/maison/returns/refund-breakdown';
import type { RefundBreakdownData } from '@/components/maison/returns/refund-breakdown';
import { ReturnLinesList } from '@/components/maison/returns/return-lines-list';
import type { ReturnLine } from '@/components/maison/returns/return-lines-list';
import { TrackingNumber } from '@/components/maison/returns/tracking-number';
import { PageHero } from '@/components/maison/ui/page-hero';

type Props = {
    return: {
        id: number;
        number: string;
        status_label: string;
        ship_by: string | null;
        return_address: string;
        reason?: string | null;
        comment?: string | null;
        lines: ReturnLine[];
        can_add_tracking: boolean;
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
        order: { id: number; reference?: string };
        trackingUrl: string;
    };
};

export default function GuestReturnShow({ return: orderReturn }: Props) {
    const { t } = useTranslation();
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
            <PageHero
                eyebrow={t('Return')}
                title={orderReturn.number}
                subtitle={orderReturn.order.reference}
            />

            <section className="bg-cream px-[6vw] py-16 text-choc">
                <div className="mx-auto mb-8 max-w-4xl border border-choc/15 bg-white px-6 py-6">
                    <p className="mb-3 font-sans text-[10px] tracking-[0.2em] text-[#8A7363] uppercase">
                        {t('Items')}
                    </p>
                    <ReturnLinesList lines={orderReturn.lines} tone="light" />
                    {orderReturn.reason ? (
                        <p className="mt-4 font-sans text-sm text-[#5C4A3D]">
                            {t('Reason')}: {t(orderReturn.reason)}
                            {orderReturn.comment
                                ? ` — ${orderReturn.comment}`
                                : ''}
                        </p>
                    ) : null}
                </div>
                <div className="mx-auto grid max-w-4xl gap-8 lg:grid-cols-2">
                    <div className="border border-choc/15 bg-white px-6 py-6">
                        <p className="font-sans text-[10px] tracking-[0.2em] text-[#8A7363] uppercase">
                            {t('Status')}
                        </p>
                        <p className="mt-2 font-medium">
                            {t(orderReturn.status_label)}
                        </p>

                        {isRefunded ? (
                            <>
                                <p className="mt-6 font-sans text-[10px] tracking-[0.2em] text-[#8A7363] uppercase">
                                    {t('Refund completed')}
                                </p>
                                <p className="mt-3 text-[#5C4A3D]">
                                    {t(
                                        'Your refund has been processed. The amount will appear on your account within a few business days.',
                                    )}
                                </p>
                                <dl className="mt-4 space-y-2 font-sans text-sm">
                                    {orderReturn.refund ? (
                                        <RefundBreakdown
                                            refund={orderReturn.refund}
                                            tone="light"
                                        />
                                    ) : null}
                                    {orderReturn.resolved_at ? (
                                        <div className="flex justify-between gap-4">
                                            <dt className="text-[#8A7363]">
                                                {t('Date')}
                                            </dt>
                                            <dd>{orderReturn.resolved_at}</dd>
                                        </div>
                                    ) : null}
                                    {orderReturn.payment_method ? (
                                        <div className="flex justify-between gap-4">
                                            <dt className="text-[#8A7363]">
                                                {t('Payment method')}
                                            </dt>
                                            <dd>
                                                {t(orderReturn.payment_method)}
                                            </dd>
                                        </div>
                                    ) : null}
                                </dl>
                            </>
                        ) : orderReturn.awaiting_approval ? (
                            <>
                                <p className="mt-6 font-sans text-[10px] tracking-[0.2em] text-[#8A7363] uppercase">
                                    {t('Awaiting approval')}
                                </p>
                                <p className="mt-3 text-[#5C4A3D]">
                                    {t(
                                        'Your return request is waiting for approval. You can ship once it is approved.',
                                    )}
                                </p>
                            </>
                        ) : showShip ? (
                            <>
                                <p className="mt-6 font-sans text-[10px] tracking-[0.2em] text-[#8A7363] uppercase">
                                    {t('Instructions')}
                                </p>
                                <p className="mt-3 text-[#5C4A3D]">
                                    {t(
                                        'Ship the item within {{days}} days to:',
                                        {
                                            days:
                                                orderReturn.ship_within_days ??
                                                14,
                                        },
                                    )}
                                </p>
                                <p className="mt-2 whitespace-pre-line text-choc">
                                    {orderReturn.return_address}
                                </p>
                                {orderReturn.ship_by ? (
                                    <p className="mt-4 font-sans text-sm text-[#8A6A3B]">
                                        {t('Ship by')} {orderReturn.ship_by}
                                    </p>
                                ) : null}
                            </>
                        ) : null}
                    </div>

                    <div className="border border-choc/15 bg-white px-6 py-6">
                        <p className="font-sans text-[10px] tracking-[0.2em] text-[#8A7363] uppercase">
                            {t('Tracking')}
                        </p>
                        {orderReturn.awaiting_approval ? (
                            <p className="mt-4 text-[#5C4A3D]">
                                {t(
                                    'Tracking will be available after approval.',
                                )}
                            </p>
                        ) : showTrackingForm ? (
                            <Form
                                action={orderReturn.trackingUrl}
                                method="post"
                                className="mt-4 space-y-3"
                            >
                                <input
                                    type="hidden"
                                    name="_method"
                                    value="patch"
                                />
                                <input
                                    name="carrier"
                                    placeholder={t('Carrier')}
                                    defaultValue={orderReturn.carrier ?? ''}
                                    required
                                    className="w-full border border-choc/20 bg-cream px-3 py-3 font-sans text-sm"
                                />
                                <input
                                    name="tracking_number"
                                    placeholder={t('Tracking number')}
                                    defaultValue={
                                        orderReturn.tracking_number ?? ''
                                    }
                                    required
                                    className="w-full border border-choc/20 bg-cream px-3 py-3 font-sans text-sm"
                                />
                                <div className="flex flex-wrap gap-3">
                                    <button
                                        type="submit"
                                        className="inline-flex min-h-11 items-center justify-center border border-choc px-5 font-sans text-[10px] tracking-[0.2em] text-choc uppercase"
                                    >
                                        {orderReturn.tracking_number
                                            ? t('Save tracking')
                                            : t('Add tracking number')}
                                    </button>
                                    {orderReturn.tracking_number ? (
                                        <button
                                            type="button"
                                            className="inline-flex min-h-11 items-center justify-center border border-choc/30 px-5 font-sans text-[10px] tracking-[0.2em] text-[#8A7363] uppercase"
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
                            <div className="mt-4 space-y-4">
                                <dl className="space-y-2 font-sans text-sm">
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-[#8A7363]">
                                            {t('Carrier')}
                                        </dt>
                                        <dd>
                                            {orderReturn.carrier_label || '—'}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-4">
                                        <dt className="text-[#8A7363]">
                                            {t('Tracking number')}
                                        </dt>
                                        <dd className="break-all">
                                            <TrackingNumber
                                                number={
                                                    orderReturn.tracking_number
                                                }
                                                url={orderReturn.tracking_url}
                                            />
                                        </dd>
                                    </div>
                                </dl>
                                {orderReturn.can_add_tracking ? (
                                    <button
                                        type="button"
                                        className="inline-flex min-h-11 items-center justify-center border border-choc px-5 font-sans text-[10px] tracking-[0.2em] text-choc uppercase"
                                        onClick={() => setEditingTracking(true)}
                                    >
                                        {t('Edit tracking')}
                                    </button>
                                ) : null}
                            </div>
                        ) : (
                            <p className="mt-4 text-[#5C4A3D]">
                                {t('No tracking yet')}
                            </p>
                        )}
                    </div>
                </div>
            </section>
        </>
    );
}
