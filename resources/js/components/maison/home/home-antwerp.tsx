import { PlaceholderImage } from '@/components/maison/placeholder-image';
import { Eyebrow } from '@/components/maison/ui/eyebrow';
import { GoldRule } from '@/components/maison/ui/gold-rule';
import { Reveal } from '@/components/maison/ui/reveal';
import { Section, Wrap } from '@/components/maison/ui/section';

export function HomeAntwerp({
    content,
}: {
    content: {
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
    };
}) {
    return (
        <Section tone="dark">
            <Wrap className="grid items-center gap-10 ma-lg:grid-cols-[1.1fr_1fr] ma-lg:gap-16">
                <Reveal>
                    <Eyebrow>{content.eyebrow}</Eyebrow>
                    <GoldRule />
                    <h2 className="mb-6 font-serif text-[clamp(32px,4vw,52px)] leading-[1.1] font-normal tracking-[0.04em] uppercase">
                        {content.title}
                    </h2>
                    <p className="mb-7 text-[15px] leading-[1.85] text-sand">
                        {content.body}
                    </p>
                    <div className="flex flex-wrap gap-12">
                        <Figure
                            value="2026"
                            line1={content.stat1Line1}
                            line2={content.stat1Line2}
                        />
                        <Figure
                            value="100"
                            line1={content.stat2Line1}
                            line2={content.stat2Line2}
                        />
                        <Figure value="1" line1={content.stat3Line1} />
                    </div>
                </Reveal>

                <Reveal className="relative aspect-4/5 w-full overflow-hidden">
                    {content.imageUrl ? (
                        <img
                            src={content.imageUrl}
                            alt={content.imageAlt}
                            className="absolute inset-0 h-full w-full object-cover object-center"
                        />
                    ) : (
                        <PlaceholderImage
                            asset="antwerp-cityscape"
                            ratio={null}
                            alt={content.imageAlt}
                            captioned={false}
                            overlay="linear-gradient(to top, rgba(41,28,24,0.5) 0%, transparent 50%)"
                            className="absolute inset-0 h-full w-full [&_img]:object-cover [&_img]:object-center"
                        />
                    )}
                    {content.imageUrl ? (
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0 bg-linear-to-t from-choc/50 to-transparent"
                        />
                    ) : null}
                    <div className="absolute bottom-6 left-6 font-sans text-[9px] font-light tracking-[0.3em] text-gold uppercase">
                        {content.imageCaption}
                    </div>
                </Reveal>
            </Wrap>
        </Section>
    );
}

function Figure({
    value,
    line1,
    line2,
}: {
    value: string;
    line1: string;
    line2?: string;
}) {
    return (
        <div>
            <div className="font-serif text-[36px] leading-none font-light text-gold lining-nums">
                {value}
            </div>
            <div className="mt-1.5 font-sans text-[9px] font-light tracking-[0.2em] text-sand uppercase">
                {line1}
                {line2 ? (
                    <>
                        <br />
                        {line2}
                    </>
                ) : null}
            </div>
        </div>
    );
}
