import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
    fullSelection,
    ReturnItemsPicker,
    selectionTotal,
} from '@/components/maison/returns/return-items-picker';
import {
    MemberPageHeader,
    MemberPanel,
    MemberSectionTitle,
} from '@/components/member/member-ui';
import { cn } from '@/lib/utils';
import type { OrderItemLine } from '@/types/order';

type ReasonOption = {
    value: string;
    label: string;
    maison_pays_shipping: boolean;
};

type Props = {
    order: {
        id: string;
        reference?: string;
        label: string;
        amount: string;
        items: OrderItemLine[];
    };
    reasons: ReasonOption[];
    returnAddress: string;
};

const STEPS = ['items', 'reason', 'review'] as const;

export default function MemberReturnCreate({
    order,
    reasons,
    returnAddress,
}: Props) {
    const { t } = useTranslation();
    const { locale } = usePage().props;
    const [step, setStep] = useState(0);
    const [reason, setReason] = useState('');
    const [initial] = useState(() => fullSelection(order.items));
    const [selection, setSelection] = useState(initial.items);
    const [bundleSelection, setBundleSelection] = useState(initial.bundleItems);
    const chosenUnits =
        Object.values(selection).reduce((sum, units) => sum + units, 0) +
        Object.values(bundleSelection).reduce(
            (sum, map) =>
                sum + Object.values(map).reduce((inner, qty) => inner + qty, 0),
            0,
        );
    const hasBundleOnly = Object.values(bundleSelection).some((map) =>
        Object.values(map).some((qty) => qty > 0),
    );
    const selected = reasons.find((option) => option.value === reason);
    const damaged = Boolean(selected?.maison_pays_shipping);
    const stepKey = STEPS[step];

    return (
        <>
            <Head title={t('Returns')} />
            <div className="mb-6">
                <Link
                    href={`/${locale}/member/orders/${order.id}`}
                    className="font-sans text-[10px] tracking-[0.18em] text-gold uppercase no-underline hover:text-cream"
                >
                    ← {t('Back to order')}
                </Link>
            </div>

            <MemberPageHeader
                eyebrow={t('Return')}
                title={t('What would you like to return?')}
                description={order.reference}
            />

            <ol className="mb-6 flex flex-wrap gap-2">
                {[t('Items'), t('Reason'), t('Confirm')].map((label, index) => (
                    <li
                        key={label}
                        className={cn(
                            'border px-3 py-2 font-sans text-[10px] tracking-[0.16em] uppercase',
                            index === step
                                ? 'border-cream bg-cream text-choc'
                                : 'border-gold/30 text-sand',
                        )}
                    >
                        {index + 1}. {label}
                    </li>
                ))}
            </ol>

            <Form
                action={`/${locale}/member/orders/${order.id}/returns`}
                method="post"
                encType="multipart/form-data"
                className="space-y-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className={cn(stepKey !== 'items' && 'hidden')}>
                            <MemberPanel>
                                <MemberSectionTitle title={t('Items')} />
                                <ReturnItemsPicker
                                    items={order.items}
                                    value={selection}
                                    bundleValue={bundleSelection}
                                    onChange={setSelection}
                                    onBundleChange={setBundleSelection}
                                />
                                {errors.items || errors.bundle_items ? (
                                    <p className="mt-2 text-sm text-red-300">
                                        {errors.items || errors.bundle_items}
                                    </p>
                                ) : null}
                            </MemberPanel>
                        </div>

                        <div className={cn(stepKey !== 'reason' && 'hidden')}>
                            <MemberPanel>
                                <MemberSectionTitle title={t('Reason')} />
                                <select
                                    name="reason"
                                    aria-label={t('Reason')}
                                    required={stepKey !== 'items'}
                                    value={reason}
                                    onChange={(event) =>
                                        setReason(event.target.value)
                                    }
                                    className="w-full border border-gold/25 bg-choc px-3 py-3 font-sans text-sm text-cream"
                                >
                                    <option value="" disabled>
                                        {t('Choose a reason')}
                                    </option>
                                    {reasons.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {t(option.label)}
                                        </option>
                                    ))}
                                </select>
                                {errors.reason ? (
                                    <p className="mt-2 text-sm text-red-300">
                                        {errors.reason}
                                    </p>
                                ) : null}
                                <textarea
                                    name="comment"
                                    rows={3}
                                    placeholder={t('Optional comment')}
                                    className="mt-3 w-full border border-gold/25 bg-choc px-3 py-3 font-sans text-sm text-cream"
                                />
                                {damaged ? (
                                    <div className="mt-4 space-y-3">
                                        <p className="font-sans text-sm text-sand">
                                            {t(
                                                'We will contact you about return shipping at our expense.',
                                            )}
                                        </p>
                                        <input
                                            type="file"
                                            name="photos[]"
                                            accept="image/png,image/jpeg,image/webp"
                                            multiple
                                            className="block w-full font-sans text-sm text-cream"
                                        />
                                        {errors.photos ? (
                                            <p className="text-sm text-red-300">
                                                {errors.photos}
                                            </p>
                                        ) : null}
                                    </div>
                                ) : null}
                            </MemberPanel>
                        </div>

                        <div className={cn(stepKey !== 'review' && 'hidden')}>
                            <MemberPanel>
                                <MemberSectionTitle title={t('Summary')} />
                                <p className="text-cream">
                                    {hasBundleOnly &&
                                    Object.values(selection).every(
                                        (qty) => qty === 0,
                                    )
                                        ? t(
                                              'The refund amount will be set when your return is approved.',
                                          )
                                        : `${t('Expected refund amount')}: ${selectionTotal(order.items, selection, locale)}`}
                                </p>
                                <p className="mt-2 whitespace-pre-line text-sand">
                                    {returnAddress}
                                </p>
                                <p className="mt-3 font-sans text-sm text-sand">
                                    {damaged
                                        ? t(
                                              'We will contact you about return shipping at our expense.',
                                          )
                                        : t(
                                              'Return shipping costs are yours. We recommend insured shipping with tracking.',
                                          )}
                                </p>
                                <label className="mt-4 flex items-start gap-3 text-cream">
                                    <input
                                        type="checkbox"
                                        name="confirmed"
                                        value="1"
                                        required={stepKey === 'review'}
                                        className="mt-1"
                                    />
                                    <span>
                                        {t(
                                            'I confirm that I want to return these items.',
                                        )}
                                    </span>
                                </label>
                                {errors.confirmed ? (
                                    <p className="mt-2 text-sm text-red-300">
                                        {errors.confirmed}
                                    </p>
                                ) : null}
                            </MemberPanel>
                        </div>

                        <div className="flex flex-wrap gap-3">
                            {step > 0 && (
                                <button
                                    type="button"
                                    onClick={() => setStep(step - 1)}
                                    className="inline-flex min-h-11 items-center justify-center border border-gold/40 px-6 font-sans text-[10px] font-medium tracking-[0.2em] text-cream uppercase"
                                >
                                    {t('Back')}
                                </button>
                            )}
                            {step < STEPS.length - 1 ? (
                                <button
                                    // Its own element, so this click never submits the next step.
                                    key="continue"
                                    type="button"
                                    disabled={
                                        (stepKey === 'items' &&
                                            chosenUnits === 0) ||
                                        (stepKey === 'reason' && reason === '')
                                    }
                                    onClick={() => setStep(step + 1)}
                                    className="inline-flex min-h-11 items-center justify-center border border-cream bg-cream px-6 font-sans text-[10px] font-medium tracking-[0.2em] text-choc uppercase disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    {t('Continue')}
                                </button>
                            ) : (
                                <button
                                    key="confirm"
                                    type="submit"
                                    disabled={processing}
                                    className="inline-flex min-h-11 items-center justify-center border border-cream bg-cream px-6 font-sans text-[10px] font-medium tracking-[0.2em] text-choc uppercase disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    {t('Confirm return')}
                                </button>
                            )}
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
