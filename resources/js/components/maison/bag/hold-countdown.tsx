import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';

function secondsLeft(expiresAt: string, now: number): number {
    return Math.max(
        0,
        Math.ceil((new Date(expiresAt).getTime() - now) / 1000),
    );
}

function clock(totalSeconds: number): string {
    const minutes = Math.floor(totalSeconds / 60);
    const seconds = totalSeconds % 60;

    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
}

/**
 * "Nº 027 is held for you for another 14:52 min". When it reaches zero the bag
 * is read again: the server has let the number go and drops the line.
 */
export function HoldCountdown({
    expiresAt,
    number,
}: {
    expiresAt: string;
    number: string;
}) {
    const { t } = useTranslation();
    const [now, setNow] = useState(() => Date.now());
    const remaining = secondsLeft(expiresAt, now);

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, []);

    useEffect(() => {
        if (remaining > 0) {
            return;
        }

        // A clock a little ahead of the server's can reach zero early, so ask again.
        const reload = () => router.reload({ only: ['bag', 'cartCount'] });
        const retry = window.setInterval(reload, 3000);

        reload();

        return () => window.clearInterval(retry);
    }, [remaining]);

    return (
        <p
            role="timer"
            className="mt-2 inline-flex items-center gap-2 bg-gold/10 px-3 py-1.5 font-sans text-[11px] text-choc"
        >
            <span
                aria-hidden="true"
                className="size-1.5 shrink-0 rounded-full bg-gold"
            />
            <span>
                {t('{{number}} is held for you for another {{time}} min', {
                    number,
                    time: clock(remaining),
                })}
            </span>
        </p>
    );
}
