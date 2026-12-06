import { Head, useForm } from '@inertiajs/react';
import { ContactRound, Loader2, Plus, Save, Trash2 } from 'lucide-react';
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
import { Textarea } from '@/components/ui/textarea';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import contactPage from '@/routes/admin/contact-page';

type DirectRow = { label: string; value: string };

type LocaleContent = {
    greeting_morning: string;
    greeting_afternoon: string;
    greeting_evening: string;
    bubble_text: string;
    direct_rows: DirectRow[];
};

type ContactPageForm = {
    contents: Record<string, LocaleContent>;
};

const LOCALE_LABELS: Record<string, string> = {
    nl: 'Nederlands',
    en: 'English',
    fr: 'Français',
};

const MAX_ROWS = 8;

export default function ContactPageEdit({
    contents,
    locales,
}: {
    contents: Record<string, LocaleContent>;
    locales: string[];
}) {
    const { t } = useTranslation();
    const form = useForm<ContactPageForm>(
        contactPage.update(wayfinderLocale()),
        {
            contents,
        },
    );

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit();
    };

    function setField(
        locale: string,
        field: Exclude<keyof LocaleContent, 'direct_rows'>,
        value: string,
    ) {
        form.setData('contents', {
            ...form.data.contents,
            [locale]: { ...form.data.contents[locale], [field]: value },
        });
    }

    function setRows(locale: string, rows: DirectRow[]) {
        form.setData('contents', {
            ...form.data.contents,
            [locale]: { ...form.data.contents[locale], direct_rows: rows },
        });
    }

    function error(path: string): string | undefined {
        return (form.errors as Record<string, string | undefined>)[path];
    }

    return (
        <>
            <Head title={t('Contact page')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Contact page')}
                    description={t(
                        'The greeting, the message bubble and the direct contact list, per language.',
                    )}
                    icon={ContactRound}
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
                            </AdminPanel>
                        }
                    >
                        {locales.map((locale) => {
                            const content = form.data.contents[locale];

                            return (
                                <AdminPanel
                                    key={locale}
                                    title={LOCALE_LABELS[locale] ?? locale}
                                    description={t(
                                        'The greeting follows the time of day in Antwerp (night uses the evening greeting).',
                                    )}
                                >
                                    <div className="grid gap-5">
                                        <div className="grid gap-4 sm:grid-cols-3">
                                            {(
                                                [
                                                    [
                                                        'greeting_morning',
                                                        'Morning greeting',
                                                    ],
                                                    [
                                                        'greeting_afternoon',
                                                        'Afternoon greeting',
                                                    ],
                                                    [
                                                        'greeting_evening',
                                                        'Evening greeting',
                                                    ],
                                                ] as const
                                            ).map(([field, label]) => (
                                                <div
                                                    key={field}
                                                    className="grid gap-2"
                                                >
                                                    <Label
                                                        htmlFor={`${locale}-${field}`}
                                                    >
                                                        {t(label)}
                                                    </Label>
                                                    <Input
                                                        id={`${locale}-${field}`}
                                                        value={content[field]}
                                                        onChange={(event) =>
                                                            setField(
                                                                locale,
                                                                field,
                                                                event.target
                                                                    .value,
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

                                        <div className="grid gap-2">
                                            <Label htmlFor={`${locale}-bubble`}>
                                                {t('Message bubble')}
                                            </Label>
                                            <Textarea
                                                id={`${locale}-bubble`}
                                                rows={3}
                                                value={content.bubble_text}
                                                onChange={(event) =>
                                                    setField(
                                                        locale,
                                                        'bubble_text',
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={error(
                                                    `contents.${locale}.bubble_text`,
                                                )}
                                            />
                                        </div>

                                        <div className="grid gap-3">
                                            <Label>
                                                {t('Direct contact list')}
                                            </Label>
                                            <p className="text-xs text-muted-foreground">
                                                {t(
                                                    'Email addresses in the value column become clickable links.',
                                                )}
                                            </p>
                                            {content.direct_rows.map(
                                                (row, index) => (
                                                    <div
                                                        key={index}
                                                        className="grid grid-cols-[1fr_2fr_auto] items-center gap-2"
                                                    >
                                                        <Input
                                                            aria-label={t(
                                                                'Label',
                                                            )}
                                                            placeholder={t(
                                                                'Label',
                                                            )}
                                                            value={row.label}
                                                            onChange={(event) =>
                                                                setRows(
                                                                    locale,
                                                                    content.direct_rows.map(
                                                                        (
                                                                            current,
                                                                            at,
                                                                        ) =>
                                                                            at ===
                                                                            index
                                                                                ? {
                                                                                      ...current,
                                                                                      label: event
                                                                                          .target
                                                                                          .value,
                                                                                  }
                                                                                : current,
                                                                    ),
                                                                )
                                                            }
                                                        />
                                                        <Input
                                                            aria-label={t(
                                                                'Value',
                                                            )}
                                                            placeholder={t(
                                                                'Value',
                                                            )}
                                                            value={row.value}
                                                            onChange={(event) =>
                                                                setRows(
                                                                    locale,
                                                                    content.direct_rows.map(
                                                                        (
                                                                            current,
                                                                            at,
                                                                        ) =>
                                                                            at ===
                                                                            index
                                                                                ? {
                                                                                      ...current,
                                                                                      value: event
                                                                                          .target
                                                                                          .value,
                                                                                  }
                                                                                : current,
                                                                    ),
                                                                )
                                                            }
                                                        />
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="icon"
                                                            aria-label={t(
                                                                'Remove',
                                                            )}
                                                            onClick={() =>
                                                                setRows(
                                                                    locale,
                                                                    content.direct_rows.filter(
                                                                        (
                                                                            _,
                                                                            at,
                                                                        ) =>
                                                                            at !==
                                                                            index,
                                                                    ),
                                                                )
                                                            }
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </Button>
                                                    </div>
                                                ),
                                            )}
                                            <InputError
                                                message={error(
                                                    `contents.${locale}.direct_rows`,
                                                )}
                                            />
                                            <div>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={
                                                        content.direct_rows
                                                            .length >= MAX_ROWS
                                                    }
                                                    onClick={() =>
                                                        setRows(locale, [
                                                            ...content.direct_rows,
                                                            {
                                                                label: '',
                                                                value: '',
                                                            },
                                                        ])
                                                    }
                                                >
                                                    <Plus className="size-4" />
                                                    {t('Add row')}
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                </AdminPanel>
                            );
                        })}
                    </AdminResourceShell>
                </form>
            </div>
        </>
    );
}

ContactPageEdit.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        {
            title: 'Contactpagina',
            href: contactPage.edit(wayfinderLocale()),
        },
    ],
};
