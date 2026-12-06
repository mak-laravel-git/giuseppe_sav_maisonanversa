import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { ProductLongDescriptionBlock } from '@/types/product';

/** Small gold capitals shared by the toggle and the subheadings. */
const GOLD_CAPITALS =
    'font-sans text-[11px] uppercase tracking-[0.28em] text-[#9C7A4E]';

/**
 * Expandable long description under the short product description.
 *
 * The text always stays in the page HTML (only visually hidden while closed) so
 * search engines can read it; `inert` keeps it out of the tab order and away from
 * screen readers until it is opened.
 */
export function ProductLongDescription({
    blocks,
}: {
    blocks: ProductLongDescriptionBlock[];
}) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const panelId = useId();

    if (blocks.length === 0) {
        return null;
    }

    return (
        <div>
            <button
                type="button"
                aria-expanded={open}
                aria-controls={panelId}
                onClick={() => setOpen((current) => !current)}
                className={cn(
                    GOLD_CAPITALS,
                    'mt-4 cursor-pointer border-b border-[#9C7A4E] pb-0.5 leading-none',
                )}
            >
                {open ? t('Show less ↑') : t('Read more ↓')}
            </button>

            <div
                id={panelId}
                className={cn(
                    'grid transition-[grid-template-rows] duration-500 ease-in-out motion-reduce:transition-none',
                    open ? 'grid-rows-[1fr]' : 'grid-rows-[0fr]',
                )}
            >
                <div
                    inert={!open}
                    className={cn(
                        'min-h-0 overflow-hidden transition-[visibility]',
                        open ? 'visible' : 'invisible motion-safe:delay-500',
                    )}
                >
                    <div className="space-y-4 pt-5">
                        {blocks.map((block, index) =>
                            block.type === 'heading' ? (
                                <h3
                                    key={index}
                                    className={cn(
                                        GOLD_CAPITALS,
                                        'pt-2 font-medium',
                                    )}
                                >
                                    {block.text}
                                </h3>
                            ) : (
                                <p
                                    key={index}
                                    className="text-[15px] leading-[1.85] whitespace-pre-line text-choc3"
                                >
                                    {block.text}
                                </p>
                            ),
                        )}
                    </div>
                </div>
            </div>
        </div>
    );
}
