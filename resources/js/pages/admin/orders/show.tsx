import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Printer, ReceiptText } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminDatePicker } from '@/components/admin/admin-date-picker';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { ConfirmDeleteDialog } from '@/components/admin/confirm-delete-dialog';
import { OrderShipment } from '@/components/admin/order-shipment';
import type { OrderTracking } from '@/components/admin/order-shipment';
import { OrderTrackingFields } from '@/components/admin/order-tracking-fields';
import type {
    CarrierOption,
    TrackingDetails,
} from '@/components/admin/order-tracking-fields';
import InputError from '@/components/input-error';
import { OrderItemHistory } from '@/components/maison/returns/order-item-history';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import customers from '@/routes/admin/customers';
import orders from '@/routes/admin/orders';
import type { OrderItemLine } from '@/types/order';

interface TimelineItem {
    label: string;
    at: string;
    done: boolean;
    status_key?: string;
}

interface OrderEvent {
    id: string;
    status: string;
    status_key: string;
    message: string | null;
    at: string;
}

interface Order {
    id: string;
    reference?: string;
    customer: string;
    user_id?: number | null;
    label: string;
    date: string;
    amount: string;
    status: string;
    status_key: string;
    summary: string;
    delivered_on?: string | null;
    is_shipped: boolean;
    tracking: OrderTracking | null;
    tracking_details: TrackingDetails;
    items: OrderItemLine[];
    billing?: { name: string; email: string; phone?: string; address?: string };
    shipping?: {
        line1: string;
        line2?: string | null;
        city: string;
        postal_code: string;
        country: string;
    };
    gift?: { is_gift: boolean; message: string | null };
    payment?: {
        id: string;
        status: string;
        status_key: string;
        provider: string;
        stripe_checkout_session_id: string | null;
        stripe_payment_intent_id: string | null;
        amount: string;
        refunded: string | null;
    } | null;
    timeline?: TimelineItem[];
    events?: OrderEvent[];
    cancellation: { at: string; amount: string; editions: string[] } | null;
}

