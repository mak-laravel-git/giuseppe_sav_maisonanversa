import { Head, useForm, usePage } from '@inertiajs/react';
import { Globe, Loader2, Settings2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    AdminPanel,
    AdminResourceShell,
} from '@/components/admin/admin-resource-shell';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { localizedCountries } from '@/lib/shipping-countries';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import siteSettings from '@/routes/admin/site-settings';

const returnAddressFields = [
    { name: 'return_name', label: 'Name or company', width: 'sm:col-span-6' },
    { name: 'return_street', label: 'Street', width: 'sm:col-span-4' },
    {
        name: 'return_house_number',
        label: 'House number',
        width: 'sm:col-span-2',
    },
    {
        name: 'return_postal_code',
        label: 'Postal code',
        width: 'sm:col-span-2',
    },
    { name: 'return_city', label: 'City', width: 'sm:col-span-4' },
] as const;

interface SiteSettingsForm {
    phone: string;
    whatsapp: string;
    email_hello: string;
    email_press: string;
    instagram_url: string;
    return_address: string;
    return_name: string;
    return_street: string;
    return_house_number: string;
    return_postal_code: string;
    return_city: string;
    return_country: string;
    withdrawal_days: number | string | null;
    vat_rate: string;
}

export default function SiteSettingsEdit({
    settings,
    countries,
    returnAddress,
    returnAddressComplete,
}: {
    settings: SiteSettingsForm;
    countries: Record<string, string>;
    returnAddress: string;
    returnAddressComplete: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = usePage().props;
    const form = useForm(siteSettings.update(wayfinderLocale()), {
        phone: settings.phone ?? '',
        whatsapp: settings.whatsapp,
        email_hello: settings.email_hello,
        email_press: settings.email_press,
        instagram_url: settings.instagram_url,
        return_address: settings.return_address ?? '',
        return_name: settings.return_name,
        return_street: settings.return_street,
        return_house_number: settings.return_house_number,
        return_postal_code: settings.return_postal_code,
        return_city: settings.return_city,
        return_country: settings.return_country,
        withdrawal_days: settings.withdrawal_days ?? '',
        vat_rate: settings.vat_rate,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit();
    };

    return (
        <>
            <Head title={t('Site settings')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Site settings')}
                    description={t(
                        'Email, Instagram, and optional phone for the house.',
                    )}
                    icon={Globe}
                />
                <form onSubmit={submit} className="w-full space-y-6">
                    <AdminResourceShell
                        aside={
                            <AdminPanel title={t('Save')}>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                    className="w-full"
                                >
                                    {form.processing ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        <Settings2 className="size-4" />
                                    )}
                                    {t('Save settings')}
                                </Button>
                            </AdminPanel>
                        }
                    >
                        <AdminPanel
                            title={t('Contact details')}
                            description={t(
                                'Phone and email addresses. The contact page shows email and the contact form only.',
                            )}
                        >
                            <div className="grid gap-5">
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="phone">
                                            {t('Phone')}
                                        </Label>
                                        <Input
                                            id="phone"
                                            value={form.data.phone}
                                            onChange={(event) =>
                                                form.setData(
                                                    'phone',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.phone}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="whatsapp">
                                            {t('WhatsApp')}
                                        </Label>
                                        <Input
                                            id="whatsapp"
                                            value={form.data.whatsapp}
                                            onChange={(event) =>
                                                form.setData(
                                                    'whatsapp',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.whatsapp}
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label htmlFor="email_hello">
                                            {t('Main email')}
                                        </Label>
                                        <Input
                                            id="email_hello"
                                            type="email"
                                            value={form.data.email_hello}
                                            onChange={(event) =>
                                                form.setData(
                                                    'email_hello',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.email_hello}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="email_press">
                                            {t('Press email')}
                                        </Label>
                                        <Input
                                            id="email_press"
                                            type="email"
                                            value={form.data.email_press}
                                            onChange={(event) =>
                                                form.setData(
                                                    'email_press',
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={form.errors.email_press}
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="instagram_url">
                                        {t('Instagram URL')}
                                    </Label>
                                    <Input
                                        id="instagram_url"
                                        value={form.data.instagram_url}
                                        onChange={(event) =>
                                            form.setData(
                                                'instagram_url',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.instagram_url}
                                    />
                                </div>
                            </div>
                        </AdminPanel>

                        <AdminPanel
                            title={t('VAT')}
                            description={t(
                                'Shop prices include VAT. This rate is used to show the VAT inside each order line at checkout and on orders.',
                            )}
                        >
                            <div className="grid max-w-xs gap-2">
                                <Label htmlFor="vat_rate">
                                    {t('VAT rate (%)')}
                                </Label>
                                <Input
                                    id="vat_rate"
                                    type="number"
                                    inputMode="decimal"
                                    min={0}
                                    max={50}
                                    step="0.01"
                                    value={form.data.vat_rate}
                                    onChange={(event) =>
                                        form.setData(
                                            'vat_rate',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError message={form.errors.vat_rate} />
                            </div>
                        </AdminPanel>

                        <AdminPanel
                            title={t('Returns')}
                            description={t(
                                'Withdrawal window and the address where customers ship returns.',
                            )}
                        >
                            <div className="grid gap-5">
                                <div className="grid max-w-xs gap-2">
                                    <Label htmlFor="withdrawal_days">
                                        {t('Return window (days)')}
                                    </Label>
                                    <Input
                                        id="withdrawal_days"
                                        type="number"
                                        inputMode="numeric"
                                        min={1}
                                        max={365}
                                        placeholder="14"
                                        value={form.data.withdrawal_days}
                                        onChange={(event) =>
                                            form.setData(
                                                'withdrawal_days',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <p className="font-sans text-xs text-muted-foreground">
                                        {t(
                                            'Days after delivery to request a return. Leave empty to use the default (14).',
                                        )}
                                    </p>
                                    <InputError
                                        message={form.errors.withdrawal_days}
                                    />
                                </div>
                                <fieldset className="grid gap-4">
                                    <legend className="mb-3 text-sm font-medium">
                                        {t('Return address')}
                                    </legend>
                                    {!returnAddressComplete ? (
                                        <p
                                            role="status"
                                            className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-50"
                                        >
                                            {t(
                                                'The return address is not complete. Customers may not know where to send their parcel.',
                                            )}
                                        </p>
                                    ) : null}
                                    <div className="grid gap-4 sm:grid-cols-6">
                                        {returnAddressFields.map((field) => (
                                            <div
                                                key={field.name}
                                                className={`grid content-start gap-2 ${field.width}`}
                                            >
                                                <Label htmlFor={field.name}>
                                                    {t(field.label)}
                                                </Label>
                                                <Input
                                                    id={field.name}
                                                    value={
                                                        form.data[field.name]
                                                    }
                                                    onChange={(event) =>
                                                        form.setData(
                                                            field.name,
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        form.errors[field.name]
                                                    }
                                                />
                                            </div>
                                        ))}
                                        <div className="grid content-start gap-2 sm:col-span-6">
                                            <Label htmlFor="return_country">
                                                {t('Country')}
                                            </Label>
                                            <Select
                                                value={form.data.return_country}
                                                onValueChange={(country) =>
                                                    form.setData(
                                                        'return_country',
                                                        country,
                                                    )
                                                }
                                            >
                                                <SelectTrigger
                                                    id="return_country"
                                                    className="w-full"
                                                >
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {localizedCountries(
                                                        countries,
                                                        locale,
                                                    ).map(([code, name]) => (
                                                        <SelectItem
                                                            key={code}
                                                            value={code}
                                                        >
                                                            {name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={
                                                    form.errors.return_country
                                                }
                                            />
                                        </div>
                                    </div>
                                    <div className="rounded-md bg-muted px-3 py-2 text-sm">
                                        <p className="text-xs text-muted-foreground">
                                            {t('Customers see now')}
                                        </p>
                                        <p className="whitespace-pre-line">
                                            {returnAddress}
                                        </p>
                                    </div>
                                </fieldset>
                                <div className="grid gap-2">
                                    <Label htmlFor="return_address">
                                        {t('Previous return address text')}
                                    </Label>
                                    <Textarea
                                        id="return_address"
                                        rows={4}
                                        value={form.data.return_address}
                                        onChange={(event) =>
                                            form.setData(
                                                'return_address',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            'Only used while the fields above are not all filled in.',
                                        )}
                                    </p>
                                    <InputError
                                        message={form.errors.return_address}
                                    />
                                </div>
                            </div>
                        </AdminPanel>
                    </AdminResourceShell>
                </form>
            </div>
        </>
    );
}

SiteSettingsEdit.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        {
            title: 'Site settings',
            href: siteSettings.edit(wayfinderLocale()),
        },
    ],
};
