import { Head, useForm, usePage } from '@inertiajs/react';
import { ImageIcon, Loader2, Save } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    AdminPanel,
    AdminResourceShell,
} from '@/components/admin/admin-resource-shell';
import { HomeHeroMediaPanel } from '@/components/admin/home-hero-media-panel';
import type { HomeHeroMedia } from '@/components/admin/home-hero-media-panel';
import FileUpload from '@/components/file-upload';
import type { ExistingFile } from '@/components/file-upload';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { cn } from '@/lib/utils';
import homeHeroRoutes from '@/routes/admin/home-hero';

type Slot = 'primary' | 'secondary' | 'tertiary';
type HeroLocale = 'nl' | 'en' | 'fr';

type Option = {
    value: string;
    label: string;
};

type LocaleCopy = {
    eyebrow: string;
    counter_line_one: string;
    counter_line_two: string;
    primary_label: string;
    secondary_label: string;
    tertiary_label: string;
};

type HeroForm = {
    title: string;
    title_accent: string;
    tagline: string;
    show_counter: boolean;
    primary_action: string;
    primary_target: string;
    secondary_action: string;
    secondary_target: string;
    tertiary_action: string;
    tertiary_target: string;
    image: File | null;
    remove_image: boolean;
    media_type: 'image' | 'video';
    contents: Record<HeroLocale, LocaleCopy>;
};

type HeroRecord = {
    image_url: string | null;
    media: HomeHeroMedia;
    media_type: 'image' | 'video';
    show_counter: boolean;
    title: string;
    title_accent: string;
    tagline: string;
    primary_action: string;
    primary_target: string;
    secondary_action: string;
    secondary_target: string;
    tertiary_action: string;
    tertiary_target: string;
};

const BACKGROUNDS: Array<{ value: HeroForm['media_type']; name: string }> = [
    { value: 'image', name: 'Image' },
    { value: 'video', name: 'Video' },
];

const SLOTS: Array<{ key: Slot; title: string }> = [
    { key: 'primary', title: 'Primary button' },
    { key: 'secondary', title: 'Secondary button' },
    { key: 'tertiary', title: 'Tertiary button' },
];

const LOCALE_LABELS: Record<string, string> = {
    nl: 'Nederlands',
    en: 'English',
    fr: 'Français',
};

const EMPTY_COPY: LocaleCopy = {
    eyebrow: '',
    counter_line_one: '',
    counter_line_two: '',
    primary_label: '',
    secondary_label: '',
    tertiary_label: '',
};

function asHeroLocale(value: string, locales: string[]): HeroLocale {
    if (locales.includes(value) && (value === 'nl' || value === 'en' || value === 'fr')) {
        return value;
    }

    return (locales[0] as HeroLocale) ?? 'nl';
}

function contentsFromProps(
    contents: Record<string, Partial<LocaleCopy>>,
    locales: string[],
): Record<HeroLocale, LocaleCopy> {
    const next = {
        nl: { ...EMPTY_COPY },
        en: { ...EMPTY_COPY },
        fr: { ...EMPTY_COPY },
    } satisfies Record<HeroLocale, LocaleCopy>;

    locales.forEach((locale) => {
        if (locale !== 'nl' && locale !== 'en' && locale !== 'fr') {
            return;
        }

        next[locale] = {
            ...EMPTY_COPY,
            ...contents[locale],
        };
    });

    return next;
}

