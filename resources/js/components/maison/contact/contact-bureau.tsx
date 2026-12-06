import { usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import type { ReactNode } from 'react';
import { Trans, useTranslation } from 'react-i18next';
import {
    BureauFieldRow,
    BureauForm,
    BureauInput,
    BureauSelect,
    BureauTextarea,
    useBureauVisitor,
} from '@/components/maison/contact/bureau-form';
import {
    BUREAU_PANEL_IDS,
    buildBureauBubbles,
} from '@/components/maison/contact/contact-data';
import type {
    BureauContent,
    BureauPanelId,
    ContactTopicOption,
    ContactTopicValue,
    SiteShared,
} from '@/components/maison/contact/contact-data';
import { ContactFaq } from '@/components/maison/contact/contact-faq';
import { ContactMessageForm } from '@/components/maison/contact/contact-message-form';
import { Section, Wrap } from '@/components/maison/ui/section';
import { cn } from '@/lib/utils';

const PANEL_TITLES: Record<BureauPanelId, string> = {
    schrijf: 'Write to the House',
    bestel: 'Track your order',
    care: 'Maison Care',
    faq: 'Frequently asked questions',
    feedback: 'Your feedback',
};

type Mood = 'morning' | 'afternoon' | 'evening';

/**
 * The part of the day in Antwerp, the same rule as the opening page: 05–12
 * morning, 12–18 afternoon, anything later evening (night uses the evening
 * greeting, because a night greeting is a farewell). `?light=` forces one, and
 * the inline script in app.blade.php already stores the result on <html>.
 */
function antwerpMood(): Mood {
    const stored = document.documentElement.dataset.light;

    if (stored === 'morning' || stored === 'afternoon') {
        return stored;
    }

    if (stored === 'evening' || stored === 'night') {
        return 'evening';
    }

    const hour = Number(
        new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Europe/Brussels',
            hour: 'numeric',
            hourCycle: 'h23',
        }).format(new Date()),
    );

    if (hour >= 5 && hour < 12) {
        return 'morning';
    }

    return hour >= 12 && hour < 18 ? 'afternoon' : 'evening';
}

function useAntwerpMood(): Mood {
    return useSyncExternalStore(
        () => () => undefined,
        antwerpMood,
        () => 'afternoon',
    );
}

function BureauBubbleButton({
    icon: Icon,
    name,
    sub,
    active,
    onClick,
}: {
    icon: LucideIcon;
    name: string;
    sub: string;
    active: boolean;
    onClick: () => void;
}) {
    const { t } = useTranslation();

    return (
        <button
            type="button"
            aria-expanded={active}
            onClick={onClick}
            className={cn(
                'flex w-full cursor-pointer items-center gap-3.5 rounded-[22px_22px_6px_22px] border bg-gold/5 px-5.5 py-3.75 text-left font-sans text-cream transition-all hover:translate-x-0.5 hover:border-gold hover:bg-gold/14',
                active ? 'border-gold bg-gold/14' : 'border-gold/35',
            )}
        >
            <Icon className="size-5.5 shrink-0 text-gold" />
            <span className="flex flex-col gap-0.5">
                <span className="text-sm tracking-[0.02em]">{t(name)}</span>
                <span className="text-[9px] tracking-[0.18em] text-sand uppercase">
                    {t(sub)}
                </span>
            </span>
        </button>
    );
}

function BureauBubbleLink({
    icon: Icon,
    name,
    sub,
    href,
}: {
    icon: LucideIcon;
    name: string;
    sub: string;
    href: string;
}) {
    const { t } = useTranslation();
    const external = href.startsWith('http');

    return (
        <a
            href={href}
            target={external ? '_blank' : undefined}
            rel={external ? 'noopener noreferrer' : undefined}
            className="flex w-full items-center gap-3.5 rounded-[22px_22px_6px_22px] border border-gold/35 bg-gold/5 px-5.5 py-3.75 text-left font-sans text-cream no-underline transition-all hover:translate-x-0.5 hover:border-gold hover:bg-gold/14"
        >
            <Icon className="size-5.5 shrink-0 text-gold" />
            <span className="flex flex-col gap-0.5">
                <span className="text-sm tracking-[0.02em]">{t(name)}</span>
                <span className="text-[9px] tracking-[0.18em] text-sand uppercase">
                    {sub.includes('@') ? sub : t(sub)}
                </span>
            </span>
        </a>
    );
}

