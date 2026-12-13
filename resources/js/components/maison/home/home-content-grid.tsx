import { MaisonLink } from '@/components/maison/maison-link';
import { PlaceholderImage } from '@/components/maison/placeholder-image';
import { Reveal } from '@/components/maison/ui/reveal';
import type { ImageAssetName } from '@/lib/imagery';
import type { MaisonPage } from '@/lib/maison-navigation';
import type { HomeContentCard } from '@/types/home-content';

/**
 * Four editorial doorways under the pre-order band. Real links rather than
 * click handlers on a div, so the destinations are crawlable and middle-click
 * works — the prototype's `onclick="showPage(...)"` on a div did neither.
 */
export function HomeContentGrid({
    content,
}: {
    content: { cards: HomeContentCard[] };
}) {
    return (
        <div className="grid grid-cols-1 bg-choc text-cream ma-md:grid-cols-2 ma-lg:grid-cols-4">
            {content.cards.map((card) => (
                <Reveal key={card.link} as="div">
                    <MaisonLink
                        to={card.to as MaisonPage}
                        className="group flex min-h-80 flex-col border-b border-gold/8 px-9 py-12 transition-colors hover:bg-gold/4 ma-md:border-r ma-lg:border-b-0 ma-lg:last:border-r-0"
                    >
                        <div className="-mx-9 -mt-12 mb-6 h-40 overflow-hidden">
                            <PlaceholderImage
                                asset={card.asset as ImageAssetName}
                                ratio={null}
                                alt={card.title}
                                captioned={false}
                                overlay="linear-gradient(to top, rgba(41,28,24,0.55) 0%, rgba(41,28,24,0.15) 100%)"
                                className="h-full w-full [&_img]:h-full [&_img]:w-full [&_img]:object-cover [&_img]:object-center"
                            />
                        </div>
                        <div className="mb-1.5 font-sans text-[9px] font-medium tracking-[0.28em] text-gold uppercase">
                            {card.eye}
                        </div>
                        <h2 className="mb-2.5 font-serif text-xl leading-[1.3] font-medium text-cream">
                            {card.title}
                        </h2>
                        {card.desc !== null ? (
                            <p className="flex-1 text-[13px] leading-[1.7] text-stone">
                                {card.desc}
                            </p>
                        ) : (
                            <div className="flex-1" />
                        )}
                        <div className="mt-5 inline-flex items-center gap-2 border-b border-gold/25 pb-0.5 font-sans text-[8px] tracking-[0.25em] text-gold uppercase transition-colors group-hover:border-gold">
                            {card.link}
                        </div>
                    </MaisonLink>
                </Reveal>
            ))}
        </div>
    );
}
