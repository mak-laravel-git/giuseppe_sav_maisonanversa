import type { LucideIcon } from 'lucide-react';
import {
    Heart,
    HelpCircle,
    Mail,
    MessageSquare,
    Package,
    PenLine,
} from 'lucide-react';

export type SiteShared = {
    phone: string | null;
    whatsapp: string;
    emailHello: string;
    emailPress: string;
    instagramUrl: string;
    whatsappHref: string;
    phoneHref: string | null;
    emailHelloHref: string;
    emailPressHref: string;
};

/** The editable "conversation with the House" copy, resolved per locale by the server. */
export type BureauContent = {
    greeting: { morning: string; afternoon: string; evening: string };
    bubble: string;
    direct: Array<{ label: string; value: string }>;
};

export type ContactTopicOption = { value: string; label: string };

/** The subjects of the contact form that other panels link to. */
export type ContactTopicValue = 'order' | 'care';

export type BureauPanelId = 'schrijf' | 'bestel' | 'care' | 'faq' | 'feedback';

type BureauLinkBubble = {
    kind: 'link';
    icon: LucideIcon;
    name: string;
    sub: string;
    href: string;
};

type BureauPanelBubble = {
    kind: 'panel';
    icon: LucideIcon;
    name: string;
    sub: string;
    panel: BureauPanelId;
};

export type BureauBubble = BureauLinkBubble | BureauPanelBubble;

export function buildBureauBubbles(site: SiteShared): BureauBubble[] {
    return [
        {
            kind: 'panel',
            icon: PenLine,
            name: 'Write to us',
            sub: 'A message to the House',
            panel: 'schrijf',
        },
        {
            kind: 'link',
            icon: Mail,
            name: 'Email us',
            sub: site.emailHello,
            href: site.emailHelloHref,
        },
        {
            kind: 'panel',
            icon: Package,
            name: 'Order status',
            sub: 'Track your order',
            panel: 'bestel',
        },
        {
            kind: 'panel',
            icon: Heart,
            name: 'Maison Care',
            sub: 'Maintenance & warranty',
            panel: 'care',
        },
        {
            kind: 'panel',
            icon: HelpCircle,
            name: 'Frequently asked questions',
            sub: 'FAQ',
            panel: 'faq',
        },
        {
            kind: 'panel',
            icon: MessageSquare,
            name: 'Your feedback',
            sub: 'Feedback',
            panel: 'feedback',
        },
    ];
}

export function buildContactDockItems(
    site: SiteShared,
): Array<
    | { icon: LucideIcon; label: string; href: string }
    | { icon: LucideIcon; label: string; panel: BureauPanelId }
> {
    return [
        { icon: PenLine, label: 'Write to us', panel: 'schrijf' },
        { icon: Mail, label: 'Email us', href: site.emailHelloHref },
        { icon: Package, label: 'Order status', panel: 'bestel' },
        { icon: Heart, label: 'Maison Care', panel: 'care' },
        { icon: HelpCircle, label: 'Frequently asked questions', panel: 'faq' },
        { icon: MessageSquare, label: 'Your feedback', panel: 'feedback' },
    ];
}

export const BUREAU_PANEL_IDS: readonly BureauPanelId[] = [
    'schrijf',
    'bestel',
    'care',
    'faq',
    'feedback',
] as const;
