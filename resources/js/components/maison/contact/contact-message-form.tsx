import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { useBureauVisitor } from '@/components/maison/contact/bureau-form';
import type { ContactTopicOption } from '@/components/maison/contact/contact-data';
import { MaisonLink } from '@/components/maison/maison-link';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { SuccessPanel } from '@/components/maison/ui/success-panel';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';
import { message as storeMessage } from '@/routes/maison/contact';

const fieldClassName =
    'w-full rounded border border-gold/25 bg-black/30 px-3.5 py-3 font-sans text-[13px] text-cream outline-none placeholder:text-sand/60 focus:border-gold aria-invalid:border-[#d98b7a]';

function FormField({
    label,
    htmlFor,
    error,
    optional = false,
    className,
    children,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    optional?: boolean;
    className?: string;
    children: ReactNode;
}) {
    const { t } = useTranslation();

    return (
        <div className={cn('grid gap-1.5', className)}>
            <label
                htmlFor={htmlFor}
                className="font-sans text-[10px] tracking-[0.18em] text-sand uppercase"
            >
                {t(label)}
                {optional ? ` (${t('optional')})` : ' *'}
            </label>
            {children}
            {error ? (
                <p
                    id={`${htmlFor}-error`}
                    role="alert"
                    className="font-sans text-[12px] text-[#d98b7a]"
                >
                    {error}
                </p>
            ) : null}
        </div>
    );
}

/**
 * The "Write to us" form: name, email, subject, optional order number and a
 * message. It posts through Inertia without a page reload, shows every error next
 * to its field, and swaps itself for a thank-you note once the message is sent.
 */
export function ContactMessageForm({
    topics,
    topic,
    onTopicChange,
}: {
    topics: ContactTopicOption[];
    topic: string;
    onTopicChange: (topic: string) => void;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const visitor = useBureauVisitor();
    const id = useId();

    return (
        <Form
            {...storeMessage.form(locale)}
            noValidate
            className="mt-4 grid gap-4"
            options={{ preserveScroll: true }}
            resetOnSuccess
        >
            {({ processing, wasSuccessful, errors }) =>
                wasSuccessful ? (
                    <SuccessPanel
                        title={t('Thank you.')}
                        icon="✓"
                        className="text-left [&_div]:text-sand [&_h3]:text-cream"
                    >
                        <p>
                            {t(
                                'Thank you. We will answer you personally, within 24 hours on business days.',
                            )}
                        </p>
                    </SuccessPanel>
                ) : (
                    <>
                        <input
                            type="text"
                            name="website"
                            tabIndex={-1}
                            autoComplete="off"
                            aria-hidden="true"
                            className="hidden"
                            defaultValue=""
                        />

                        <div className="grid gap-4 ma-sm:grid-cols-2">
                            <FormField
                                label="Name"
                                htmlFor={`${id}-name`}
                                error={errors.name}
                            >
                                <input
                                    id={`${id}-name`}
                                    name="name"
                                    autoComplete="name"
                                    defaultValue={visitor.name}
                                    placeholder={t('Your name')}
                                    aria-invalid={Boolean(errors.name)}
                                    aria-describedby={
                                        errors.name
                                            ? `${id}-name-error`
                                            : undefined
                                    }
                                    className={fieldClassName}
                                />
                            </FormField>
                            <FormField
                                label="Email"
                                htmlFor={`${id}-email`}
                                error={errors.email}
                            >
                                <input
                                    id={`${id}-email`}
                                    name="email"
                                    type="email"
                                    autoComplete="email"
                                    defaultValue={visitor.email}
                                    placeholder={t('name@example.com')}
                                    aria-invalid={Boolean(errors.email)}
                                    aria-describedby={
                                        errors.email
                                            ? `${id}-email-error`
                                            : undefined
                                    }
                                    className={fieldClassName}
                                />
                            </FormField>
                        </div>

                        <FormField
                            label="Subject"
                            htmlFor={`${id}-topic`}
                            error={errors.topic}
                        >
                            <select
                                id={`${id}-topic`}
                                name="topic"
                                value={topic}
                                onChange={(event) =>
                                    onTopicChange(event.target.value)
                                }
                                aria-invalid={Boolean(errors.topic)}
                                aria-describedby={
                                    errors.topic
                                        ? `${id}-topic-error`
                                        : undefined
                                }
                                className={fieldClassName}
                            >
                                <option value="">
                                    {t('Choose a subject')}
                                </option>
                                {topics.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {t(option.label)}
                                    </option>
                                ))}
                            </select>
                        </FormField>

                        <FormField
                            label="Order number"
                            htmlFor={`${id}-order`}
                            error={errors.order_number}
                            optional
                        >
                            <input
                                id={`${id}-order`}
                                name="order_number"
                                placeholder={t('e.g. MA-0027')}
                                aria-invalid={Boolean(errors.order_number)}
                                aria-describedby={
                                    errors.order_number
                                        ? `${id}-order-error`
                                        : undefined
                                }
                                className={fieldClassName}
                            />
                        </FormField>

                        <FormField
                            label="Message"
                            htmlFor={`${id}-message`}
                            error={errors.message}
                        >
                            <textarea
                                id={`${id}-message`}
                                name="message"
                                rows={5}
                                placeholder={t('How can we help you?')}
                                aria-invalid={Boolean(errors.message)}
                                aria-describedby={
                                    errors.message
                                        ? `${id}-message-error`
                                        : undefined
                                }
                                className={cn(fieldClassName, 'resize-y')}
                            />
                        </FormField>

                        <div className="flex flex-col gap-3 ma-sm:flex-row ma-sm:items-center ma-sm:justify-between">
                            <p className="font-sans text-[11px] leading-[1.7] text-sand">
                                {t('We only use your details to answer you.')}{' '}
                                <MaisonLink
                                    to="privacy"
                                    className="text-gold underline underline-offset-2"
                                >
                                    {t('See our privacy policy.')}
                                </MaisonLink>
                            </p>
                            <MaisonButton
                                type="submit"
                                variant="gold"
                                disabled={processing}
                            >
                                {processing ? t('Working...') : t('Send')}
                            </MaisonButton>
                        </div>
                    </>
                )
            }
        </Form>
    );
}
