import { router, useForm } from '@inertiajs/react';
import { Languages, Loader2, RefreshCw, TriangleAlert } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { TranslationSourceNote } from '@/components/admin/translation-source-note';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import products from '@/routes/admin/products';

type LocaleCopy = {
    name: string;
    eyebrow: string;
    hero_eyebrow: string;
    hero_subtitle: string;
    description: string;
    long_description: string;
    expected_delivery_label: string;
    meta_title: string;
    meta_description: string;
    meta_keywords: string;
};

type TranslationStatus = {
    name: boolean;
    eyebrow: boolean;
    hero_eyebrow: boolean;
    hero_subtitle: boolean;
    description: boolean;
    long_description: boolean;
    expected_delivery_label: boolean;
    meta_title: boolean;
    meta_description: boolean;
    meta_keywords: boolean;
};

type ProductLocale = 'nl' | 'en' | 'fr';

interface ProductTranslationsDialogProps {
    productId: number;
    locales: string[];
    translations: Record<string, LocaleCopy>;
    translationStatus: Record<string, TranslationStatus>;
    /** The language each field was written in. */
    translationSources: Record<string, string>;
}

/** Props reloaded in the background after a DeepL run is queued. */
const REFRESH_PROPS = [
    'product',
    'translations',
    'translationStatus',
    'translationSources',
];

const LOCALE_LABEL_KEYS: Record<string, string> = {
    nl: 'Nederlands',
    en: 'English',
    fr: 'Français',
};

const FIELD_LABEL_KEYS: [keyof LocaleCopy, string][] = [
    ['name', 'Name'],
    ['eyebrow', 'Product label'],
    ['hero_eyebrow', 'Hero eyebrow'],
    ['hero_subtitle', 'Hero subtitle'],
    ['description', 'Product description'],
    ['long_description', 'Extended description'],
    ['expected_delivery_label', 'Expected delivery'],
    ['meta_title', 'Meta title'],
    ['meta_description', 'Meta description'],
    ['meta_keywords', 'Meta keywords'],
];

function emptyLocaleCopy(): LocaleCopy {
    return {
        name: '',
        eyebrow: '',
        hero_eyebrow: '',
        hero_subtitle: '',
        description: '',
        long_description: '',
        expected_delivery_label: '',
        meta_title: '',
        meta_description: '',
        meta_keywords: '',
    };
}

function initialFormData(translations: Record<string, LocaleCopy>) {
    return {
        nl: { ...emptyLocaleCopy(), ...translations.nl },
        en: { ...emptyLocaleCopy(), ...translations.en },
        fr: { ...emptyLocaleCopy(), ...translations.fr },
    };
}