/**
 * The left column: the House as a correspondent. An avatar with the monogram, a
 * greeting that follows the time of day, a message bubble (the sharp corner
 * bottom left, mirroring the option buttons) and a quiet list of direct contacts.
 * All copy comes from the admin per language.
 */
function BureauHouse({ content }: { content: BureauContent }) {
    const { t } = useTranslation();
    const mood = useAntwerpMood();

    return (
        <div className="flex flex-col gap-8 ma-lg:sticky ma-lg:top-[calc(var(--topbar-h)+var(--nav-h)+32px)] ma-lg:self-start">
            <div className="flex items-center gap-3.5">
                <span
                    aria-hidden="true"
                    className="flex size-12 shrink-0 items-center justify-center rounded-full border-[1.5px] border-gold bg-choc2 font-serif text-lg text-gold"
                >
                    MA
                </span>
                <div className="flex flex-col gap-1">
                    <span className="font-serif text-lg text-cream">
                        {t('The Bureau')}
                    </span>
                    <span className="flex items-center gap-2 font-sans text-[9px] tracking-[0.18em] text-sand uppercase">
                        <span
                            aria-hidden="true"
                            className="size-1.5 rounded-full bg-[#5fae7a]"
                        />
                        {t('Reply within 24 hours')}
                    </span>
                </div>
            </div>

            <div className="rounded-[22px_22px_22px_6px] border border-gold/35 bg-gold/5 px-6 py-5.5 font-serif text-[17px] leading-[1.7] text-cream">
                <p>{content.greeting[mood]}.</p>
                <p className="mt-1 whitespace-pre-line">{content.bubble}</p>
            </div>

            <section aria-labelledby="bureau-direct">
                <h2
                    id="bureau-direct"
                    className="mb-2 font-sans text-[9px] tracking-[0.22em] text-sand uppercase"
                >
                    {t('Direct')}
                </h2>
                <dl>
                    {content.direct.map((row) => (
                        <div
                            key={`${row.label}-${row.value}`}
                            className="flex items-baseline justify-between gap-6 border-t border-gold/15 py-3 font-sans text-[13px]"
                        >
                            <dt className="text-[9px] tracking-[0.18em] text-sand uppercase">
                                {row.label}
                            </dt>
                            <dd className="text-right font-serif text-[15px] text-cream">
                                {row.value.includes('@') ? (
                                    <a
                                        href={`mailto:${row.value}`}
                                        className="text-cream underline decoration-gold/40 underline-offset-4 transition-colors hover:text-gold"
                                    >
                                        {row.value}
                                    </a>
                                ) : (
                                    row.value
                                )}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>
        </div>
    );
}

function BureauPanel({
    id,
    open,
    title,
    children,
}: {
    id: BureauPanelId;
    open: boolean;
    title: string;
    children: ReactNode;
}) {
    const { t } = useTranslation();

    if (!open) {
        return null;
    }

    return (
        <div
            id={`bp-${id}`}
            className="w-full animate-in rounded-lg border border-gold/20 bg-black/18 px-7 py-7.5 duration-300 fade-in slide-in-from-bottom-2"
        >
            <h2 className="mb-2 font-serif text-[22px] font-normal text-cream">
                {t(title)}
            </h2>
            {children}
        </div>
    );
}

function BureauNote({ children }: { children: string }) {
    const { t } = useTranslation();

    return (
        <p className="mt-3.5 font-sans text-[10px] tracking-[0.18em] text-gold uppercase opacity-80">
            {t(children)}
        </p>
    );
}

/** The "contact form" words inside a sentence: opens the form with a subject. */
function formLinkComponents(onOpen: () => void) {
    return {
        formLink: (
            <button
                type="button"
                onClick={onOpen}
                className="cursor-pointer text-gold underline underline-offset-2 transition-colors hover:text-cream"
            />
        ),
    };
}

function BureauPanelBody({
    id,
    faqs,
    topics,
    topic,
    onTopicChange,
    onOpenForm,
}: {
    id: BureauPanelId;
    faqs: Array<{ question: string; answer: string }>;
    topics: ContactTopicOption[];
    topic: string;
    onTopicChange: (topic: string) => void;
    onOpenForm: (topic: ContactTopicValue) => void;
}) {
    const { t } = useTranslation();
    const visitor = useBureauVisitor();

    switch (id) {
        case 'schrijf':
            return (
                <ContactMessageForm
                    topics={topics}
                    topic={topic}
                    onTopicChange={onTopicChange}
                />
            );
        case 'bestel':
            return (
                <>
                    <p className="text-sm leading-[1.8] text-sand">
                        <Trans
                            i18nKey="Once Heritage Nº 001 delivers, you can track the status of your edition number here. Until then, we will look up your reservation manually — send us your name or reservation number by email or the <formLink>contact form</formLink>."
                            components={formLinkComponents(() =>
                                onOpenForm('order'),
                            )}
                        />
                    </p>
                    <BureauNote>Coming soon — final at launch</BureauNote>
                </>
            );
        case 'care':
            return (
                <>
                    <p className="text-sm leading-[1.8] text-sand">
                        {t(
                            'Each Heritage racket is hand-finished and deserves ongoing care. We advise on leather maintenance, repairs and warranty. When in doubt, send the racket back to us for inspection.',
                        )}
                    </p>
                    <p className="mt-3 text-sm leading-[1.8] text-sand">
                        <Trans
                            i18nKey="Questions about care or warranty? Use the <formLink>contact form</formLink> and we will answer personally."
                            components={formLinkComponents(() =>
                                onOpenForm('care'),
                            )}
                        />
                    </p>
                </>
            );
        case 'faq':
            return <ContactFaq faqs={faqs} />;
        case 'feedback':
            return (
                <>
                    <p className="text-sm leading-[1.8] text-sand">
                        {t(
                            'Your feedback shapes the house. Tell us what you thought — from the site to the racket.',
                        )}
                    </p>
                    <BureauForm kind="feedback" submitLabel="Send feedback">
                        <BureauFieldRow>
                            <BureauInput
                                name="name"
                                placeholder="Name"
                                required
                                defaultValue={visitor.name}
                            />
                            <BureauInput
                                name="email"
                                type="email"
                                placeholder="Email address"
                                required
                                defaultValue={visitor.email}
                            />
                        </BureauFieldRow>
                        <BureauSelect
                            name="ervaring"
                            options={[
                                'Your experience',
                                'Excellent',
                                'Good',
                                'Neutral',
                                'Could be better',
                            ]}
                            className="col-span-full"
                        />
                        <BureauTextarea
                            name="message"
                            rows={4}
                            placeholder="Your feedback..."
                        />
                    </BureauForm>
                </>
            );
        default:
            return null;
    }
}

function panelIdFromHash(hash: string): BureauPanelId | null {
    const raw = hash.replace(/^#/, '');
    const id = raw as BureauPanelId;

    return BUREAU_PANEL_IDS.includes(id) ? id : null;
}

function writePanelHash(id: BureauPanelId | null): void {
    const next = id
        ? `#${id}`
        : `${window.location.pathname}${window.location.search}`;
    const current = `${window.location.pathname}${window.location.search}${window.location.hash}`;

    if (current === next || window.location.hash === next) {
        return;
    }

    history.replaceState(null, '', next);
}

function scrollToPanel(id: BureauPanelId): void {
    requestAnimationFrame(() => {
        document.getElementById(`bp-${id}`)?.scrollIntoView({
            behavior: 'smooth',
            block: 'center',
        });
    });
}

/** The "Write to us" panel starts open on desktop, where the form has room beside the House. */
const DESKTOP_QUERY = '(min-width: 1100px)';

function useIsDesktop(): boolean {
    return useSyncExternalStore(
        (notify) => {
            const query = window.matchMedia(DESKTOP_QUERY);
            query.addEventListener('change', notify);

            return () => query.removeEventListener('change', notify);
        },
        () => window.matchMedia(DESKTOP_QUERY).matches,
        () => false,
    );
}

/**
 * The contact bureau: the House on the left, chat bubbles on the right that
 * reveal one collapsible panel at a time, directly under the chosen option.
 *
 * Deep links from `ContactDock` and the footer arrive with a URL fragment
 * (`#schrijf`, `#faq`, …). React state owns which panel is open so we never rely
 * on prototype onclick strings or a post-navigation timeout.
 */
export function ContactBureau() {
    const { t } = useTranslation();
    const { site, faqs, bureau, topics } = usePage<{
        site: SiteShared;
        faqs: Array<{ question: string; answer: string }>;
        bureau: BureauContent;
        topics: ContactTopicOption[];
    }>().props;
    const bureauBubbles = buildBureauBubbles(site);
    const [topic, setTopic] = useState('');
    const isDesktop = useIsDesktop();
    /** undefined until the visitor (or a deep link) picks: then desktop opens the form. */
    const [chosenPanel, setOpenPanel] = useState<
        BureauPanelId | null | undefined
    >(() =>
        typeof window !== 'undefined'
            ? (panelIdFromHash(window.location.hash) ?? undefined)
            : undefined,
    );
    const openPanel =
        chosenPanel === undefined
            ? isDesktop
                ? 'schrijf'
                : null
            : chosenPanel;

    function revealPanel(id: BureauPanelId | null) {
        setOpenPanel(id);
        writePanelHash(id);

        if (!id) {
            return;
        }

        scrollToPanel(id);
    }

    function togglePanel(id: BureauPanelId) {
        revealPanel(openPanel === id ? null : id);
    }

    /** A link inside another panel: open the form with that subject chosen. */
    function openForm(nextTopic: ContactTopicValue) {
        setTopic(nextTopic);
        revealPanel('schrijf');
    }

    useEffect(() => {
        const initialId = panelIdFromHash(window.location.hash);

        if (initialId) {
            scrollToPanel(initialId);
        }

        function onHashChange() {
            const id = panelIdFromHash(window.location.hash);
            setOpenPanel(id);

            if (id) {
                scrollToPanel(id);
            }
        }

        window.addEventListener('hashchange', onHashChange);

        return () => window.removeEventListener('hashchange', onHashChange);
    }, []);

    return (
        <Section tone="dark">
            <Wrap>
                <div className="mx-auto grid max-w-280 gap-12 ma-lg:grid-cols-[minmax(0,45fr)_minmax(0,55fr)] ma-lg:gap-18">
                    <BureauHouse content={bureau} />

                    <div className="flex min-w-0 flex-col gap-3">
                        <p className="mb-1 font-sans text-[9px] tracking-[0.22em] text-sand uppercase">
                            {t('What is your question about?')}
                        </p>

                        {bureauBubbles.map((bubble) => (
                            <div
                                key={bubble.name}
                                className="flex flex-col gap-3"
                            >
                                {bubble.kind === 'link' ? (
                                    <BureauBubbleLink
                                        icon={bubble.icon}
                                        name={bubble.name}
                                        sub={bubble.sub}
                                        href={bubble.href}
                                    />
                                ) : (
                                    <BureauBubbleButton
                                        icon={bubble.icon}
                                        name={bubble.name}
                                        sub={bubble.sub}
                                        active={openPanel === bubble.panel}
                                        onClick={() =>
                                            togglePanel(bubble.panel)
                                        }
                                    />
                                )}

                                {bubble.kind === 'panel' ? (
                                    <BureauPanel
                                        id={bubble.panel}
                                        open={openPanel === bubble.panel}
                                        title={PANEL_TITLES[bubble.panel]}
                                    >
                                        <BureauPanelBody
                                            id={bubble.panel}
                                            faqs={faqs}
                                            topics={topics}
                                            topic={topic}
                                            onTopicChange={setTopic}
                                            onOpenForm={openForm}
                                        />
                                    </BureauPanel>
                                ) : null}
                            </div>
                        ))}
                    </div>
                </div>
            </Wrap>
        </Section>
    );
}
