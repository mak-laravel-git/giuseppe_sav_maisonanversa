import {
    useCallback,
    useEffect,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import { cn } from '@/lib/utils';

export type HeroVideoSet = {
    mp4: string;
    webm: string | null;
    poster: string;
};

export type HeroVideoContent = {
    desktop: HeroVideoSet;
    mobile: HeroVideoSet;
};

const PORTRAIT = '(orientation: portrait)';
const REDUCED_MOTION = '(prefers-reduced-motion: reduce)';

/** A video that has not started by then stays a poster. */
const START_TIMEOUT_MS = 8000;

type NetworkInformation = {
    saveData?: boolean;
    effectiveType?: string;
};

/**
 * Data saver and 2G/3G keep the poster. Safari does not report either, so the
 * start timeout covers a slow connection there.
 */
function connectionAllowsVideo(): boolean {
    const { connection } = navigator as Navigator & {
        connection?: NetworkInformation;
    };

    return (
        connection?.saveData !== true &&
        !['slow-2g', '2g', '3g'].includes(connection?.effectiveType ?? '')
    );
}

function subscribeToNothing(): () => void {
    return () => {};
}

function subscribeToPageLoad(onChange: () => void): () => void {
    window.addEventListener('load', onChange);

    return () => window.removeEventListener('load', onChange);
}

/**
 * True once the page has finished loading, so the video never competes with the
 * scripts, fonts and images the site needs to open. It is already true after a
 * client-side visit.
 */
function usePageLoaded(): boolean {
    return useSyncExternalStore(
        subscribeToPageLoad,
        () => document.readyState === 'complete',
        () => false,
    );
}

function useMediaQuery(query: string, serverValue: boolean): boolean {
    const subscribe = useCallback(
        (onChange: () => void) => {
            const list = window.matchMedia(query);
            list.addEventListener('change', onChange);

            return () => list.removeEventListener('change', onChange);
        },
        [query],
    );

    return useSyncExternalStore(
        subscribe,
        () => window.matchMedia(query).matches,
        () => serverValue,
    );
}

/**
 * The moving hero picture. The poster is always painted first; the video is
 * only requested once the poster and the page have loaded, only for visitors who
 * allow motion, and only fades in once it plays. It fills its positioned parent.
 */
export function HeroVideo({
    video,
    mobileQuery = PORTRAIT,
}: {
    video: HeroVideoContent;
    /** Screens that get the mobile files. A full-screen hero goes by orientation. */
    mobileQuery?: string;
}) {
    const pageLoaded = usePageLoaded();
    const [posterSettled, setPosterSettled] = useState(false);
    // A cached or server-rendered poster can finish before `onLoad` is attached.
    const posterRef = useCallback((poster: HTMLImageElement | null) => {
        if (poster?.complete) {
            setPosterSettled(true);
        }
    }, []);
    const mobile = useMediaQuery(mobileQuery, false);
    const reducedMotion = useMediaQuery(REDUCED_MOTION, true);
    const connectionAllows = useSyncExternalStore(
        subscribeToNothing,
        connectionAllowsVideo,
        () => false,
    );
    const source = mobile ? video.mobile : video.desktop;

    return (
        <>
            <picture>
                <source media={mobileQuery} srcSet={video.mobile.poster} />
                <img
                    ref={posterRef}
                    src={video.desktop.poster}
                    alt=""
                    fetchPriority="high"
                    onLoad={() => setPosterSettled(true)}
                    // A broken poster must not keep the video away.
                    onError={() => setPosterSettled(true)}
                    className="absolute inset-0 h-full w-full object-cover"
                />
            </picture>

            {pageLoaded &&
            posterSettled &&
            !reducedMotion &&
            connectionAllows ? (
                <HeroVideoPlayer key={source.mp4} source={source} />
            ) : null}
        </>
    );
}

function HeroVideoPlayer({ source }: { source: HeroVideoSet }) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const startedRef = useRef(false);
    const [playing, setPlaying] = useState(false);
    const [failed, setFailed] = useState(false);

    const giveUp = useCallback(() => {
        const video = videoRef.current;

        // Removing the sources stops the download, not only the picture.
        if (video) {
            video.pause();
            video
                .querySelectorAll('source')
                .forEach((element) => element.removeAttribute('src'));
            video.load();
        }

        setFailed(true);
    }, []);

    useEffect(() => {
        const video = videoRef.current;
        let timeout: number | undefined;

        const start = () => {
            window.clearTimeout(timeout);

            // A background tab may hold playback back, so the timeout does not
            // run there; try again once visible.
            if (!video || startedRef.current || document.hidden) {
                return;
            }

            timeout = window.setTimeout(() => {
                if (!startedRef.current) {
                    giveUp();
                }
            }, START_TIMEOUT_MS);

            // React sets `muted` late; iOS only autoplays an already muted video.
            video.muted = true;
            video.play().catch(() => {
                if (!document.hidden) {
                    giveUp();
                }
            });
        };

        start();
        document.addEventListener('visibilitychange', start);

        return () => {
            window.clearTimeout(timeout);
            document.removeEventListener('visibilitychange', start);
        };
    }, [giveUp]);

    if (failed) {
        return null;
    }

    return (
        <video
            ref={videoRef}
            autoPlay
            muted
            loop
            playsInline
            preload="auto"
            disablePictureInPicture
            disableRemotePlayback
            aria-hidden="true"
            tabIndex={-1}
            onPlaying={() => {
                startedRef.current = true;
                setPlaying(true);
            }}
            className={cn(
                'pointer-events-none absolute inset-0 h-full w-full object-cover transition-opacity duration-700',
                playing ? 'opacity-100' : 'opacity-0',
            )}
        >
            {source.webm ? (
                <source src={source.webm} type="video/webm" />
            ) : null}
            <source src={source.mp4} type="video/mp4" onError={giveUp} />
        </video>
    );
}
