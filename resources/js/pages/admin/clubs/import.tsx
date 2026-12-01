import { Head, Link, router, useForm, usePoll } from '@inertiajs/react';
import { Download, FileUp, Loader2 } from 'lucide-react';
import { useEffect } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { AdminPanel } from '@/components/admin/admin-resource-shell';
import { DataPagination } from '@/components/admin/data-pagination';
import FileUpload from '@/components/file-upload';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatSessionDateTime } from '@/lib/session-format';
import { cn } from '@/lib/utils';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import clubsRoutes from '@/routes/admin/clubs';
import importRoutes from '@/routes/admin/clubs/imports';
import type { Paginated } from '@/types/admin';
import type {
    DataImportRowFilter,
    DataImportRowView,
    DataImportSummary,
} from '@/types/data-import';

const POLL_MILLISECONDS = 2000;

const FILTERS: { value: DataImportRowFilter | null; name: string }[] = [
    { value: null, name: 'All rows' },
    { value: 'create', name: 'New' },
    { value: 'update', name: 'To update' },
    { value: 'unchanged', name: 'No changes' },
    { value: 'error', name: 'Errors' },
    { value: 'failed', name: 'Failed' },
];

export default function ClubImport({
    dataImport,
    rows,
    filter,
    columns,
    requiredColumns,
    maxRows,
    recent,
}: {
    dataImport: DataImportSummary | null;
    rows: Paginated<DataImportRowView> | null;
    filter: DataImportRowFilter | null;
    columns: string[];
    requiredColumns: string[];
    maxRows: number;
    recent: DataImportSummary[];
}) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const running = dataImport?.is_running === true;
    const { start, stop } = usePoll(
        POLL_MILLISECONDS,
        { only: ['dataImport', 'rows', 'recent'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (running) {
            start();
        } else {
            stop();
        }
    }, [running, start, stop]);

    return (
        <>
            <Head title={t('Import clubs')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Import clubs')}
                    description={t(
                        'Check a spreadsheet first, then confirm. New clubs arrive as drafts that nobody sees until you publish them.',
                    )}
                    icon={FileUp}
                >
                    {/* Plain link: the browser downloads the file. */}
                    <Button variant="outline" asChild>
                        <a href={importRoutes.template(locale).url}>
                            <Download className="size-4" />
                            {t('Download template')}
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={importRoutes.sample(locale).url}>
                            <Download className="size-4" />
                            {t('Sample Excel')}
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <a
                            href={
                                importRoutes.sample(locale, {
                                    query: { format: 'csv' },
                                }).url
                            }
                        >
                            <Download className="size-4" />
                            {t('Sample CSV')}
                        </a>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={clubsRoutes.index(locale)}>
                            {t('Back to clubs')}
                        </Link>
                    </Button>
                </AdminPageHeader>

                {dataImport ? <ImportStatus dataImport={dataImport} /> : null}

                {dataImport && rows && dataImport.status !== 'validating' ? (
                    <ImportRows
                        importId={dataImport.id}
                        rows={rows}
                        filter={filter}
                    />
                ) : null}

                {!dataImport?.is_active ? (
                    <UploadPanel
                        columns={columns}
                        requiredColumns={requiredColumns}
                        maxRows={maxRows}
                    />
                ) : null}

                {recent.length > 0 ? <RecentImports imports={recent} /> : null}
            </div>
        </>
    );
}

function UploadPanel({
    columns,
    requiredColumns,
    maxRows,
}: {
    columns: string[];
    requiredColumns: string[];
    maxRows: number;
}) {
    const { t } = useTranslation();
    const form = useForm<{ file: File | null }>({ file: null });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(importRoutes.store(wayfinderLocale()).url, {
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <AdminPanel
            title={t('New import')}
            description={t(
                'Excel (.xlsx) or CSV with a comma or semicolon, at most {{count}} rows. The first row holds the column names.',
                { count: maxRows },
            )}
        >
            <form onSubmit={submit} className="space-y-4">
                <FileUpload
                    accept=".csv,.xlsx"
                    maxSize={5}
                    value={form.data.file}
                    onChange={(file) =>
                        form.setData('file', (file as File | null) ?? null)
                    }
                    isUploading={form.processing}
                    uploadProgress={form.progress?.percentage ?? null}
                    placeholder={t('Drag & drop a file, or click to browse')}
                    error={form.errors.file}
                />

                <div className="space-y-2 text-sm text-muted-foreground">
                    <p>
                        {t(
                            'An existing club with the same name and city is updated. Empty cells keep what the club already has.',
                        )}
                    </p>
                    <p className="flex flex-wrap items-center gap-1.5">
                        {columns.map((column) => (
                            <Badge
                                key={column}
                                variant={
                                    requiredColumns.includes(column)
                                        ? 'default'
                                        : 'outline'
                                }
                            >
                                {column}
                            </Badge>
                        ))}
                    </p>
                    <p>{t('The dark columns are required.')}</p>
                    <p>
                        {t(
                            'Not sure about the format? Download a sample file above and look at it first.',
                        )}
                    </p>
                    <p>
                        {t(
                            'To edit existing clubs, use the Excel export: a CSV file shows an apostrophe before some phone numbers.',
                        )}
                    </p>
                </div>

                <Button
                    type="submit"
                    disabled={!form.data.file || form.processing}
                >
                    {form.processing ? (
                        <Loader2 className="size-4 animate-spin" />
                    ) : (
                        <FileUp className="size-4" />
                    )}
                    {t('Check file')}
                </Button>
            </form>
        </AdminPanel>
    );
}

function ImportStatus({ dataImport }: { dataImport: DataImportSummary }) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const route = { locale, dataImport: dataImport.id };
    const started = !['validating', 'ready'].includes(dataImport.status);

    const counts = started
        ? [
              { name: 'Clubs created', value: dataImport.created_count },
              { name: 'Clubs updated', value: dataImport.updated_count },
              { name: 'No changes', value: dataImport.unchanged_count },
              { name: 'Errors', value: dataImport.error_count },
              { name: 'Failed', value: dataImport.failed_count },
          ]
        : [
              { name: 'New', value: dataImport.create_rows },
              { name: 'To update', value: dataImport.update_rows },
              { name: 'No changes', value: dataImport.unchanged_count },
              { name: 'Errors', value: dataImport.error_count },
          ];

    const cancel = () => {
        if (
            window.confirm(
                t('Cancel this import? Rows that were already imported stay.'),
            )
        ) {
            router.post(importRoutes.cancel(route).url);
        }
    };

    return (
        <AdminPanel
            title={dataImport.filename}
            description={[
                dataImport.user,
                dataImport.created_at
                    ? formatSessionDateTime(dataImport.created_at, locale)
                    : null,
            ]
                .filter(Boolean)
                .join(' · ')}
        >
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Badge
                        variant={
                            dataImport.status === 'failed'
                                ? 'destructive'
                                : 'secondary'
                        }
                    >
                        {t(dataImport.status_label)}
                    </Badge>
                    {started && dataImport.actionable_rows > 0 ? (
                        <span className="text-sm text-muted-foreground tabular-nums">
                            {dataImport.processed_rows} /{' '}
                            {dataImport.actionable_rows} ({dataImport.progress}
                            %)
                        </span>
                    ) : null}
                </div>

                {dataImport.is_running ? (
                    <div
                        role="progressbar"
                        aria-label={t(dataImport.status_label)}
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={
                            dataImport.status === 'validating'
                                ? undefined
                                : dataImport.progress
                        }
                        className="h-2 w-full overflow-hidden rounded-full bg-muted"
                    >
                        <div
                            className={cn(
                                'h-full rounded-full bg-primary transition-all duration-500',
                                dataImport.status === 'validating' &&
                                    'w-full animate-pulse',
                            )}
                            style={
                                dataImport.status === 'validating'
                                    ? undefined
                                    : { width: `${dataImport.progress}%` }
                            }
                        />
                    </div>
                ) : null}

                {dataImport.waiting_for_worker ? (
                    <Notice tone="warning">
                        {t(
                            'No progress for over a minute. Check that the queue worker is running.',
                        )}
                    </Notice>
                ) : null}

                {dataImport.failure ? (
                    <Notice tone="error">{dataImport.failure}</Notice>
                ) : null}

                {dataImport.status === 'ready' && dataImport.live_rows > 0 ? (
                    <Notice tone="warning">
                        {t(
                            '{{count}} updates change published clubs. Members see them right away.',
                            { count: dataImport.live_rows },
                        )}
                    </Notice>
                ) : null}

                {dataImport.ignored_columns.length > 0 ? (
                    <Notice tone="warning">
                        {t('These columns are not imported: {{columns}}', {
                            columns: dataImport.ignored_columns.join(', '),
                        })}
                    </Notice>
                ) : null}

                {dataImport.total_rows > 0 ? (
                    <dl className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                        {counts.map((count) => (
                            <div
                                key={count.name}
                                className="rounded-lg border bg-muted/20 px-3 py-2"
                            >
                                <dt className="text-xs text-muted-foreground">
                                    {t(count.name)}
                                </dt>
                                <dd className="text-xl font-semibold tabular-nums">
                                    {count.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                ) : null}

                {dataImport.error_count + dataImport.failed_count > 0 ? (
                    <Button variant="outline" size="sm" asChild>
                        <a href={importRoutes.errors(route).url}>
                            <Download className="size-4" />
                            {t('Download error report')}
                        </a>
                    </Button>
                ) : null}

                {dataImport.is_active ? (
                    <div className="flex flex-wrap gap-3">
                        {dataImport.status === 'ready' ? (
                            <Button
                                type="button"
                                onClick={() =>
                                    router.post(importRoutes.confirm(route).url)
                                }
                            >
                                {t('Import {{count}} rows', {
                                    count: dataImport.actionable_rows,
                                })}
                            </Button>
                        ) : null}
                        <Button
                            type="button"
                            variant="outline"
                            onClick={cancel}
                        >
                            {t('Cancel import')}
                        </Button>
                    </div>
                ) : null}
            </div>
        </AdminPanel>
    );
}

function ImportRows({
    importId,
    rows,
    filter,
}: {
    importId: number;
    rows: Paginated<DataImportRowView>;
    filter: DataImportRowFilter | null;
}) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();

    return (
        <div className="space-y-3">
            <div
                role="tablist"
                aria-label={t('Rows')}
                className="flex gap-1 overflow-x-auto border-b"
            >
                {FILTERS.map((tab) => (
                    <Link
                        key={tab.name}
                        href={importRoutes.show(
                            { locale, dataImport: importId },
                            { query: { filter: tab.value ?? undefined } },
                        )}
                        role="tab"
                        aria-selected={filter === tab.value}
                        preserveScroll
                        className={cn(
                            'shrink-0 border-b-2 px-3 py-2 text-sm transition-colors',
                            filter === tab.value
                                ? 'border-foreground font-medium text-foreground'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {t(tab.name)}
                    </Link>
                ))}
            </div>

            <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
                <Table>
                    <TableHeader>
                        <TableRow className="bg-muted/50 hover:bg-muted/50">
                            <TableHead className="w-16">{t('Line')}</TableHead>
                            <TableHead>{t('Club')}</TableHead>
                            <TableHead>{t('Action')}</TableHead>
                            <TableHead>{t('Details')}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.data.length === 0 ? (
                            <TableRow>
                                <TableCell
                                    colSpan={4}
                                    className="py-10 text-center text-sm text-muted-foreground"
                                >
                                    {t('No rows to show.')}
                                </TableCell>
                            </TableRow>
                        ) : (
                            rows.data.map((row) => (
                                <TableRow key={row.id}>
                                    <TableCell className="tabular-nums">
                                        {row.line}
                                    </TableCell>
                                    <TableCell>
                                        <span className="font-medium">
                                            {row.name || '—'}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {row.city}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                row.action === 'error' ||
                                                row.result === 'failed'
                                                    ? 'destructive'
                                                    : 'outline'
                                            }
                                        >
                                            {row.result === 'failed'
                                                ? t('Failed')
                                                : t(row.action_label)}
                                        </Badge>
                                    </TableCell>
                                    <TableCell className="space-y-1 text-sm whitespace-normal">
                                        {row.errors.map((message) => (
                                            <p
                                                key={message}
                                                className="text-destructive"
                                            >
                                                {message}
                                            </p>
                                        ))}
                                        {row.warnings.map((message) => (
                                            <p
                                                key={message}
                                                className="text-amber-700 dark:text-amber-300"
                                            >
                                                {message}
                                            </p>
                                        ))}
                                        {row.changes.length > 0 ? (
                                            <p className="text-muted-foreground">
                                                {row.changes.join(', ')}
                                            </p>
                                        ) : null}
                                        {row.live ? (
                                            <Badge variant="secondary">
                                                {t('Published club')}
                                            </Badge>
                                        ) : null}
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
                <DataPagination meta={rows} />
            </div>
        </div>
    );
}

function RecentImports({ imports }: { imports: DataImportSummary[] }) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();

    return (
        <AdminPanel title={t('Recent imports')} flush>
            <Table>
                <TableHeader>
                    <TableRow className="bg-muted/50 hover:bg-muted/50">
                        <TableHead>{t('File')}</TableHead>
                        <TableHead>{t('Status')}</TableHead>
                        <TableHead>{t('Clubs created')}</TableHead>
                        <TableHead>{t('Clubs updated')}</TableHead>
                        <TableHead>{t('Errors')}</TableHead>
                        <TableHead className="text-right">
                            {t('Actions')}
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {imports.map((item) => (
                        <TableRow key={item.id}>
                            <TableCell>
                                {item.filename}
                                <span className="block text-xs text-muted-foreground">
                                    {item.created_at
                                        ? formatSessionDateTime(
                                              item.created_at,
                                              locale,
                                          )
                                        : null}
                                </span>
                            </TableCell>
                            <TableCell>{t(item.status_label)}</TableCell>
                            <TableCell>{item.created_count}</TableCell>
                            <TableCell>{item.updated_count}</TableCell>
                            <TableCell>
                                {item.error_count + item.failed_count}
                            </TableCell>
                            <TableCell className="text-right">
                                <Button variant="ghost" size="sm" asChild>
                                    <Link
                                        href={importRoutes.show({
                                            locale,
                                            dataImport: item.id,
                                        })}
                                    >
                                        {t('View')}
                                    </Link>
                                </Button>
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </AdminPanel>
    );
}

function Notice({
    tone,
    children,
}: {
    tone: 'warning' | 'error';
    children: string;
}) {
    return (
        <p
            role={tone === 'error' ? 'alert' : 'status'}
            className={cn(
                'rounded-lg border px-4 py-3 text-sm',
                tone === 'error'
                    ? 'border-destructive/40 bg-destructive/10 text-destructive'
                    : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200',
            )}
        >
            {children}
        </p>
    );
}

ClubImport.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        { title: 'Clubs', href: clubsRoutes.index(wayfinderLocale()) },
        { title: 'Import', href: importRoutes.index(wayfinderLocale()) },
    ],
};
