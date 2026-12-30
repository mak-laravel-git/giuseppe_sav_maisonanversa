import { useTranslation } from 'react-i18next';
import { modalInputClassName } from '@/components/maison/modals/maison-modal';
import { useLocale } from '@/hooks/use-locale';
import { localizedCountries } from '@/lib/shipping-countries';
import { cn } from '@/lib/utils';

export type DeliveryDetails = {
    name: string;
    email: string;
    phone: string;
    shipping_line1: string;
    shipping_line2: string;
    shipping_city: string;
    shipping_postal_code: string;
    shipping_country: string;
};

/** The address of the member's last order, as the server shares it. */
export type SavedAddress = Omit<DeliveryDetails, 'name' | 'email'>;

export const deliveryFieldNames = [
    'name',
    'email',
    'phone',
    'shipping_line1',
    'shipping_line2',
    'shipping_postal_code',
    'shipping_city',
    'shipping_country',
] as const satisfies readonly (keyof DeliveryDetails)[];

export function initialDeliveryDetails(
    user?: { name?: string; email?: string } | null,
    savedAddress?: SavedAddress | null,
): DeliveryDetails {
    return {
        name: user?.name ?? '',
        email: user?.email ?? '',
        phone: savedAddress?.phone ?? '',
        shipping_line1: savedAddress?.shipping_line1 ?? '',
        shipping_line2: savedAddress?.shipping_line2 ?? '',
        shipping_city: savedAddress?.shipping_city ?? '',
        shipping_postal_code: savedAddress?.shipping_postal_code ?? '',
        shipping_country: savedAddress?.shipping_country ?? 'BE',
    };
}

/** Puts the cursor in the first field the server refused. */
export function focusFirstDeliveryError(
    idPrefix: string,
    errors: Partial<Record<string, string>>,
): void {
    const field = deliveryFieldNames.find((name) => errors[name]);

    if (field) {
        document.getElementById(`${idPrefix}-${field}`)?.focus();
    }
}

type DeliveryFieldsProps = {
    idPrefix: string;
    values: DeliveryDetails;
    errors: Partial<Record<keyof DeliveryDetails, string>>;
    countries: Record<string, string>;
    onChange: (field: keyof DeliveryDetails, value: string) => void;
};

/**
 * Contact and delivery address of a purchase. The names and autocomplete tokens
 * let a phone or browser fill in the whole address at once.
 */
export function DeliveryFields({
    idPrefix,
    values,
    errors,
    countries,
    onChange,
}: DeliveryFieldsProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();

    function input(
        field: keyof DeliveryDetails,
        label: string,
        autoComplete: string,
        options: { type?: string; required?: boolean } = {},
    ) {
        const error = errors[field];

        return (
            <div>
                <input
                    id={`${idPrefix}-${field}`}
                    name={field}
                    type={options.type ?? 'text'}
                    autoComplete={autoComplete}
                    required={options.required ?? true}
                    value={values[field]}
                    onChange={(event) => onChange(field, event.target.value)}
                    placeholder={label}
                    aria-label={label}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={
                        error ? `${idPrefix}-${field}-error` : undefined
                    }
                    className={cn(modalInputClassName, error && 'border-choc3')}
                />
                <FieldError id={`${idPrefix}-${field}-error`} message={error} />
            </div>
        );
    }

    return (
        <>
            {input('name', t('Full name'), 'name')}
            {input('email', t('Email address'), 'email', { type: 'email' })}
            {input('phone', t('Phone number (optional)'), 'tel', {
                type: 'tel',
                required: false,
            })}

            <p className="mt-1 font-sans text-[10px] tracking-[0.16em] text-choc3 uppercase">
                {t('Shipping address')}
            </p>
            {input(
                'shipping_line1',
                t('Street and number'),
                'shipping address-line1',
            )}
            {input(
                'shipping_line2',
                t('Address line 2 (optional)'),
                'shipping address-line2',
                { required: false },
            )}
            <div className="grid grid-cols-2 gap-3">
                {input(
                    'shipping_postal_code',
                    t('Postal code'),
                    'shipping postal-code',
                )}
                {input('shipping_city', t('City'), 'shipping address-level2')}
            </div>
            <div>
                <select
                    id={`${idPrefix}-shipping_country`}
                    name="shipping_country"
                    autoComplete="shipping country"
                    required
                    value={values.shipping_country}
                    onChange={(event) =>
                        onChange('shipping_country', event.target.value)
                    }
                    className={cn(modalInputClassName, 'cursor-pointer')}
                    aria-label={t('Country')}
                >
                    {localizedCountries(countries, locale).map(
                        ([code, label]) => (
                            <option key={code} value={code}>
                                {label} ({code})
                            </option>
                        ),
                    )}
                </select>
                <FieldError
                    id={`${idPrefix}-shipping_country-error`}
                    message={errors.shipping_country}
                />
            </div>
        </>
    );
}

function FieldError({ id, message }: { id: string; message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p id={id} role="alert" className="mt-1.5 text-[12px] text-choc3">
            {message}
        </p>
    );
}
