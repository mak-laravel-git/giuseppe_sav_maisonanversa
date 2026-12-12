import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { gift as cartGift } from '@/actions/App/Http/Controllers/Maison/CartController';
import { modalInputClassName } from '@/components/maison/modals/maison-modal';
import { useLocale } from '@/hooks/use-locale';
import { cn } from '@/lib/utils';
import type { BagTexts, CartGiftData } from '@/types/cart';

/**
 * "This is a gift": a handwritten card with the member's message, and a packing
 * slip without prices. The choice is saved as they make it, and the panel reads it
 * afresh each time it opens, so the fields keep what was typed while it is open.
 */
export function BagGift({
    gift,
    texts,
}: {
    gift: CartGiftData;
    texts: BagTexts;
}) {
    const { locale } = useLocale();
    const [isGift, setIsGift] = useState(gift.is_gift);
    const [message, setMessage] = useState(gift.message);
    const timer = useRef<number | null>(null);


    useEffect(
        () => () => {
            if (timer.current !== null) {
                window.clearTimeout(timer.current);
            }
        },
        [],
    );

    function save(nextIsGift: boolean, nextMessage: string): void {
        if (timer.current !== null) {
            window.clearTimeout(timer.current);
            timer.current = null;
        }

        router.put(
            cartGift.url(locale),
            { is_gift: nextIsGift, message: nextMessage },
            { preserveScroll: true, preserveState: true, only: ['bag'] },
        );
    }

    function saveSoon(nextMessage: string): void {
        if (timer.current !== null) {
            window.clearTimeout(timer.current);
        }

        timer.current = window.setTimeout(() => save(true, nextMessage), 600);
    }

    return (
        <div className="border-t border-gold/20 py-5">
            <label className="flex cursor-pointer items-start gap-3">
                <input
                    type="checkbox"
                    checked={isGift}
                    onChange={(event) => {
                        setIsGift(event.target.checked);
                        save(event.target.checked, message);
                    }}
                    className="mt-1"
                />
                <span>
                    <span className="block font-sans text-[13px] text-choc">
                        {texts.gift_label}
                    </span>
                    <span className="block font-sans text-[11px] leading-[1.5] text-choc3">
                        {texts.gift_helper}
                    </span>
                </span>
            </label>

            {isGift ? (
                <div className="mt-3">
                    <textarea
                        value={message}
                        maxLength={gift.max_length}
                        onChange={(event) => {
                            setMessage(event.target.value);
                            saveSoon(event.target.value);
                        }}
                        onBlur={() => save(true, message)}
                        placeholder={texts.gift_placeholder}
                        aria-label={texts.gift_placeholder}
                        className={cn(
                            modalInputClassName,
                            'min-h-[84px] w-full max-w-full resize-y font-sans text-[13px] break-words',
                        )}
                    />
                    <p className="mt-1 text-right font-sans text-[10px] text-choc3">
                        {message.length} / {gift.max_length}
                    </p>
                </div>
            ) : null}
        </div>
    );
}
