import { MaisonLink } from '@/components/maison/maison-link';
import { Eyebrow } from '@/components/maison/ui/eyebrow';
import { Reveal } from '@/components/maison/ui/reveal';
import { Section, Wrap } from '@/components/maison/ui/section';
import { TextLink } from '@/components/maison/ui/text-link';
import { useLocale } from '@/hooks/use-locale';
import { foundingProductUrl } from '@/lib/maison-navigation';
import type { HomeUnboxingStep } from '@/types/home-content';

export function HomeUnboxing({
    content,
}: {
    content: {
        eyebrow: string;
        titleLine1: string;
        titleLine2: string;
        body: string;
        ctaLabel: string;
        steps: HomeUnboxingStep[];
    };
}) {
    const { locale } = useLocale();

    return (
        <Section tone="dark">
            <Wrap>
                <Reveal className="mb-12 grid items-end gap-8 md:grid-cols-[1fr_2fr] md:gap-12">
                    <div>
                        <Eyebrow>{content.eyebrow}</Eyebrow>
                        <h2 className="mt-3 font-serif text-[clamp(26px,3vw,40px)] leading-[1.2] font-medium tracking-[0.06em] uppercase">
                            {content.titleLine1}
                            <br />
                            {content.titleLine2}
                        </h2>
                    </div>
                    <div>
                        <p className="mb-5 text-[15px] leading-[1.85] text-sand">
                            {content.body}
                        </p>
                        <TextLink
                            as={MaisonLink}
                            tone="light"
                            href={foundingProductUrl(locale)}
                        >
                            {content.ctaLabel}
                        </TextLink>
                    </div>
                </Reveal>

                <div className="grid grid-cols-2 gap-0.5 ma-lg:grid-cols-6 md:grid-cols-3">
                    {content.steps.map((step) => (
                        <Reveal
                            key={step.number}
                            className="border border-gold/10 bg-white/3 px-5 pt-7 pb-6 transition-colors hover:border-gold/25 hover:bg-gold/5"
                        >
                            <div className="mb-3.5 font-serif text-[44px] leading-none font-light text-gold/18">
                                {step.number}
                            </div>
                            <div className="mb-2 font-sans text-[9px] font-medium tracking-[0.2em] text-gold uppercase">
                                {step.title}
                            </div>
                            <div className="text-[12px] leading-[1.65] text-sand">
                                {step.desc}
                            </div>
                        </Reveal>
                    ))}
                </div>
            </Wrap>
        </Section>
    );
}
