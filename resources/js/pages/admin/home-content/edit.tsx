import { Head, useForm, usePage } from '@inertiajs/react';
import { LayoutTemplate, Loader2, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    AdminPanel,
    AdminResourceShell,
} from '@/components/admin/admin-resource-shell';
import FileUpload from '@/components/file-upload';
import type { ExistingFile } from '@/components/file-upload';
import InputError from '@/components/input-error';
import {
    Accordion,
    AccordionContent,
    AccordionItem,
    AccordionTrigger,
} from '@/components/ui/accordion';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { cn } from '@/lib/utils';
import homeContentRoutes from '@/routes/admin/home-content';
import type {
    HomeContentLocale,
    HomeContentSectionMeta,
} from '@/types/home-content';

const LOCALE_LABELS: Record<string, string> = {
    nl: 'Nederlands',
    en: 'English',
    fr: 'Français',
};

type ImageSlot = 'story_panel' | 'antwerp';

type HomeContentForm = {
    contents: Record<HomeContentLocale, Record<string, string>>;
    shared: Record<string, string>;
    story_panel_image: File | null;
    story_panel_remove_image: boolean;
    antwerp_image: File | null;
    antwerp_remove_image: boolean;
} & Record<string, boolean | File | null | Record<string, string> | Record<HomeContentLocale, Record<string, string>>>;

function asContentLocale(value: string, locales: string[]): HomeContentLocale {
    if (
        locales.includes(value) &&
        (value === 'nl' || value === 'en' || value === 'fr')
    ) {
        return value;
    }

    return (locales[0] as HomeContentLocale) ?? 'nl';
}

function isLongField(key: string): boolean {
    return (
        key.endsWith('_body') ||
        key.endsWith('_quote') ||
        key.endsWith('_desc')
    );
}

