import { MaisonLink } from '@/components/maison/maison-link';
import { Eyebrow } from '@/components/maison/ui/eyebrow';
import { GoldRule } from '@/components/maison/ui/gold-rule';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { Reveal } from '@/components/maison/ui/reveal';
import { Section, Wrap } from '@/components/maison/ui/section';
import type { HomeCircleBenefit } from '@/types/home-content';

export function HomeCircle({
    content,
}: {
    content: {
        eyebrow: string;
        titlePrefix: string;
        titleBrand: string;
        body: string;
        ctaLabel: string;
        benefits: HomeCircleBenefit[];
    };
}) {
    return (
        <Section tone="cream">
            <Wrap>
                <Reveal className="mx-auto mb-16 max-w-160 text-center">
                    <Eyebrow tone="gold2" className="text-center">
                        {content.eyebrow}
                    </Eyebrow>
                    <GoldRule center className="mx-auto" />
                    <h2 className="mb-5 font-serif text-[clamp(30px,4vw,52px)] leading-[1.1] font-medium">
                        {content.titlePrefix}{' '}
                        <em className="text-gold2 italic">
                            {content.titleBrand}
                        </em>
                    </h2>
                    <p className="text-base leading-[1.85] text-choc3">
                        {content.body}
                    </p>
                </Reveal>

                <div className="mb-13 grid gap-0.5 ma-lg:grid-cols-3 md:grid-cols-2">
                    {content.benefits.map((benefit) => (
                        <Reveal
                            key={benefit.title}
                            className="border border-gold/15 bg-cream2 px-7 py-8 transition-colors hover:border-gold/40"
                        >
                            <span
                                aria-hidden="true"
                                className="mb-4.5 flex size-7.5 items-center justify-center rounded-full border border-gold2 text-[12px] text-gold2"
                            >
                                {benefit.icon}
                            </span>
                            <h3 className="mb-2 font-serif text-xl font-medium text-choc">
                                {benefit.title}
                            </h3>
                            <p className="text-[14px] leading-[1.7] text-choc3">
                                {benefit.desc}
                            </p>
                        </Reveal>
                    ))}
                </div>

                <div className="text-center">
                    <MaisonButton as={MaisonLink} variant="choc" to="circle">
                        {content.ctaLabel}
                    </MaisonButton>
                </div>
            </Wrap>
        </Section>
    );
}
