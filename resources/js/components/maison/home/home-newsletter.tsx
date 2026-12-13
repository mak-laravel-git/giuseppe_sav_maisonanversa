import { HeritageLetterForm } from '@/components/maison/heritage-letter-form';
import { Eyebrow } from '@/components/maison/ui/eyebrow';

export function HomeNewsletter({
    content,
}: {
    content: {
        eyebrow: string;
        titleLine1: string;
        titleLine2: string;
        body: string;
    };
}) {
    return (
        <div
            id="nl-home"
            className="grid items-center gap-10 border-t border-gold/15 bg-choc px-8 py-18 text-cream md:grid-cols-2 md:gap-15 md:px-20"
        >
            <div>
                <Eyebrow>{content.eyebrow}</Eyebrow>
                <h2 className="mt-3 mb-2.5 font-serif text-[clamp(24px,2.8vw,36px)] leading-[1.2] font-medium tracking-[0.06em] uppercase">
                    {content.titleLine1}
                    <br />
                    {content.titleLine2}
                </h2>
                <p className="text-[14px] leading-[1.8] text-sand">
                    {content.body}
                </p>
            </div>

            <HeritageLetterForm source="home" />
        </div>
    );
}
