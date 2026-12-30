import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/** The choice in the list that asks for a carrier's name. */
const OTHER = 'other';

export type TrackingDetails = {
    /** A known carrier's key, or the name of any other carrier. */
    carrier: string;
    tracking_number: string;
    tracking_url: string;
};

export type CarrierOption = { value: string; label: string };

/**
 * Carrier and tracking number of a parcel. For a carrier we have no link for,
 * the name and an optional link are typed by hand.
 */
export function OrderTrackingFields({
    idPrefix,
    values,
    errors,
    carriers,
    otherCarrier,
    onOtherCarrierChange,
    onChange,
}: {
    idPrefix: string;
    values: TrackingDetails;
    errors: Partial<Record<keyof TrackingDetails, string>>;
    carriers: CarrierOption[];
    otherCarrier: boolean;
    onOtherCarrierChange: (other: boolean) => void;
    onChange: (field: keyof TrackingDetails, value: string) => void;
}) {
    const { t } = useTranslation();

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <div className="grid content-start gap-2">
                <Label htmlFor={`${idPrefix}-carrier`}>{t('Carrier')}</Label>
                <Select
                    value={otherCarrier ? OTHER : values.carrier}
                    onValueChange={(next) => {
                        onOtherCarrierChange(next === OTHER);
                        onChange('carrier', next === OTHER ? '' : next);

                        if (next !== OTHER) {
                            onChange('tracking_url', '');
                        }
                    }}
                >
                    <SelectTrigger
                        id={`${idPrefix}-carrier`}
                        className="w-full"
                    >
                        <SelectValue placeholder={t('Choose a carrier')} />
                    </SelectTrigger>
                    <SelectContent>
                        {carriers.map((carrier) => (
                            <SelectItem
                                key={carrier.value}
                                value={carrier.value}
                            >
                                {carrier.label}
                            </SelectItem>
                        ))}
                        <SelectItem value={OTHER}>
                            {t('Other carrier')}
                        </SelectItem>
                    </SelectContent>
                </Select>
                {!otherCarrier ? <InputError message={errors.carrier} /> : null}
            </div>
            <div className="grid content-start gap-2">
                <Label htmlFor={`${idPrefix}-number`}>
                    {t('Tracking number')}
                </Label>
                <Input
                    id={`${idPrefix}-number`}
                    value={values.tracking_number}
                    maxLength={120}
                    autoComplete="off"
                    onChange={(event) =>
                        onChange('tracking_number', event.target.value)
                    }
                />
                <InputError message={errors.tracking_number} />
            </div>
            {otherCarrier ? (
                <>
                    <div className="grid content-start gap-2">
                        <Label htmlFor={`${idPrefix}-carrier-name`}>
                            {t('Name of the carrier')}
                        </Label>
                        <Input
                            id={`${idPrefix}-carrier-name`}
                            value={values.carrier}
                            maxLength={120}
                            onChange={(event) =>
                                onChange('carrier', event.target.value)
                            }
                        />
                        <InputError message={errors.carrier} />
                    </div>
                    <div className="grid content-start gap-2">
                        <Label htmlFor={`${idPrefix}-url`}>
                            {t('Tracking link (optional)')}
                        </Label>
                        <Input
                            id={`${idPrefix}-url`}
                            type="url"
                            placeholder="https://"
                            value={values.tracking_url}
                            maxLength={500}
                            onChange={(event) =>
                                onChange('tracking_url', event.target.value)
                            }
                        />
                        <InputError message={errors.tracking_url} />
                    </div>
                </>
            ) : null}
        </div>
    );
}