export default function HomeHeroEdit({
    hero,
    contents,
    actions,
    pages,
    fallbackImageUrl,
    locales,
}: {
    hero: HeroRecord;
    contents: Record<string, Partial<LocaleCopy>>;
    actions: Option[];
    pages: Option[];
    fallbackImageUrl: string | null;
    locales: string[];
}) {
    const { t } = useTranslation();
    const pageLocale = usePage().props.locale;
    const submitTo = homeHeroRoutes.update.form(wayfinderLocale());
    const form = useForm<HeroForm>(
        { url: submitTo.action, method: submitTo.method },
        {
            title: hero.title,
            title_accent: hero.title_accent,
            tagline: hero.tagline,
            show_counter: hero.show_counter,
            primary_action: hero.primary_action,
            primary_target: hero.primary_target,
            secondary_action: hero.secondary_action,
            secondary_target: hero.secondary_target,
            tertiary_action: hero.tertiary_action,
            tertiary_target: hero.tertiary_target,
            image: null,
            remove_image: false,
            media_type: hero.media_type,
            contents: contentsFromProps(contents, locales),
        },
    );

    const [activeLocale, setActiveLocale] = useState<HeroLocale>(() =>
        asHeroLocale(String(pageLocale ?? wayfinderLocale()), locales),
    );
    const [previewFileUrl, setPreviewFileUrl] = useState<string | null>(null);
    const [uploading, setUploading] = useState(false);
    const isVideo = form.data.media_type === 'video';
    const localeCopy = form.data.contents[activeLocale] ?? EMPTY_COPY;
    const previewImage = isVideo
        ? hero.media.desktop_poster
        : (previewFileUrl ??
          (form.data.remove_image ? null : hero.image_url) ??
          fallbackImageUrl);

    const existingFiles: ExistingFile[] =
        hero.image_url && !form.data.image && !form.data.remove_image
            ? [
                  {
                      id: 'current',
                      path: hero.image_url,
                      url: hero.image_url,
                      mime_type: 'image/*',
                  },
              ]
            : [];

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (uploading) {
            return;
        }

        form.submit({ forceFormData: true });
    };

    const setLocaleField = (field: keyof LocaleCopy, value: string) => {
        form.setData('contents', {
            ...form.data.contents,
            [activeLocale]: {
                ...form.data.contents[activeLocale],
                [field]: value,
            },
        });
    };

    const setSlot = (
        slot: Slot,
        field: 'label' | 'action' | 'target',
        value: string,
    ) => {
        if (field === 'label') {
            setLocaleField(`${slot}_label`, value);

            return;
        }

        form.setData(`${slot}_${field}`, value);
    };

    const fieldError = (path: string): string | undefined =>
        (form.errors as Record<string, string | undefined>)[path];

    return (
        <>
            <Head title={t('Home hero')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Home hero')}
                    description={t(
                        'Photograph, copy, and buttons for the opening image on the homepage.',
                    )}
                    icon={ImageIcon}
                />
                <form onSubmit={submit} className="w-full space-y-6">
                    <AdminResourceShell
                        className="xl:grid-cols-[minmax(0,1fr)_24rem]"
                        aside={
                            <>
                                <AdminPanel title={t('Preview')}>
                                    <HeroPreview
                                        shared={form.data}
                                        copy={localeCopy}
                                        imageUrl={previewImage}
                                        actions={actions}
                                        localeLabel={
                                            LOCALE_LABELS[activeLocale] ??
                                            activeLocale
                                        }
                                    />
                                    <p className="mt-3 text-xs text-muted-foreground">
                                        {t(
                                            'The number on the site comes from inventory.',
                                        )}
                                    </p>
                                </AdminPanel>
                                <AdminPanel title={t('Save')}>
                                    <fieldset
                                        disabled={uploading}
                                        className="space-y-3"
                                    >
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'Write NL, EN and FR yourself. No automatic translation.',
                                            )}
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
                                            {t('Save home hero')}
                                        </Button>
                                    </fieldset>
                                </AdminPanel>
                            </>
                        }
                    >
                        <AdminPanel
                            title={t('Background')}
                            description={t(
                                'Choose what fills the opening screen of the homepage, then save.',
                            )}
                        >
                            <div
                                role="radiogroup"
                                aria-label={t('Background')}
                                className="flex flex-wrap gap-6"
                            >
                                {BACKGROUNDS.map((option) => (
                                    <label
                                        key={option.value}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <input
                                            type="radio"
                                            name="media_type"
                                            value={option.value}
                                            disabled={uploading}
                                            checked={
                                                form.data.media_type ===
                                                option.value
                                            }
                                            onChange={() =>
                                                form.setData(
                                                    'media_type',
                                                    option.value,
                                                )
                                            }
                                        />
                                        {t(option.name)}
                                    </label>
                                ))}
                            </div>
                            <InputError
                                className="mt-2"
                                message={form.errors.media_type}
                            />
                        </AdminPanel>

                        {isVideo ? (
                            <HomeHeroMediaPanel
                                media={hero.media}
                                busy={uploading || form.processing}
                                onBusyChange={setUploading}
                            />
                        ) : null}

                        <AdminPanel
                            title={t('Photography')}
                            description={t(
                                'When no photograph is uploaded, the current mansion photograph stays in place.',
                            )}
                            className={isVideo ? 'hidden' : undefined}
                        >
                            <FileUpload
                                accept="image/png,image/jpeg,image/webp"
                                maxSize={false}
                                value={form.data.image}
                                onChange={(file) => {
                                    const next = (file as File | null) ?? null;
                                    form.setData('image', next);
                                    form.setData('remove_image', false);
                                    setPreviewFileUrl((current) => {
                                        if (current) {
                                            URL.revokeObjectURL(current);
                                        }

                                        return next
                                            ? URL.createObjectURL(next)
                                            : null;
                                    });
                                }}
                                existingFiles={existingFiles}
                                onRemoveExisting={() =>
                                    form.setData('remove_image', true)
                                }
                                placeholder={t(
                                    'Drag & drop an image, or click to browse',
                                )}
                                hint={t('PNG, JPG or WEBP')}
                                error={form.errors.image}
                            />
                        </AdminPanel>

                        <AdminPanel
                            title={t('Wordmark & tagline')}
                            description={t(
                                'The wordmark and brand tagline stay the same in every language.',
                            )}
                        >
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    id="title"
                                    label={t('Title')}
                                    value={form.data.title}
                                    error={form.errors.title}
                                    onChange={(value) =>
                                        form.setData('title', value)
                                    }
                                />
                                <Field
                                    id="title_accent"
                                    label={t('Title line 2')}
                                    value={form.data.title_accent}
                                    error={form.errors.title_accent}
                                    onChange={(value) =>
                                        form.setData('title_accent', value)
                                    }
                                />
                                <Field
                                    id="tagline"
                                    label={t('Tagline')}
                                    value={form.data.tagline}
                                    error={form.errors.tagline}
                                    className="sm:col-span-2"
                                    onChange={(value) =>
                                        form.setData('tagline', value)
                                    }
                                />
                            </div>
                        </AdminPanel>

                        <AdminPanel
                            title={t('Language copy')}
                            description={t(
                                'Switch language to edit that locale. Eyebrow, button labels, and counter text change with the tab. The preview follows your selection.',
                            )}
                        >
                            <div className="mb-6 flex flex-wrap gap-2">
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
                                                asHeroLocale(locale, locales),
                                            )
                                        }
                                    >
                                        {LOCALE_LABELS[locale] ?? locale}
                                    </Button>
                                ))}
                            </div>

                            <div className="space-y-8">
                                <div className="space-y-4">
                                    <h3 className="text-sm font-medium">
                                        {t('Text')}
                                    </h3>
                                    <Field
                                        id={`eyebrow_${activeLocale}`}
                                        label={t('Eyebrow')}
                                        value={localeCopy.eyebrow}
                                        error={fieldError(
                                            `contents.${activeLocale}.eyebrow`,
                                        )}
                                        onChange={(value) =>
                                            setLocaleField('eyebrow', value)
                                        }
                                    />
                                </div>

                                <div className="space-y-4">
                                    <div className="space-y-1">
                                        <h3 className="text-sm font-medium">
                                            {t('Buttons')}
                                        </h3>
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'Labels change with the selected language. Destinations stay the same for every locale.',
                                            )}
                                        </p>
                                    </div>
                                    <div className="space-y-6">
                                        {SLOTS.map((slot) => (
                                            <ButtonSlotFields
                                                key={slot.key}
                                                slot={slot.key}
                                                title={t(slot.title)}
                                                label={
                                                    localeCopy[
                                                        `${slot.key}_label`
                                                    ]
                                                }
                                                action={
                                                    form.data[
                                                        `${slot.key}_action`
                                                    ]
                                                }
                                                target={
                                                    form.data[
                                                        `${slot.key}_target`
                                                    ]
                                                }
                                                labelError={fieldError(
                                                    `contents.${activeLocale}.${slot.key}_label`,
                                                )}
                                                actionError={
                                                    form.errors[
                                                        `${slot.key}_action`
                                                    ]
                                                }
                                                targetError={
                                                    form.errors[
                                                        `${slot.key}_target`
                                                    ]
                                                }
                                                actions={actions}
                                                pages={pages}
                                                onChange={setSlot}
                                            />
                                        ))}
                                    </div>
                                </div>

                                <div className="space-y-4">
                                    <div className="space-y-1">
                                        <h3 className="text-sm font-medium">
                                            {t('Counter')}
                                        </h3>
                                        <p className="text-xs text-muted-foreground">
                                            {t(
                                                'The number comes from inventory. Only the caption is editable per language.',
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="show_counter"
                                            checked={form.data.show_counter}
                                            onCheckedChange={(checked) =>
                                                form.setData(
                                                    'show_counter',
                                                    checked === true,
                                                )
                                            }
                                        />
                                        <Label htmlFor="show_counter">
                                            {t('Show the live stock')}
                                        </Label>
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field
                                            id={`counter_line_one_${activeLocale}`}
                                            label={t('Line 1')}
                                            value={localeCopy.counter_line_one}
                                            error={fieldError(
                                                `contents.${activeLocale}.counter_line_one`,
                                            )}
                                            onChange={(value) =>
                                                setLocaleField(
                                                    'counter_line_one',
                                                    value,
                                                )
                                            }
                                        />
                                        <Field
                                            id={`counter_line_two_${activeLocale}`}
                                            label={t('Line 2')}
                                            value={localeCopy.counter_line_two}
                                            error={fieldError(
                                                `contents.${activeLocale}.counter_line_two`,
                                            )}
                                            onChange={(value) =>
                                                setLocaleField(
                                                    'counter_line_two',
                                                    value,
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                            </div>
                        </AdminPanel>
                    </AdminResourceShell>
                </form>
            </div>
        </>
    );
}

function Field({
    id,
    label,
    value,
    error,
    className,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    error?: string;
    className?: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className={className ? `space-y-2 ${className}` : 'space-y-2'}>
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            />
            <InputError message={error} />
        </div>
    );
}

function ButtonSlotFields({
    slot,
    title,
    label,
    action,
    target,
    labelError,
    actionError,
    targetError,
    actions,
    pages,
    onChange,
}: {
    slot: Slot;
    title: string;
    label: string;
    action: string;
    target: string;
    labelError?: string;
    actionError?: string;
    targetError?: string;
    actions: Option[];
    pages: Option[];
    onChange: (
        slot: Slot,
        field: 'label' | 'action' | 'target',
        value: string,
    ) => void;
}) {
    const { t } = useTranslation();

    return (
        <fieldset className="space-y-4 rounded-lg border bg-muted/20 p-4">
            <legend className="px-1 text-sm font-medium">{title}</legend>
            <div className="grid gap-4 lg:grid-cols-2">
                <Field
                    id={`${slot}_label`}
                    label={t('Button label')}
                    value={label}
                    error={labelError}
                    onChange={(value) => onChange(slot, 'label', value)}
                />
                <div className="space-y-2">
                    <Label htmlFor={`${slot}_action`}>{t('Destination')}</Label>
                    <Select
                        value={action}
                        onValueChange={(value) =>
                            onChange(slot, 'action', value)
                        }
                    >
                        <SelectTrigger id={`${slot}_action`} className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {actions.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {t(option.label)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={actionError} />
                </div>
                {action === 'maison_page' ? (
                    <div className="space-y-2 lg:col-span-2">
                        <Label htmlFor={`${slot}_target`}>{t('Page')}</Label>
                        <Select
                            value={target || undefined}
                            onValueChange={(value) =>
                                onChange(slot, 'target', value)
                            }
                        >
                            <SelectTrigger
                                id={`${slot}_target`}
                                className="w-full"
                            >
                                <SelectValue
                                    placeholder={t('Choose a Maison page.')}
                                />
                            </SelectTrigger>
                            <SelectContent>
                                {pages.map((option) => (
                                    <SelectItem
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {t(option.label)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={targetError} />
                    </div>
                ) : null}
                {action === 'external' ? (
                    <Field
                        id={`${slot}_target`}
                        label={t('HTTPS address')}
                        value={target}
                        error={targetError}
                        className="lg:col-span-2"
                        onChange={(value) => onChange(slot, 'target', value)}
                    />
                ) : null}
            </div>
        </fieldset>
    );
}

function HeroPreview({
    shared,
    copy,
    imageUrl,
    actions,
    localeLabel,
}: {
    shared: HeroForm;
    copy: LocaleCopy;
    imageUrl: string | null;
    actions: Option[];
    localeLabel: string;
}) {
    const { t } = useTranslation();
    const visible = SLOTS.filter((slot) => {
        const action = shared[`${slot.key}_action`];
        const label = copy[`${slot.key}_label`];

        return action !== 'hidden' && label.trim() !== '';
    });

    return (
        <div className="space-y-2">
            <p className="text-xs font-medium text-muted-foreground">
                {t('Preview locale')}: {localeLabel}
            </p>
            <div className="relative aspect-4/5 overflow-hidden rounded-lg bg-[#291c18] text-[#f4efe6]">
                {imageUrl ? (
                    <img
                        src={imageUrl}
                        alt=""
                        className="absolute inset-0 h-full w-full object-cover"
                    />
                ) : null}
                <div className="absolute inset-0 bg-linear-to-b from-[#291c18]/25 via-transparent to-[#291c18]/85" />
                <div className="relative flex h-full flex-col justify-end p-4">
                    <p className="text-[8px] tracking-[0.28em] text-[#c4a574] uppercase">
                        {copy.eyebrow}
                    </p>
                    <p className="mt-2 font-serif text-3xl leading-none tracking-[0.12em] uppercase">
                        {shared.title}
                    </p>
                    <p className="mt-1 font-serif text-lg tracking-[0.16em] text-[#f4efe6]/60 uppercase">
                        {shared.title_accent}
                    </p>
                    <div className="my-3 h-px w-8 bg-[#c4a574]" />
                    <p className="text-[8px] leading-relaxed tracking-[0.18em] text-[#c4a574] uppercase">
                        {shared.tagline}
                    </p>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {visible.map((slot, index) => {
                            const action = actions.find(
                                (option) =>
                                    option.value ===
                                    shared[`${slot.key}_action`],
                            );

                            return (
                                <span
                                    key={slot.key}
                                    className={cn(
                                        index === 0
                                            ? 'border border-[#f4efe6]/40 px-2 py-1 text-[8px] tracking-[0.16em] uppercase'
                                            : 'border-b border-[#f4efe6]/30 pb-0.5 text-[8px] tracking-[0.16em] text-[#f4efe6]/70 uppercase',
                                    )}
                                >
                                    {copy[`${slot.key}_label`]}
                                    <span className="sr-only">
                                        {action ? t(action.label) : ''}
                                    </span>
                                </span>
                            );
                        })}
                    </div>
                    {shared.show_counter ? (
                        <div className="absolute top-4 right-4 text-right">
                            <div className="font-serif text-4xl leading-none text-[#c4a574]">
                                00
                            </div>
                            <div className="mt-1 text-[7px] tracking-[0.22em] text-[#f4efe6]/70 uppercase">
                                {copy.counter_line_one}
                                <br />
                                {copy.counter_line_two}
                            </div>
                        </div>
                    ) : null}
                </div>
            </div>
        </div>
    );
}
