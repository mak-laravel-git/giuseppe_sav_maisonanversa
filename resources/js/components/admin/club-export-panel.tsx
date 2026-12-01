import { usePoll } from '@inertiajs/react';
import { Download, Loader2 } from 'lucide-react';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPanel } from '@/components/admin/admin-resource-shell';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatSessionDateTime } from '@/lib/session-format';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import exportRoutes from '@/routes/admin/clubs/exports';
import type { DataExportSummary } from '@/types/data-export';

const POLL_MILLISECONDS = 3000;

/**
 * Follows the exports the queue is making and offers the finished files.
 */
export function ClubExportPanel({ exports }: { exports: DataExportSummary[] }) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const running = exports.some((item) => item.is_running);
    // The bell is reloaded too, so the notification shows without realtime.
    const { start, stop } = usePoll(
        POLL_MILLISECONDS,
        { only: ['exports', 'notifications'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (running) {
            start();
        } else {
            stop();
        }
    }, [running, start, stop]);

    if (exports.length === 0) {
        return null;
    }

    return (
        <AdminPanel
            title={t('Your exports')}
            description={t('Export files are deleted after 24 hours.')}
            flush
        >
            <ul className="divide-y" aria-live="polite">
                {exports.map((item) => (
                    <li
                        key={item.id}
                        className="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm sm:px-6"
                    >
                        <div className="min-w-0 space-y-1">
                            <p className="flex flex-wrap items-center gap-2">
                                <span className="font-medium">
                                    {item.format === 'csv'
                                        ? t('CSV file')
                                        : t('Excel file')}
                                </span>
                                <Badge
                                    variant={
                                        item.status === 'failed'
                                            ? 'destructive'
                                            : 'secondary'
                                    }
                                >
                                    {t(item.status_label)}
                                </Badge>
                            </p>
                            {item.is_downloadable && item.expires_at ? (
                                <p className="text-xs text-muted-foreground">
                                    {t(
                                        'Clubs: {{count}} · available until {{date}}',
                                        {
                                            count: item.row_count ?? 0,
                                            date: formatSessionDateTime(
                                                item.expires_at,
                                                locale,
                                            ),
                                        },
                                    )}
                                </p>
                            ) : null}
                            {item.waiting_for_worker ? (
                                <p className="text-xs text-amber-700 dark:text-amber-300">
                                    {t(
                                        'No progress for over a minute. Check that the queue worker is running.',
                                    )}
                                </p>
                            ) : null}
                        </div>

                        {item.is_running ? (
                            <Loader2
                                aria-hidden
                                className="size-4 animate-spin text-muted-foreground"
                            />
                        ) : null}

                        {item.is_downloadable ? (
                            // Plain link: the browser downloads the file.
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={
                                        exportRoutes.download({
                                            locale,
                                            dataExport: item.id,
                                        }).url
                                    }
                                >
                                    <Download className="size-4" />
                                    {t('Download file')}
                                </a>
                            </Button>
                        ) : null}
                    </li>
                ))}
            </ul>
        </AdminPanel>
    );
}
