export type HomeContentLocale = 'nl' | 'en' | 'fr';

export type HomeStoryValue = {
    title: string;
    desc: string;
};

export type HomeUnboxingStep = {
    number: string;
    title: string;
    desc: string;
};

export type HomeCircleBenefit = {
    icon: string;
    title: string;
    desc: string;
};

export type HomeContentCard = {
    to: string;
    asset: string;
    eye: string;
    title: string;
    desc: string | null;
    link: string;
};

export type HomeContentPayload = {
    marquee: { items: string[] } | null;
    intro: { eyebrow: string; quote: string } | null;
    story: {
        eyebrow: string;
        title: string;
        body: string;
        ctaLabel: string;
        panelBrand: string;
        panelTagline: string;
        panelLocation: string;
        panelImageUrl: string | null;
        values: HomeStoryValue[];
    } | null;
    antwerp: {
        eyebrow: string;
        title: string;
        body: string;
        stat1Line1: string;
        stat1Line2: string;
        stat2Line1: string;
        stat2Line2: string;
        stat3Line1: string;
        imageAlt: string;
        imageCaption: string;
        imageUrl: string | null;
    } | null;
    product: {
        eyebrow: string;
        titleLine1: string;
        titleLine2: string;
        titleLine3: string;
        intro: string;
        ctaLabel: string;
        coverBrand: string;
        coverLocation: string;
        statusAvailable: string;
        statusComingSoon: string;
        statusSoldOut: string;
        piecesLine1: string;
        piecesLine2: string;
        numberedLine1: string;
        numberedLine2: string;
        name: string;
        features: string[];
    } | null;
    register: {
        eyebrow: string;
        title: string;
        body: string;
        ctaLabel: string;
        counterLabel: string;
    } | null;
    unboxing: {
        eyebrow: string;
        titleLine1: string;
        titleLine2: string;
        body: string;
        ctaLabel: string;
        steps: HomeUnboxingStep[];
    } | null;
    circle: {
        eyebrow: string;
        titlePrefix: string;
        titleBrand: string;
        body: string;
        ctaLabel: string;
        benefits: HomeCircleBenefit[];
    } | null;
    contentGrid: { cards: HomeContentCard[] } | null;
    manifesto: { line: string } | null;
    newsletter: {
        eyebrow: string;
        titleLine1: string;
        titleLine2: string;
        body: string;
    } | null;
};

export type HomeContentFieldGroup = {
    title: string;
    hint: string | null;
    localized: string[];
    shared: string[];
    image: string | null;
};

export type HomeContentSectionMeta = {
    id: string;
    label: string;
    description: string;
    visible: string;
    groups: HomeContentFieldGroup[];
};