export default function HomeContentEdit({
    visibility,
    shared,
    contents,
    images,
    fallbacks,
    fieldLabels,
    locales,
    sections,
}: {
    visibility: Record<string, boolean>;
    shared: Record<string, string>;
    contents: Record<string, Record<string, string>>;
    images: Record<string, string | null>;
    fallbacks: Record<string, string | null>;
    fieldLabels: Record<string, string>;
    locales: string[];
    sections: HomeContentSectionMeta[];
}) {
    const { t } = useTranslation();
    const pageLocale = usePage().props.locale;
    const submitTo = homeContentRoutes.update.form(wayfinderLocale());

    const localeBundle = {
        nl: { ...(contents.nl ?? {}) },
        en: { ...(contents.en ?? {}) },
        fr: { ...(contents.fr ?? {}) },
    } satisfies Record<HomeContentLocale, Record<string, string>>;

    const form = useForm<HomeContentForm>(
        { url: submitTo.action, method: submitTo.method },
        {
            ...visibility,
            shared: { ...shared },
            contents: localeBundle,
            story_panel_image: null,
            story_panel_remove_image: false,
            antwerp_image: null,
            antwerp_remove_image: false,
        },
    );

    const [activeLocale, setActiveLocale] = useState<HomeContentLocale>(() =>
        asContentLocale(String(pageLocale ?? wayfinderLocale()), locales),
    );

    const localeCopy = form.data.contents[activeLocale] ?? {};

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit({ forceFormData: true });
    };

    const setLocaleField = (field: string, value: string) => {
        form.setData('contents', {
            ...form.data.contents,
            [activeLocale]: {
                ...form.data.contents[activeLocale],
                [field]: value,
            },
        });
    };

    const setSharedField = (field: string, value: string) => {
        form.setData('shared', {
            ...form.data.shared,
            [field]: value,
        });
    };

    const fieldError = (path: string): string | undefined =>
        (form.errors as Record<string, string | undefined>)[path];

    const labelFor = (key: string): string =>
        t(fieldLabels[key] ?? key.replaceAll('_', ' '));

    const existingFor = (slot: ImageSlot): ExistingFile[] => {
        const url = images[`${slot}_image_url`];
        const removeKey = `${slot}_remove_image` as const;
        const fileKey = `${slot}_image` as const;

        if (
            !url ||
            form.data[fileKey] ||
            form.data[removeKey]
        ) {
            return [];
        }

        return [
            {
                id: slot,
                path: url,
                url,
                mime_type: 'image/*',
            },
        ];
    };

    return (
        <>
            <Head title={t('Home content')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Home content')}
                    description={t(
                        'Homepage sections below the hero. Each accordion is one band on the page.',
                    )}
                    icon={LayoutTemplate}
                />
                <form onSubmit={submit} className="w-full space-y-6">
                    <AdminResourceShell
                        className="xl:grid-cols-[minmax(0,1fr)_20rem]"
                        aside={
                            <AdminPanel title={t('Save')}>
                                <div className="space-y-3">
                                    <p className="text-xs text-muted-foreground">
                                        {t(
                                            'Write NL, EN and FR yourself. No automatic translation.',
                                        )}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        {locales.map((locale) => (
                                            <Button
                                                key={locale}
                                                type="button"
                                                size="sm"
                                                variant={
                                                    activeLocale === locale
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                onClick={() =>
                                                    setActiveLocale(
                                                        asContentLocale(
                                                            locale,
                                                            locales,
                                                        ),
                                                    )
                                                }
                                            >
                                                {LOCALE_LABELS[locale] ??
                                                    locale}
                                            </Button>
                                        ))}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        {t('Editing')}:{' '}
                                        {LOCALE_LABELS[activeLocale] ??
                                            activeLocale}
                                    </p>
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
                                        {t('Save home content')}
                                    </Button>
                                </div>
                            </AdminPanel>
                        }
                    >
                        <Accordion
                            type="multiple"
                            defaultValue={['story', 'antwerp']}
                            className="w-full space-y-3"
                        >
                            {sections.map((section) => (
                                <AccordionItem
                                    key={section.id}
                                    value={section.id}
                                    className="rounded-xl border bg-card px-5 shadow-sm last:border-b"
                                >
                                    <AccordionTrigger className="py-4 text-sm font-semibold tracking-tight hover:no-underline">
                                        <span className="flex flex-col items-start gap-1 text-left">
                                            <span>{t(section.label)}</span>
                                            <span className="text-xs font-normal text-muted-foreground">
                                                {t(section.description)}
                                            </span>
                                        </span>
                                    </AccordionTrigger>
                                    <AccordionContent className="space-y-6 pb-6">
                                        <div className="flex items-center gap-3">
                                            <Checkbox
                                                id={section.visible}
                                                checked={Boolean(
                                                    form.data[section.visible],
                                                )}
                                                onCheckedChange={(checked) =>
                                                    form.setData(
                                                        section.visible,
                                                        checked === true,
                                                    )
                                                }
                                            />
                                            <Label htmlFor={section.visible}>
                                                {t('Visible on homepage')}
                                            </Label>
                                        </div>
                                        <InputError
                                            message={fieldError(
                                                section.visible,
                                            )}
                                        />

                                        {section.groups.map((group) => (
                                            <div
                                                key={`${section.id}_${group.title}`}
                                                className="space-y-4 rounded-lg border border-border/70 bg-muted/20 p-4"
                                            >
                                                <div>
                                                    <h3 className="text-sm font-medium">
                                                        {t(group.title)}
                                                    </h3>
                                                    {group.hint ? (
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {t(group.hint)}
                                                        </p>
                                                    ) : null}
                                                </div>

                                                {group.image ? (
                                                    <FileUpload
                                                        accept="image/png,image/jpeg,image/webp"
                                                        maxSize={false}
                                                        value={
                                                            form.data[
                                                                `${group.image}_image`
                                                            ] as File | null
                                                        }
                                                        onChange={(file) => {
                                                            const next =
                                                                (file as File | null) ??
                                                                null;
                                                            form.setData(
                                                                `${group.image}_image`,
                                                                next,
                                                            );
                                                            form.setData(
                                                                `${group.image}_remove_image`,
                                                                false,
                                                            );
                                                        }}
                                                        existingFiles={existingFor(
                                                            group.image as ImageSlot,
                                                        )}
                                                        onRemoveExisting={() =>
                                                            form.setData(
                                                                `${group.image}_remove_image`,
                                                                true,
                                                            )
                                                        }
                                                        placeholder={t(
                                                            'Drag & drop an image, or click to browse',
                                                        )}
                                                        hint={
                                                            fallbacks[
                                                                group.image
                                                            ]
                                                                ? t(
                                                                      'PNG, JPG or WEBP. Empty keeps the default photograph.',
                                                                  )
                                                                : t(
                                                                      'PNG, JPG or WEBP. Empty keeps the logo design.',
                                                                  )
                                                        }
                                                        error={fieldError(
                                                            `${group.image}_image`,
                                                        )}
                                                    />
                                                ) : null}

                                                {group.shared.length > 0 ? (
                                                    <div className="space-y-4">
                                                        <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                            {t(
                                                                'Shared (all languages)',
                                                            )}
                                                        </p>
                                                        {group.shared.map(
                                                            (field) => (
                                                                <CopyField
                                                                    key={field}
                                                                    id={`shared_${field}`}
                                                                    label={labelFor(
                                                                        field,
                                                                    )}
                                                                    value={
                                                                        form
                                                                            .data
                                                                            .shared[
                                                                            field
                                                                        ] ?? ''
                                                                    }
                                                                    long={isLongField(
                                                                        field,
                                                                    )}
                                                                    error={fieldError(
                                                                        `shared.${field}`,
                                                                    )}
                                                                    onChange={(
                                                                        value,
                                                                    ) =>
                                                                        setSharedField(
                                                                            field,
                                                                            value,
                                                                        )
                                                                    }
                                                                />
                                                            ),
                                                        )}
                                                    </div>
                                                ) : null}

                                                {group.localized.length > 0 ? (
                                                    <div className="space-y-4">
                                                        <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                                            {t(
                                                                'Language copy',
                                                            )}{' '}
                                                            (
                                                            {LOCALE_LABELS[
                                                                activeLocale
                                                            ] ?? activeLocale}
                                                            )
                                                        </p>
                                                        {group.localized.map(
                                                            (field) => (
                                                                <CopyField
                                                                    key={`${activeLocale}_${field}`}
                                                                    id={`${activeLocale}_${field}`}
                                                                    label={labelFor(
                                                                        field,
                                                                    )}
                                                                    value={
                                                                        localeCopy[
                                                                            field
                                                                        ] ?? ''
                                                                    }
                                                                    long={isLongField(
                                                                        field,
                                                                    )}
                                                                    error={fieldError(
                                                                        `contents.${activeLocale}.${field}`,
                                                                    )}
                                                                    onChange={(
                                                                        value,
                                                                    ) =>
                                                                        setLocaleField(
                                                                            field,
                                                                            value,
                                                                        )
                                                                    }
                                                                />
                                                            ),
                                                        )}
                                                    </div>
                                                ) : null}
                                            </div>
                                        ))}
                                    </AccordionContent>
                                </AccordionItem>
                            ))}
                        </Accordion>
                    </AdminResourceShell>
                </form>
            </div>
        </>
    );
}

function CopyField({
    id,
    label,
    value,
    long,
    error,
    onChange,
    className,
}: {
    id: string;
    label: string;
    value: string;
    long?: boolean;
    error?: string;
    onChange: (value: string) => void;
    className?: string;
}) {
    return (
        <div className={cn('space-y-2', className)}>
            <Label htmlFor={id}>{label}</Label>
            {long ? (
                <Textarea
                    id={id}
                    value={value}
                    rows={4}
                    onChange={(event) => onChange(event.target.value)}
                />
            ) : (
                <Input
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                />
            )}
            <InputError message={error} />
        </div>
    );
}
