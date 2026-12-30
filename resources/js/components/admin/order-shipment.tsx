import { useForm } from '@inertiajs/react';
import { Truck } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { OrderTrackingFields } from '@/components/admin/order-tracking-fields';
import type {
    CarrierOption,
    TrackingDetails,
} from '@/components/admin/order-tracking-fields';
import { TrackingNumber } from '@/components/maison/returns/tracking-number';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import orders from '@/routes/admin/orders';

export type OrderTracking = {
    carrier: string;
    number: string;
    url: string | null;
};

/**
 * The parcel of an order that already left: its carrier and number, and a form to
 * add or correct them. The buyer is mailed only when asked.
 */
export function OrderShipment({
    orderId,
    tracking,
    details,
    carriers,
}: {
    orderId: number;
    tracking: OrderTracking | null;
    details: TrackingDetails;
    carriers: CarrierOption[];
}) {
    const { t } = useTranslation();
    const [editing, setEditing] = useState(tracking === null);
    const [otherCarrier, setOtherCarrier] = useState(() =>
        isOtherCarrier(details.carrier, carriers),
    );
    const form = useForm({ ...details, notify: tracking === null });

    return (
        <div className="rounded-xl border bg-card p-6 shadow-sm">
            <h2 className="mb-3 text-sm font-semibold">{t('Shipment')}</h2>
            {tracking !== null && !editing ? (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm">
                        {tracking.carrier} ·{' '}
                        <span className="font-medium break-all">
                            <TrackingNumber
                                number={tracking.number}
                                url={tracking.url}
                            />
                        </span>
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setEditing(true)}
                    >
                        {t('Edit tracking')}
                    </Button>
                </div>
            ) : (
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.patch(
                            orders.tracking({
                                locale: wayfinderLocale(),
                                order: orderId,
                            }).url,
                            {
                                preserveScroll: true,
                                onSuccess: () => {
                                    form.setData('notify', false);
                                    setEditing(false);
                                },
                            },
                        );
                    }}
                >
                    {tracking === null ? (
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'This order was shipped without a tracking number. Add it here so the customer can follow the parcel.',
                            )}
                        </p>
                    ) : null}
                    <OrderTrackingFields
                        idPrefix="shipment"
                        values={form.data}
                        errors={form.errors}
                        carriers={carriers}
                        otherCarrier={otherCarrier}
                        onOtherCarrierChange={setOtherCarrier}
                        onChange={(field, value) => form.setData(field, value)}
                    />
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="shipment-notify"
                            checked={form.data.notify}
                            onCheckedChange={(checked) =>
                                form.setData('notify', checked === true)
                            }
                        />
                        <Label htmlFor="shipment-notify">
                            {t('Email the tracking details to the customer')}
                        </Label>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={form.processing}>
                            <Truck className="h-4 w-4" /> {t('Save tracking')}
                        </Button>
                        {tracking !== null ? (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    form.setData({ ...details, notify: false });
                                    form.clearErrors();
                                    setOtherCarrier(
                                        isOtherCarrier(
                                            details.carrier,
                                            carriers,
                                        ),
                                    );
                                    setEditing(false);
                                }}
                            >
                                {t('Cancel')}
                            </Button>
                        ) : null}
                    </div>
                </form>
            )}
        </div>
    );
}

function isOtherCarrier(carrier: string, carriers: CarrierOption[]): boolean {
    return (
        carrier !== '' && !carriers.some((option) => option.value === carrier)
    );
}
