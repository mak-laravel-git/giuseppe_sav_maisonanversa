import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPanel } from '@/components/admin/admin-resource-shell';
import FileUpload from '@/components/file-upload';
import { Button } from '@/components/ui/button';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import mediaRoutes from '@/routes/admin/home-hero/media';

export type HomeHeroMediaSlot =
    | 'desktop_mp4'
    | 'desktop_webm'
    | 'desktop_poster'
    | 'mobile_mp4'
    | 'mobile_webm'
    | 'mobile_poster';

export type HomeHeroMedia = Record<HomeHeroMediaSlot, string | null>;

type SlotKind = 'mp4' | 'webm' | 'poster';

type SlotDefinition = {
    slot: HomeHeroMediaSlot;
    kind: SlotKind;
    name: string;
};

const KINDS: Record<
    SlotKind,
    { accept: string; maxSize: number; format: string }
> = {
    // Extensions, because the drop zone prints this list as it is.
    mp4: { accept: '.mp4', maxSize: 30, format: 'MP4 (H.264)' },
    webm: { accept: '.webm', maxSize: 30, format: 'WebM' },
    poster: {
        accept: '.jpg,.jpeg,.png,.webp',
        maxSize: 8,
        format: 'PNG, JPG or WEBP',
    },
};

type SlotGroup = {
    name: string;
    note: string;
    slots: SlotDefinition[];
};

type MediaRoute = (args: { locale: string; slot: HomeHeroMediaSlot }) => {
    url: string;
};

type MediaRoutes = { store: MediaRoute; destroy: MediaRoute };

const GROUPS: SlotGroup[] = [
    {
        name: 'Desktop (16:9)',
        note: 'The MP4 video and the poster are required before you can switch to video.',
        slots: [
            { slot: 'desktop_mp4', kind: 'mp4', name: 'Video (MP4)' },
            {
                slot: 'desktop_webm',
                kind: 'webm',
                name: 'Video (WebM, optional)',
            },
            { slot: 'desktop_poster', kind: 'poster', name: 'Poster image' },
        ],
    },
    {
        name: 'Mobile (9:16)',
        note: 'Optional. Without a mobile video, phones show the desktop video and only about 30% of its width is visible.',
        slots: [
            { slot: 'mobile_mp4', kind: 'mp4', name: 'Video (MP4)' },
            {
                slot: 'mobile_webm',
                kind: 'webm',
                name: 'Video (WebM, optional)',
            },
            { slot: 'mobile_poster', kind: 'poster', name: 'Poster image' },
        ],
    },
];

/** The same upload slots for the 4:5 box at the top of the story page. */
export const STORY_HERO_MEDIA_GROUPS: SlotGroup[] = [
    { ...GROUPS[0], name: 'Desktop (4:5)' },
    {
        ...GROUPS[1],
        name: 'Mobile (4:5)',
        note: 'Optional. Without a mobile video, phones show the desktop video.',
    },
];

/**
 * Video and poster uploads of a hero. Only one request runs at a time: a new
 * visit would cancel the upload that is still in flight.
 */
export function HomeHeroMediaPanel({
    media,
    busy,
    onBusyChange,
    routes = mediaRoutes,
    groups = GROUPS,
    title = 'Video background',
}: {
    media: HomeHeroMedia;
    busy: boolean;
    onBusyChange: (busy: boolean) => void;
    routes?: MediaRoutes;
    groups?: SlotGroup[];
    title?: string;
}) {
    const { t } = useTranslation();

    return (
        <AdminPanel
            title={t(title)}
            description={t(
                'Each file is saved as soon as you choose it. The video plays muted on a loop. Visitors with reduced motion or a slow connection see the poster.',
            )}
        >
            <div className="space-y-6">
                {groups.map((group) => (
                    <fieldset
                        key={group.name}
                        className="space-y-4 rounded-lg border bg-muted/20 p-4"
                    >
                        <legend className="px-1 text-sm font-medium">
                            {t(group.name)}
                        </legend>
                        <p className="text-xs text-muted-foreground">
                            {t(group.note)}
                        </p>
                        <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
                            {group.slots.map((definition) => (
                                <MediaSlot
                                    key={definition.slot}
                                    definition={definition}
                                    currentUrl={media[definition.slot]}
                                    busy={busy}
                                    onBusyChange={onBusyChange}
                                    routes={routes}
                                />
                            ))}
                        </div>
                    </fieldset>
                ))}
                <p className="text-xs text-muted-foreground">
                    {t(
                        'A WebM is only used together with the MP4 of the same screen size.',
                    )}
                </p>
            </div>
        </AdminPanel>
    );
}

function MediaSlot({
    definition,
    currentUrl,
    busy,
    onBusyChange,
    routes,
}: {
    definition: SlotDefinition;
    currentUrl: string | null;
    busy: boolean;
    onBusyChange: (busy: boolean) => void;
    routes: MediaRoutes;
}) {
    const { t } = useTranslation();
    const [file, setFile] = useState<File | null>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | undefined>(undefined);
    const kind = KINDS[definition.kind];
    const route = { locale: wayfinderLocale(), slot: definition.slot };

    const fail = () => {
        setError(t('The upload failed. Check the file size and try again.'));

        return false;
    };

    const visitOptions = {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            setError(undefined);
            onBusyChange(true);
        },
        onError: (errors: Record<string, string>) => setError(errors.file),
        onHttpException: fail,
        onNetworkError: fail,
        onFinish: () => {
            setFile(null);
            setProgress(null);
            onBusyChange(false);
        },
    };

    const upload = (next: File) => {
        setFile(next);
        router.post(
            routes.store(route).url,
            { file: next },
            {
                ...visitOptions,
                forceFormData: true,
                onProgress: (event) => setProgress(event?.percentage ?? null),
            },
        );
    };

    const remove = () => {
        if (!window.confirm(t('Remove this file?'))) {
            return;
        }

        router.delete(routes.destroy(route).url, visitOptions);
    };

    return (
        <div className="min-w-0 space-y-2">
            <div className="flex min-h-8 items-center justify-between gap-2">
                <p className="text-sm font-medium">{t(definition.name)}</p>
                {currentUrl ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        disabled={busy}
                        onClick={remove}
                    >
                        <Trash2 className="size-4" />
                        {t('Remove')}
                    </Button>
                ) : null}
            </div>

            {currentUrl && definition.kind === 'poster' ? (
                <img
                    src={currentUrl}
                    alt=""
                    className="aspect-video w-full rounded-md border bg-muted object-contain"
                />
            ) : null}
            {currentUrl && definition.kind !== 'poster' ? (
                <video
                    src={currentUrl}
                    muted
                    controls
                    playsInline
                    preload="metadata"
                    className="aspect-video w-full rounded-md border bg-muted object-contain"
                />
            ) : null}

            <FileUpload
                value={file}
                onChange={(next) => {
                    if (next instanceof File) {
                        upload(next);
                    } else {
                        setFile(null);
                    }
                }}
                accept={kind.accept}
                maxSize={kind.maxSize}
                disabled={busy}
                isUploading={file !== null}
                uploadProgress={progress}
                placeholder={
                    currentUrl
                        ? t('Choose a new file to replace this one')
                        : t('Drag & drop a file, or click to browse')
                }
                hint={t(kind.format)}
                error={error}
                classNames={{
                    dropzone: 'px-3',
                    dropzoneContent: 'w-full min-w-0 [&_p]:wrap-anywhere',
                }}
            />
        </div>
    );
}
