import { Link, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import {
    store as claimStore,
    update as claimUpdate,
} from '@/actions/App/Http/Controllers/Maison/GuestAccountClaimController';
import { modalInputClassName } from '@/components/maison/modals/maison-modal';
import { MaisonSeoHead } from '@/components/maison/seo/maison-seo-head';
import { useShellActions } from '@/components/maison/shell/shell-actions';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { PageHero } from '@/components/maison/ui/page-hero';
import { Section, Wrap } from '@/components/maison/ui/section';
import { useLocale } from '@/hooks/use-locale';

type ClaimState = 'invalid' | 'register' | 'login' | 'attach' | 'wrong_account';

type ClaimProps = {
    state: ClaimState;
    email?: string;
    name?: string;
    reference?: string | null;
    genders?: { value: string; label: string }[];
};

/**
 * Where the link in a guest order's email lands: open an account with the email
 * the order was paid with, or add the order to the account that has it.
 */
export default function ClaimAccount(props: ClaimProps) {
    const { t } = useTranslation();

    return (
        <>
            <MaisonSeoHead />

            <PageHero
                eyebrow={t('Your order')}
                title={
                    <>
                        {t('Keep your order in your')} <em>{t('account')}</em>
                    </>
                }
                subtitle={
                    props.reference
                        ? t('Order {{reference}}', {
                              reference: props.reference,
                          })
                        : undefined
                }
            />

            <Section tone="cream" className="py-16">
                <Wrap>
                    <div className="mx-auto max-w-md">
                        <ClaimBody {...props} />
                    </div>
                </Wrap>
            </Section>
        </>
    );
}

function ClaimBody(props: ClaimProps) {
    const { t } = useTranslation();
    const { openAuth } = useShellActions();
    const { locale } = useLocale();
    const { auth } = usePage().props;

    if (props.state === 'invalid') {
        return (
            <div className="text-center">
                <p className="mb-6 font-serif text-xl text-choc">
                    {t(
                        'This link has already been used or has expired. If you have opened your account, you will find your order there.',
                    )}
                </p>
                {auth?.user ? (
                    <MaisonButton
                        as={Link}
                        variant="choc"
                        href={`/${locale}/member/orders`}
                    >
                        {t('My orders')}
                    </MaisonButton>
                ) : (
                    <MaisonButton
                        variant="choc"
                        onClick={() => openAuth('login')}
                    >
                        {t('Log in')}
                    </MaisonButton>
                )}
            </div>
        );
    }

    if (props.state === 'login') {
        return (
            <div className="text-center">
                <p className="mb-6 font-serif text-xl text-choc">
                    {t(
                        'There is already an account with {{email}}. Log in to add this order to it.',
                        { email: props.email },
                    )}
                </p>
                <MaisonButton variant="choc" onClick={() => openAuth('login')}>
                    {t('Log in')}
                </MaisonButton>
            </div>
        );
    }

    if (props.state === 'wrong_account') {
        return (
            <p className="text-center font-serif text-xl text-choc">
                {t(
                    'You are logged in with another account. Log out and open this link again to add the order to the account with {{email}}.',
                    { email: props.email },
                )}
            </p>
        );
    }

    if (props.state === 'attach') {
        return <AttachOrder />;
    }

    return <RegisterAccount {...props} />;
}

function AttachOrder() {
    const { t } = useTranslation();
    const { locale } = useLocale();

    return (
        <div className="text-center">
            <p className="mb-6 font-serif text-xl text-choc">
                {t('Add this order to your account.')}
            </p>
            <MaisonButton
                variant="choc"
                onClick={() =>
                    router.put(
                        claimUpdate.url({ locale, token: tokenFromPath() }),
                    )
                }
            >
                {t('Add to my account')}
            </MaisonButton>
        </div>
    );
}

function RegisterAccount({ email, name, genders }: ClaimProps) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const form = useForm({
        name: name ?? '',
        gender: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.post(claimStore.url({ locale, token: tokenFromPath() }));
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-3.5">
            <p className="font-sans text-[10px] tracking-[0.22em] text-gold uppercase">
                {t('Open your account')}
            </p>

            <input
                type="email"
                value={email ?? ''}
                readOnly
                aria-label={t('Email address')}
                className={modalInputClassName}
            />

            <input
                type="text"
                required
                value={form.data.name}
                onChange={(event) => form.setData('name', event.target.value)}
                placeholder={t('Full name')}
                aria-label={t('Full name')}
                autoComplete="name"
                className={modalInputClassName}
            />
            <FieldError message={form.errors.name} />

            <select
                required
                value={form.data.gender}
                onChange={(event) => form.setData('gender', event.target.value)}
                aria-label={t('Gender')}
                className={modalInputClassName}
            >
                <option value="" disabled>
                    {t('Gender')}
                </option>
                {(genders ?? []).map((option) => (
                    <option key={option.value} value={option.value}>
                        {t(option.label)}
                    </option>
                ))}
            </select>
            <FieldError message={form.errors.gender} />

            <input
                type="password"
                required
                value={form.data.password}
                onChange={(event) =>
                    form.setData('password', event.target.value)
                }
                placeholder={t('Password')}
                aria-label={t('Password')}
                autoComplete="new-password"
                className={modalInputClassName}
            />
            <FieldError message={form.errors.password} />

            <input
                type="password"
                required
                value={form.data.password_confirmation}
                onChange={(event) =>
                    form.setData('password_confirmation', event.target.value)
                }
                placeholder={t('Confirm password')}
                aria-label={t('Confirm password')}
                autoComplete="new-password"
                className={modalInputClassName}
            />

            <MaisonButton
                type="submit"
                variant="choc"
                block
                disabled={form.processing}
            >
                {form.processing ? t('Working...') : t('Open my account')}
            </MaisonButton>
        </form>
    );
}

/** The secret is the last part of the link; it is never kept in page props. */
function tokenFromPath(): string {
    const parts = window.location.pathname.split('/').filter(Boolean);

    return parts[parts.length - 1] ?? '';
}

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }

    return (
        <p role="alert" className="-mt-2 text-[12px] text-choc3">
            {message}
        </p>
    );
}
