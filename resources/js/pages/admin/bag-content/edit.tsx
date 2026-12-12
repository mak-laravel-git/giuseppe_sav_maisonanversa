import { Head, useForm } from '@inertiajs/react';
import { Loader2, Save, ShoppingBag } from 'lucide-react';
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
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import bagTexts from '@/routes/admin/bag-texts';

type LocaleContent = Record<string, string>;

type BagContentForm = {
    contents: Record<string, LocaleContent>;
};

const LOCALE_LABELS: Record<string, string> = {
    nl: 'Nederlands',
    en: 'English',
    fr: 'Français',
};

/** Where each field shows, so the editor knows what they are changing. */
const FIELD_LABELS: Record<string, string> = {
    title: 'Bag title',
    empty_message: 'Message when the bag is empty',
    empty_link_label: 'Link under the empty message',
    gift_label: 'Gift option',
    gift_helper: 'Gift option explanation',
    gift_placeholder: 'Gift card message placeholder',
    ritual_heading: 'Heading above the suggestions',
    shipping_line: 'Shipping line',
    payment_line: 'Payment methods line',
    continue_label: 'Continue shopping link',
    checkout_label: 'Checkout button',
};

export default function BagContentEdit({
    contents,
    locales,
    fields,
}: {
    contents: Record<string, LocaleContent>;
    locales: string[];
    fields: Record<string, string>;
}) {
    const { t } = useTranslation();
    const form = useForm<BagContentForm>(bagTexts.update(wayfinderLocale()), {
        contents,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit();
    };

    function setField(locale: string, field: string, value: string) {
        form.setData('contents', {
            ...form.data.contents,
            [locale]: { ...form.data.contents[locale], [field]: value },
        });
    }

    function error(path: string): string | undefined {
        return (form.errors as Record<string, string | undefined>)[path];
    }

    return (
        <>
            <Head title={t('Bag texts')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Bag texts')}
                    description={t(
                        'The wording of the shopping bag, written separately for each language.',
                    )}
                    icon={ShoppingBag}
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
                                        <Save className="size-4" />
                                    )}
                                    {t('Save')}
                                </Button>
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t(
                                        'An empty field falls back to the house default for that language.',
                                    )}
                                </p>
                                <p className="mt-3 text-xs text-muted-foreground">
                                    {t(
                                        'Messages with a name, number or countdown in them stay as they are.',
                                    )}
                                </p>
                            </AdminPanel>
                        }
                    >
                        {locales.map((locale) => (
                            <AdminPanel
                                key={locale}
                                title={LOCALE_LABELS[locale] ?? locale}
                            >
                                <div className="grid gap-4 sm:grid-cols-2">
                                    {Object.keys(fields).map((field) => (
                                        <div key={field} className="grid gap-2">
                                            <Label
                                                htmlFor={`${locale}-${field}`}
                                            >
                                                {t(
                                                    FIELD_LABELS[field] ??
                                                        field,
                                                )}
                                            </Label>
                                            <Input
                                                id={`${locale}-${field}`}
                                                maxLength={255}
                                                value={
                                                    form.data.contents[locale][
                                                        field
                                                    ] ?? ''
                                                }
                                                onChange={(event) =>
                                                    setField(
                                                        locale,
                                                        field,
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={error(
                                                    `contents.${locale}.${field}`,
                                                )}
                                            />
                                        </div>
                                    ))}
                                </div>
                            </AdminPanel>
                        ))}
                    </AdminResourceShell>
                </form>
            </div>
        </>
    );
}

BagContentEdit.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        {
            title: 'Bag texts',
            href: bagTexts.edit(wayfinderLocale()),
        },
    ],
};
