import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { MaisonLink } from '@/components/maison/maison-link';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { SuccessPanel } from '@/components/maison/ui/success-panel';
import { useLocale } from '@/hooks/use-locale';
import { notify } from '@/routes/maison/products';

/**
 * Asks to be mailed once when a coming soon product goes on sale. The Heritage
 * Letter is a separate choice and stays off until ticked.
 */
export function ProductNotifyForm({ slug }: { slug: string }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { auth } = usePage().props;
    const [sent, setSent] = useState(false);
    const form = useForm({
        email: auth?.user?.email ?? '',
        newsletter: false as boolean,
        website: '',
    });

    if (sent) {
        return (
            <SuccessPanel title={t('We will let you know')} icon="✓">
                <p>
                    {t(
                        'We will send you one email when this product is available.',
                    )}
                </p>
            </SuccessPanel>
        );
    }

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(notify.url({ locale, product: slug }), {
                    preserveScroll: true,
                    onSuccess: () => setSent(true),
                });
            }}
            className="flex flex-col gap-3 border border-gold/30 p-5"
        >
            <p className="font-sans text-[9px] tracking-[0.22em] text-gold uppercase">
                {t('Coming soon')}
            </p>
            <p className="text-sm leading-relaxed text-choc3">
                {t('Leave your email address and we will tell you first.')}
            </p>

            <input
                type="text"
                name="website"
                tabIndex={-1}
                autoComplete="off"
                className="hidden"
                value={form.data.website}
                onChange={(event) =>
                    form.setData('website', event.target.value)
                }
            />

            <label className="sr-only" htmlFor="notify-email">
                {t('Your email address')}
            </label>
            <input
                id="notify-email"
                type="email"
                required
                autoComplete="email"
                value={form.data.email}
                onChange={(event) => form.setData('email', event.target.value)}
                placeholder={t('Your email address')}
                className="min-w-0 border border-gold/25 bg-transparent px-4 py-3.5 font-sans text-[13px] text-choc outline-none placeholder:text-stone focus:border-gold"
            />

            {form.errors.email && (
                <p role="alert" className="text-[13px] text-choc3">
                    {form.errors.email}
                </p>
            )}

            <label className="flex items-start gap-2.5 text-[13px] text-choc3">
                <input
                    type="checkbox"
                    checked={form.data.newsletter}
                    onChange={(event) =>
                        form.setData('newsletter', event.target.checked)
                    }
                    className="mt-0.5 size-4 shrink-0 accent-gold"
                />
                {t('Also send me the Heritage Letter')}
            </label>

            <MaisonButton
                type="submit"
                variant="filled"
                block
                disabled={form.processing}
            >
                {form.processing ? t('Working...') : t('Notify me')}
            </MaisonButton>

            <p className="font-sans text-[10px] tracking-[0.08em] text-stone">
                {t('By signing up you agree to our privacy policy.')}{' '}
                <MaisonLink
                    to="privacy"
                    className="underline underline-offset-2 hover:text-gold"
                >
                    {t('Privacy Policy')}
                </MaisonLink>
            </p>
        </form>
    );
}