export default function ShowOrder({
    order,
    carriers,
}: {
    order: Order;
    carriers: CarrierOption[];
}) {
    const { t } = useTranslation();
    const form = useForm({
        status: 'processing' as
            | 'processing'
            | 'shipped'
            | 'delivered'
            | 'refunded'
            | 'canceled',
        message: '',
        ...order.tracking_details,
    });
    const [otherCarrier, setOtherCarrier] = useState(false);
    const deliveryForm = useForm({
        delivered_on: order.delivered_on ?? '',
    });

    const canProcess = order.status_key === 'paid';
    const canShip = ['paid', 'processing'].includes(order.status_key);
    const canDeliver = order.status_key === 'shipped';
    const canCancel = order.status_key === 'incomplete';
    const canRefund = ![
        'refunded',
        'canceled',
        'failed',
        'incomplete',
    ].includes(order.status_key);

    const submitStatus = (
        status:
            | 'processing'
            | 'shipped'
            | 'delivered'
            | 'refunded'
            | 'canceled',
    ) => {
        router.patch(
            orders.update({
                locale: wayfinderLocale(),
                order: Number(order.id),
            }).url,
            {
                status,
                message: form.data.message,
                ...(status === 'shipped'
                    ? {
                          carrier: form.data.carrier,
                          tracking_number: form.data.tracking_number,
                          tracking_url: form.data.tracking_url,
                      }
                    : {}),
            },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    // The next update needs a message of its own.
                    form.reset('message');
                    form.clearErrors();
                    deliveryForm.setData(
                        'delivered_on',
                        (page.props.order as Order | undefined)?.delivered_on ??
                            '',
                    );
                },
                onError: (errors) => {
                    form.clearErrors();
                    form.setError(errors);
                },
            },
        );
    };

    return (
        <>
            <Head title={order.reference ?? order.id} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={order.reference ?? order.id}
                    description={order.summary}
                    icon={ReceiptText}
                >
                    <Button variant="outline" asChild>
                        <a
                            href={
                                orders.packingSlip({
                                    locale: wayfinderLocale(),
                                    order: Number(order.id),
                                }).url
                            }
                            target="_blank"
                            rel="noopener"
                        >
                            <Printer className="h-4 w-4" /> {t('Packing slip')}
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={orders.index(wayfinderLocale())}>
                            <ArrowLeft className="h-4 w-4" />{' '}
                            {t('Back to orders')}
                        </Link>
                    </Button>
                </AdminPageHeader>

                {order.cancellation ? (
                    <div
                        role="status"
                        className="rounded-xl border border-amber-300 bg-amber-50 p-6 text-sm text-amber-950 shadow-sm dark:border-amber-800 dark:bg-amber-950 dark:text-amber-50"
                    >
                        <h2 className="mb-1 font-semibold">
                            {t('Cancelled by customer')} ·{' '}
                            {order.cancellation.at}
                        </h2>
                        <p>
                            {t(
                                '{{amount}} was refunded through Stripe automatically. You do not need to do anything.',
                                { amount: order.cancellation.amount },
                            )}
                        </p>
                        {order.cancellation.editions.length > 0 ? (
                            <p className="mt-1">
                                {t('Edition number available again')}:{' '}
                                {order.cancellation.editions
                                    .map((number) => `Nº ${number}`)
                                    .join(', ')}
                            </p>
                        ) : null}
                    </div>
                ) : null}

                <div className="rounded-xl border bg-card p-6 shadow-sm">
                    <h2 className="mb-3 text-sm font-semibold">
                        {t('Update status')}
                    </h2>
                    <div className="mb-3 space-y-2">
                        <Label htmlFor="order-message">
                            {t('Message for the buyer')}
                        </Label>
                        <Textarea
                            id="order-message"
                            value={form.data.message}
                            onChange={(event) =>
                                form.setData('message', event.target.value)
                            }
                            rows={3}
                            placeholder={t(
                                'Short update the buyer will see by email and in the dashboard…',
                            )}
                        />
                        <InputError message={form.errors.message} />
                        <InputError message={form.errors.status} />
                    </div>
                    {canShip ? (
                        <div className="mb-4 space-y-3 rounded-lg border p-4">
                            <div>
                                <h3 className="text-sm font-medium">
                                    {t('Shipment')}
                                </h3>
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        'Used when you mark the order as shipped. The customer gets a link to follow the parcel.',
                                    )}
                                </p>
                            </div>
                            <OrderTrackingFields
                                idPrefix="ship"
                                values={form.data}
                                errors={form.errors}
                                carriers={carriers}
                                otherCarrier={otherCarrier}
                                onOtherCarrierChange={setOtherCarrier}
                                onChange={(field, value) =>
                                    form.setData(field, value)
                                }
                            />
                        </div>
                    ) : null}
                    <div className="flex flex-wrap gap-2">
                        {canProcess && (
                            <Button
                                type="button"
                                disabled={form.processing}
                                onClick={() => submitStatus('processing')}
                            >
                                {t('Mark as processing')}
                            </Button>
                        )}
                        {canShip && form.data.tracking_number.trim() !== '' && (
                            <Button
                                type="button"
                                disabled={form.processing}
                                onClick={() => submitStatus('shipped')}
                            >
                                {t('Mark as shipped')}
                            </Button>
                        )}
                        {canShip && form.data.tracking_number.trim() === '' && (
                            <ConfirmDeleteDialog
                                title={t('Ship without a tracking number?')}
                                description={t(
                                    'The customer cannot follow the parcel. You can still add the tracking number later.',
                                )}
                                confirmLabel={t('Mark as shipped')}
                                processing={form.processing}
                                onConfirm={() => submitStatus('shipped')}
                            >
                                <Button
                                    type="button"
                                    disabled={form.processing}
                                >
                                    {t('Mark as shipped')}
                                </Button>
                            </ConfirmDeleteDialog>
                        )}
                        {canDeliver && (
                            <Button
                                type="button"
                                variant="secondary"
                                disabled={form.processing}
                                onClick={() => submitStatus('delivered')}
                            >
                                {t('Mark as delivered')}
                            </Button>
                        )}
                        {canCancel && (
                            <Button
                                type="button"
                                variant="destructive"
                                disabled={form.processing}
                                onClick={() => submitStatus('canceled')}
                            >
                                {t('Mark as canceled')}
                            </Button>
                        )}
                        {canRefund && (
                            <ConfirmDeleteDialog
                                title={t('Confirm refund')}
                                description={t(
                                    'Refund {{amount}} to the customer?',
                                    { amount: order.amount },
                                )}
                                confirmLabel={t('Mark as refunded')}
                                processing={form.processing}
                                onConfirm={() => submitStatus('refunded')}
                            >
                                <Button
                                    type="button"
                                    variant="destructive"
                                    disabled={form.processing}
                                >
                                    {t('Mark as refunded')}
                                </Button>
                            </ConfirmDeleteDialog>
                        )}
                    </div>
                </div>

                {order.is_shipped ? (
                    <OrderShipment
                        orderId={Number(order.id)}
                        tracking={order.tracking}
                        details={order.tracking_details}
                        carriers={carriers}
                    />
                ) : null}

                <div className="rounded-xl border bg-card p-6 shadow-sm">
                    <h2 className="mb-3 text-sm font-semibold">
                        {t('Delivery date')}
                    </h2>
                    <p className="mb-3 text-sm text-muted-foreground">
                        {t(
                            'Used for the 14-day withdrawal window and Founding Circle inscription. No automatic carrier feed — set or correct manually.',
                        )}
                    </p>
                    <form
                        className="flex flex-wrap items-end gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            deliveryForm.patch(
                                orders.deliveredOn({
                                    locale: wayfinderLocale(),
                                    order: Number(order.id),
                                }).url,
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <div className="space-y-2">
                            <Label htmlFor="delivered-on">
                                {t('Delivered on')}
                            </Label>
                            <AdminDatePicker
                                id="delivered-on"
                                value={deliveryForm.data.delivered_on}
                                onChange={(next) =>
                                    deliveryForm.setData('delivered_on', next)
                                }
                            />
                            <InputError
                                message={deliveryForm.errors.delivered_on}
                            />
                        </div>
                        <Button
                            type="submit"
                            variant="secondary"
                            disabled={deliveryForm.processing}
                        >
                            {t('Save')}
                        </Button>
                    </form>
                </div>

                <div className="grid w-full gap-6 lg:grid-cols-3">
                    <div className="space-y-6 lg:col-span-2">
                        <div className="rounded-xl border bg-card p-6 shadow-sm">
                            <h2 className="mb-4 text-sm font-semibold">
                                {t('Order items')}
                            </h2>
                            <OrderItemHistory
                                items={order.items}
                                tone="admin"
                            />
                        </div>
                        {order.timeline && order.timeline.length > 0 && (
                            <div className="rounded-xl border bg-card p-6 shadow-sm">
                                <h2 className="mb-4 text-sm font-semibold">
                                    {t('Timeline')}
                                </h2>
                                <ol className="space-y-3">
                                    {order.timeline.map((item) => (
                                        <li
                                            key={item.label}
                                            className="flex items-start justify-between gap-3 text-sm"
                                        >
                                            <span
                                                className={
                                                    item.done
                                                        ? 'font-medium'
                                                        : 'text-muted-foreground'
                                                }
                                            >
                                                {item.label}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {item.at || '—'}
                                            </span>
                                        </li>
                                    ))}
                                </ol>
                            </div>
                        )}
                        {order.events && order.events.length > 0 && (
                            <div className="rounded-xl border bg-card p-6 shadow-sm">
                                <h2 className="mb-4 text-sm font-semibold">
                                    {t('Messages')}
                                </h2>
                                <ul className="space-y-4">
                                    {order.events.map((event) => (
                                        <li
                                            key={event.id}
                                            className="border-b pb-3 last:border-0 last:pb-0"
                                        >
                                            <div className="mb-1 flex items-center justify-between gap-2">
                                                <Badge variant="outline">
                                                    {event.status}
                                                </Badge>
                                                <span className="text-xs text-muted-foreground">
                                                    {event.at}
                                                </span>
                                            </div>
                                            <p className="text-sm">
                                                {event.message || '—'}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </div>
                    <div className="space-y-6">
                        <div className="rounded-xl border bg-card p-6 shadow-sm">
                            <h2 className="mb-4 text-sm font-semibold">
                                {t('Status')}
                            </h2>
                            <Badge>{order.status}</Badge>
                            <p className="mt-3 text-sm text-muted-foreground">
                                {order.date} · {order.amount}
                            </p>
                        </div>
                        {order.payment && (
                            <div className="rounded-xl border bg-card p-6 shadow-sm">
                                <h2 className="mb-4 text-sm font-semibold">
                                    {t('Payment')}
                                </h2>
                                <dl className="space-y-2 text-sm">
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('Payment status')}
                                        </dt>
                                        <dd>
                                            <Badge variant="secondary">
                                                {order.payment.status}
                                            </Badge>
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('Amount')}
                                        </dt>
                                        <dd>{order.payment.amount}</dd>
                                    </div>
                                    {order.payment.refunded ? (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                {t('Refunded')}
                                            </dt>
                                            <dd>{order.payment.refunded}</dd>
                                        </div>
                                    ) : null}
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('Provider')}
                                        </dt>
                                        <dd className="capitalize">
                                            {order.payment.provider}
                                        </dd>
                                    </div>
                                    {order.payment
                                        .stripe_checkout_session_id && (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                {t('Stripe session')}
                                            </dt>
                                            <dd className="font-mono text-xs break-all">
                                                {
                                                    order.payment
                                                        .stripe_checkout_session_id
                                                }
                                            </dd>
                                        </div>
                                    )}
                                    {order.payment.stripe_payment_intent_id && (
                                        <div>
                                            <dt className="text-muted-foreground">
                                                {t('Stripe payment intent')}
                                            </dt>
                                            <dd className="font-mono text-xs break-all">
                                                {
                                                    order.payment
                                                        .stripe_payment_intent_id
                                                }
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                            </div>
                        )}
                        {order.billing && (
                            <div className="rounded-xl border bg-card p-6 shadow-sm">
                                <h2 className="mb-4 text-sm font-semibold">
                                    {t('Buyer')}
                                </h2>
                                <dl className="space-y-2 text-sm">
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('Name')}
                                        </dt>
                                        <dd>
                                            {order.user_id ? (
                                                <Link
                                                    href={customers.show({
                                                        locale: wayfinderLocale(),
                                                        user: order.user_id,
                                                    })}
                                                    className="font-medium underline-offset-2 hover:underline"
                                                >
                                                    {order.billing.name}
                                                </Link>
                                            ) : (
                                                order.billing.name
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('Email')}
                                        </dt>
                                        <dd>{order.billing.email}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            {t('Phone')}
                                        </dt>
                                        <dd>
                                            {order.billing.phone ??
                                                order.billing.address ??
                                                '—'}
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        )}
                        {order.shipping && (
                            <div className="rounded-xl border bg-card p-6 shadow-sm">
                                <h2 className="mb-4 text-sm font-semibold">
                                    {t('Shipping address')}
                                </h2>
                                <p className="text-sm">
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
                            </div>
                        )}
                        {order.gift?.is_gift && (
                            <div className="rounded-xl border bg-card p-6 shadow-sm">
                                <h2 className="mb-1 text-sm font-semibold">
                                    {t('This is a gift')}
                                </h2>
                                <p className="mb-3 text-xs text-muted-foreground">
                                    {t(
                                        'Handwritten card and a packing slip without prices.',
                                    )}
                                </p>
                                <p className="text-sm whitespace-pre-wrap">
                                    {order.gift.message ??
                                        t('No message was written.')}
                                </p>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}
