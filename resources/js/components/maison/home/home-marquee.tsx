/**
 * The dark ticker under the hero. The track is rendered twice so the CSS
 * animation can travel exactly half its width and land where it started —
 * which is why `marquee-track` lives in the stylesheet rather than in GSAP.
 */
export function HomeMarquee({ items }: { items: string[] }) {
    const row = (
        <>
            {items.map((item) => (
                <span key={item} className="contents">
                    <span className="px-9 font-sans text-[9px] font-light tracking-[0.3em] text-cream/85 uppercase">
                        {item}
                    </span>
                    <span
                        aria-hidden="true"
                        className="text-[8px] text-gold/50"
                    >
                        ·
                    </span>
                </span>
            ))}
        </>
    );

    return (
        <div className="overflow-hidden border-y border-gold/15 bg-choc py-3.5">
            <div className="marquee-track flex w-max">
                <div className="flex shrink-0 items-center">{row}</div>
                <div aria-hidden="true" className="flex shrink-0 items-center">
                    {row}
                </div>
            </div>
        </div>
    );
}