export function ProductTranslationsDialog({
    productId,
    locales,
    translations,
    translationStatus,
    translationSources,
}: ProductTranslationsDialogProps) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const [open, setOpen] = useState(false);
    const [translating, setTranslating] = useState(false);
    const [activeLocale, setActiveLocale] = useState<ProductLocale>(
        locales.includes(locale) ? (locale as ProductLocale) : 'nl',
    );

    const form = useForm(
        products.translations.update({
            locale,
            product: productId,
        }),
        initialFormData(translations),
    );

    function handleOpenChange(nextOpen: boolean) {
        if (nextOpen) {
            setActiveLocale(
                locales.includes(locale)
                    ? (locale as ProductLocale)
                    : ((locales[0] as ProductLocale | undefined) ?? 'nl'),
            );
            form.setData(initialFormData(translations));
        }

        setOpen(nextOpen);
    }

    // Fields written in the active language are the source of the other languages.
    const sourceFields = FIELD_LABEL_KEYS.filter(
        ([column]) => translationSources[column] === activeLocale,
    ).map(([, label]) => t(label));

    function submit(event: FormEvent) {
        event.preventDefault();

        // Only the active language is sent; the other languages stay untouched.
        form.transform((data) => ({
            target_locale: activeLocale,
            [activeLocale]: data[activeLocale],
        }));
        form.submit({
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    }

    function retranslate(targetLocale: ProductLocale) {
        setTranslating(true);
        router.post(
            products.translate({ locale, product: productId }).url,
            { target_locale: targetLocale },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);

                    // The queue worker needs a moment; refresh what the dialog reads.
                    [4000, 12000].forEach((delay) =>
                        window.setTimeout(
                            () => router.reload({ only: REFRESH_PROPS }),
                            delay,
                        ),
                    );
                },
                onFinish: () => setTranslating(false),
            },
        );
    }

    const hasPendingTranslations = locales.some((code) => {
        const status = translationStatus[code];

        return (
            !status?.name ||
            !status?.eyebrow ||
            !status?.hero_eyebrow ||
            !status?.hero_subtitle ||
            !status?.description ||
            !status?.long_description ||
            !status?.expected_delivery_label ||
            !status?.meta_title ||
            !status?.meta_description ||
            !status?.meta_keywords
        );
    });

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button variant="outline" className="w-full">
                    <Languages className="h-4 w-4" />
                    {t('Translations')}
                </Button>
            </DialogTrigger>
            <DialogContent
                className="admin-kit max-h-[90vh] overflow-y-auto border-border bg-card text-card-foreground shadow-[0_12px_40px_rgba(41,28,24,0.55)] sm:max-w-4xl"
                onOpenAutoFocus={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>{t('Translations')}</DialogTitle>
                    <DialogDescription className="text-muted-foreground">
                        {t(
                            'Edit the text per language. Saving a translation here never calls DeepL; Retranslate regenerates the selected language with DeepL.',
                        )}
                    </DialogDescription>
                </DialogHeader>

                {hasPendingTranslations && (
                    <Alert className="border-primary/35 bg-muted text-foreground">
                        <TriangleAlert className="h-4 w-4 text-primary" />
                        <AlertDescription className="text-muted-foreground">
                            {t(
                                'Some translations are still missing. Use Retranslate on the language tab to generate them with DeepL.',
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="flex flex-wrap gap-2">
                    {locales.map((code) => (
                        <Button
                            key={code}
                            type="button"
                            size="sm"
                            variant={
                                activeLocale === code ? 'default' : 'outline'
                            }
                            onClick={() =>
                                setActiveLocale(code as ProductLocale)
                            }
                        >
                            {t(LOCALE_LABEL_KEYS[code] ?? code.toUpperCase())}
                        </Button>
                    ))}
                </div>

                <TranslationSourceNote fields={sourceFields} />

                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-name`}>
                            {t('Name')}
                        </Label>
                        <Input
                            id={`${activeLocale}-name`}
                            value={form.data[activeLocale]?.name ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.name`,
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.name` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-eyebrow`}>
                            {t('Product label')}
                        </Label>
                        <Input
                            id={`${activeLocale}-eyebrow`}
                            value={form.data[activeLocale]?.eyebrow ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.eyebrow`,
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.eyebrow` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-hero_eyebrow`}>
                            {t('Hero eyebrow')}
                        </Label>
                        <Input
                            id={`${activeLocale}-hero_eyebrow`}
                            value={form.data[activeLocale]?.hero_eyebrow ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.hero_eyebrow`,
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.hero_eyebrow` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-hero_subtitle`}>
                            {t('Hero subtitle')}
                        </Label>
                        <Textarea
                            id={`${activeLocale}-hero_subtitle`}
                            value={form.data[activeLocale]?.hero_subtitle ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.hero_subtitle`,
                                    event.target.value,
                                )
                            }
                            className="min-h-24 resize-y"
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.hero_subtitle` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-description`}>
                            {t('Product description')}
                        </Label>
                        <Textarea
                            id={`${activeLocale}-description`}
                            value={form.data[activeLocale]?.description ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.description`,
                                    event.target.value,
                                )
                            }
                            className="min-h-32 resize-y"
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.description` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-long_description`}>
                            {t('Extended description')}
                        </Label>
                        <Textarea
                            id={`${activeLocale}-long_description`}
                            value={
                                form.data[activeLocale]?.long_description ?? ''
                            }
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.long_description`,
                                    event.target.value,
                                )
                            }
                            className="min-h-64 resize-y"
                        />
                        <p className="text-xs text-muted-foreground">
                            {t(
                                'Blank line = new paragraph. Start a line with ## for a subheading.',
                            )}
                        </p>
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.long_description` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label
                            htmlFor={`${activeLocale}-expected_delivery_label`}
                        >
                            {t('Expected delivery')}
                        </Label>
                        <Input
                            id={`${activeLocale}-expected_delivery_label`}
                            value={
                                form.data[activeLocale]
                                    ?.expected_delivery_label ?? ''
                            }
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.expected_delivery_label`,
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.expected_delivery_label` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-meta_title`}>
                            {t('Meta title')}
                        </Label>
                        <Input
                            id={`${activeLocale}-meta_title`}
                            value={form.data[activeLocale]?.meta_title ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.meta_title`,
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.meta_title` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-meta_description`}>
                            {t('Meta description')}
                        </Label>
                        <Textarea
                            id={`${activeLocale}-meta_description`}
                            value={
                                form.data[activeLocale]?.meta_description ?? ''
                            }
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.meta_description`,
                                    event.target.value,
                                )
                            }
                            className="min-h-24 resize-y"
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.meta_description` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor={`${activeLocale}-meta_keywords`}>
                            {t('Meta keywords')}
                        </Label>
                        <Input
                            id={`${activeLocale}-meta_keywords`}
                            value={form.data[activeLocale]?.meta_keywords ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    `${activeLocale}.meta_keywords`,
                                    event.target.value,
                                )
                            }
                        />
                        <InputError
                            message={
                                form.errors[
                                    `${activeLocale}.meta_keywords` as keyof typeof form.errors
                                ]
                            }
                        />
                    </div>

                    <DialogFooter className="flex-col gap-2 sm:flex-row sm:justify-between">
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={translating || form.processing}
                                onClick={() => retranslate(activeLocale)}
                            >
                                {translating ? (
                                    <Loader2 className="h-4 w-4 animate-spin" />
                                ) : (
                                    <RefreshCw className="h-4 w-4" />
                                )}
                                {t('Retranslate ({{locale}})', {
                                    locale: t(LOCALE_LABEL_KEYS[activeLocale]),
                                })}
                            </Button>
                        </div>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2 className="h-4 w-4 animate-spin" />
                            ) : null}
                            {t('Save translations')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
