import { Head, Link, router } from '@inertiajs/react';
import {
    Building2,
    Check,
    Download,
    Eye,
    FileUp,
    Pencil,
    Plus,
    Search,
    Trash2,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { ClubExportPanel } from '@/components/admin/club-export-panel';
import { DataPagination } from '@/components/admin/data-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import clubsRoutes from '@/routes/admin/clubs';
import exportRoutes from '@/routes/admin/clubs/exports';
import importRoutes from '@/routes/admin/clubs/imports';
import type { Paginated } from '@/types/admin';
import type { AdminClubRow, ClubStatusOption } from '@/types/club';
import type { DataExportFormat, DataExportSummary } from '@/types/data-export';

type ClubFlag = 'all' | 'partner' | 'corner' | 'corner_page';

interface ClubFilters {
    search: string | null;
    status: string | null;
    city: string | null;
    flag: string | null;
}

const FLAG_TABS: { value: ClubFlag; label: string }[] = [
    { value: 'all', label: 'Alle types' },
    { value: 'partner', label: 'Partnerclub' },
    { value: 'corner', label: 'Club Corner' },
    { value: 'corner_page', label: 'Corner pagina' },
];

export default function ClubsIndex({
    clubs: paginated,
    filters,
    cities,
    pendingCount,
    draftCount,
    publishableCount,
    activeImport,
    exports,
    statusOptions,
}: {
    clubs: Paginated<AdminClubRow>;
    filters: ClubFilters;
    cities: string[];
    pendingCount: number;
    draftCount: number;
    publishableCount: number;
    activeImport: { id: number; status_label: string; progress: number } | null;
    exports: DataExportSummary[];
    statusOptions: ClubStatusOption[];
}) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status || 'all');
    const [city, setCity] = useState(filters.city || 'all');
    const flag = (filters.flag || 'all') as ClubFlag;
    const firstRender = useRef(true);
    const [selected, setSelected] = useState<number[]>([]);
    const draftIds = paginated.data
        .filter((club) => club.status === 'draft')
        .map((club) => club.id);
    // Only clubs that are on screen can be published by selection.
    const chosen = draftIds.filter((id) => selected.includes(id));
    const columnCount = draftIds.length > 0 ? 7 : 6;
    const [requesting, setRequesting] = useState(false);

    function isExporting(format: DataExportFormat) {
        return (
            requesting ||
            exports.some((item) => item.format === format && item.is_running)
        );
    }

    function requestExport(format: DataExportFormat) {
        router.post(
            exportRoutes.store(locale).url,
            { format },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setRequesting(true),
                onFinish: () => setRequesting(false),
            },
        );
    }

    function toggleSelected(ids: number[], checked: boolean) {
        setSelected((current) => [
            ...current.filter((id) => !ids.includes(id)),
            ...(checked ? ids : []),
        ]);
    }

    function publish(
        count: number,
        data: Record<string, number[] | boolean | string | null>,
    ) {
        if (
            !window.confirm(
                t('Publish {{count}} draft clubs? Members will see them.', {
                    count,
                }),
            )
        ) {
            return;
        }

        router.patch(clubsRoutes.bulkPublish(locale).url, data, {
            preserveScroll: true,
            onSuccess: () => setSelected([]),
        });
    }

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        const timeout = setTimeout(() => {
            router.get(
                clubsRoutes.index(locale).url,
                {
                    search: search || undefined,
                    status: status === 'all' ? undefined : status,
                    city: city === 'all' ? undefined : city,
                    flag: flag === 'all' ? undefined : flag,
                },
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 350);

        return () => clearTimeout(timeout);
    }, [search, status, city, locale]);

    const hasActiveFilters =
        Boolean(search) || status !== 'all' || city !== 'all';

    function clearFilters() {
        setSearch('');
        setStatus('all');
        setCity('all');
    }

    function selectFlag(next: string) {
        const value = (
            FLAG_TABS.some((tab) => tab.value === next) ? next : 'all'
        ) as ClubFlag;

        router.get(
            clubsRoutes.index(locale).url,
            {
                search: search || undefined,
                status: status === 'all' ? undefined : status,
                city: city === 'all' ? undefined : city,
                flag: value === 'all' ? undefined : value,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    }

    function approve(clubId: number) {
        router.patch(
            clubsRoutes.approve({ locale, club: clubId }).url,
            {},
            { preserveScroll: true },
        );
    }

    function reject(clubId: number) {
        router.patch(
            clubsRoutes.reject({ locale, club: clubId }).url,
            {},
            { preserveScroll: true },
        );
    }

    function destroyClub(club: AdminClubRow) {
        if (
            !window.confirm(
                t('Permanently delete “{{name}}”?', { name: club.name }),
            )
        ) {
            return;
        }

        router.delete(clubsRoutes.destroy({ locale, club: club.id }).url);
    }

    return (
        <>
            <Head title={t('Clubs')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Clubs')}
                    description={t(
                        'Manage the clubs and corners where members plan sessions.',
                    )}
                    icon={Building2}
                >
                    <Button
                        type="button"
                        variant="outline"
                        disabled={isExporting('xlsx')}
                        onClick={() => requestExport('xlsx')}
                    >
                        <Download className="h-4 w-4" /> {t('Export Excel')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={isExporting('csv')}
                        onClick={() => requestExport('csv')}
                    >
                        <Download className="h-4 w-4" /> {t('Export CSV')}
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={importRoutes.index(locale)}>
                            <FileUp className="h-4 w-4" /> {t('Import')}
                        </Link>
                    </Button>
                    <Button asChild>
                        <Link href={clubsRoutes.create(locale)}>
                            <Plus className="h-4 w-4" /> {t('Add club')}
                        </Link>
                    </Button>
                </AdminPageHeader>

                <ClubExportPanel exports={exports} />

                {activeImport && (
                    <Link
                        href={importRoutes.show({
                            locale,
                            dataImport: activeImport.id,
                        })}
                        className="block w-full rounded-xl border bg-muted/40 px-4 py-3 text-sm"
                    >
                        {t('Import in progress: {{status}} ({{percent}}%)', {
                            status: t(activeImport.status_label),
                            percent: activeImport.progress,
                        })}
                    </Link>
                )}

                {pendingCount > 0 && (
                    <button
                        type="button"
                        onClick={() => setStatus('pending')}
                        className="w-full cursor-pointer rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-left text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200"
                    >
                        {t(
                            '{{count}} member-submitted clubs awaiting approval.',
                            { count: pendingCount },
                        )}
                    </button>
                )}

                {draftCount > 0 && (
                    <button
                        type="button"
                        onClick={() => setStatus('draft')}
                        className="w-full cursor-pointer rounded-xl border bg-muted/40 px-4 py-3 text-left text-sm"
                    >
                        {t(
                            '{{count}} draft clubs are not visible on the website yet.',
                            { count: draftCount },
                        )}
                    </button>
                )}

                <div
                    role="tablist"
                    aria-label={t('Type')}
                    className="flex gap-1 overflow-x-auto border-b"
                >
                    {FLAG_TABS.map((tab) => {
                        const isActive = flag === tab.value;

                        return (
                            <button
                                key={tab.value}
                                type="button"
                                role="tab"
                                aria-selected={isActive}
                                onClick={() => selectFlag(tab.value)}
                                className={cn(
                                    'shrink-0 border-b-2 px-3 py-2 text-sm transition-colors',
                                    isActive
                                        ? 'border-foreground font-medium text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t(tab.label)}
                            </button>
                        );
                    })}
                </div>

                <div className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_11rem_11rem_auto] sm:items-center">
                    <div className="relative min-w-0">
                        <Label htmlFor="clubs-search" className="sr-only">
                            {t('Search')}
                        </Label>
                        <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            id="clubs-search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={t(
                                'Search by name, city, postal code…',
                            )}
                            className="w-full pl-9"
                            aria-label={t('Search')}
                        />
                    </div>

                    <Select value={status} onValueChange={setStatus}>
                        <SelectTrigger
                            className="w-full"
                            aria-label={t('Status')}
                        >
                            <SelectValue placeholder={t('All statuses')} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                {t('All statuses')}
                            </SelectItem>
                            {statusOptions.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {t(option.label)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={city} onValueChange={setCity}>
                        <SelectTrigger
                            className="w-full"
                            aria-label={t('City')}
                        >
                            <SelectValue placeholder={t('All cities')} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                {t('All cities')}
                            </SelectItem>
                            {cities.map((option) => (
                                <SelectItem key={option} value={option}>
                                    {option}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    {hasActiveFilters ? (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="justify-self-start"
                            onClick={clearFilters}
                        >
                            <X className="h-4 w-4" />
                            {t('Clear filters')}
                        </Button>
                    ) : (
                        <span className="hidden sm:block" aria-hidden />
                    )}
                </div>

                {publishableCount > 0 && (
                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={chosen.length === 0}
                            onClick={() =>
                                publish(chosen.length, { ids: chosen })
                            }
                        >
                            <Check className="h-4 w-4" />
                            {t('Publish selected ({{count}})', {
                                count: chosen.length,
                            })}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                publish(publishableCount, {
                                    all: true,
                                    search: filters.search,
                                    city: filters.city,
                                    flag: filters.flag,
                                })
                            }
                        >
                            {t('Publish all {{count}} drafts', {
                                count: publishableCount,
                            })}
                        </Button>
                    </div>
                )}

                <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
                    <Table>
                        <TableHeader>
                            <TableRow className="bg-muted/50 hover:bg-muted/50">
                                {draftIds.length > 0 && (
                                    <TableHead className="w-10">
                                        <Checkbox
                                            aria-label={t(
                                                'Select all drafts on this page',
                                            )}
                                            checked={
                                                chosen.length ===
                                                draftIds.length
                                            }
                                            onCheckedChange={(checked) =>
                                                toggleSelected(
                                                    draftIds,
                                                    checked === true,
                                                )
                                            }
                                        />
                                    </TableHead>
                                )}
                                <TableHead>{t('Club')}</TableHead>
                                <TableHead className="hidden md:table-cell">
                                    {t('Address')}
                                </TableHead>
                                <TableHead className="hidden lg:table-cell">
                                    {t('Sports')}
                                </TableHead>
                                <TableHead>{t('Status')}</TableHead>
                                <TableHead className="hidden sm:table-cell">
                                    {t('Sessions')}
                                </TableHead>
                                <TableHead className="text-right">
                                    {t('Actions')}
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {paginated.data.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={columnCount}
                                        className="py-10 text-center text-sm text-muted-foreground"
                                    >
                                        {t('No clubs found.')}
                                    </TableCell>
                                </TableRow>
                            ) : (
                                paginated.data.map((club) => (
                                    <TableRow key={club.id}>
                                        {draftIds.length > 0 && (
                                            <TableCell>
                                                {club.status === 'draft' && (
                                                    <Checkbox
                                                        aria-label={t(
                                                            'Select {{name}}',
                                                            { name: club.name },
                                                        )}
                                                        checked={chosen.includes(
                                                            club.id,
                                                        )}
                                                        onCheckedChange={(
                                                            checked,
                                                        ) =>
                                                            toggleSelected(
                                                                [club.id],
                                                                checked ===
                                                                    true,
                                                            )
                                                        }
                                                    />
                                                )}
                                            </TableCell>
                                        )}
                                        <TableCell>
                                            <span className="font-medium">
                                                {club.name}
                                            </span>
                                            {club.is_partner && (
                                                <Badge
                                                    variant="secondary"
                                                    className="ml-2"
                                                >
                                                    {t('Partner')}
                                                </Badge>
                                            )}
                                            {club.has_corner && (
                                                <Badge
                                                    variant="outline"
                                                    className="ml-2"
                                                >
                                                    {t('Corner')}
                                                </Badge>
                                            )}
                                            <span className="block text-xs text-muted-foreground md:hidden">
                                                {club.city}
                                            </span>
                                        </TableCell>
                                        <TableCell className="hidden text-muted-foreground md:table-cell">
                                            {club.address}
                                        </TableCell>
                                        <TableCell className="hidden text-muted-foreground lg:table-cell">
                                            {club.sports
                                                .map((sport) =>
                                                    t(
                                                        sport === 'padel'
                                                            ? 'Padel'
                                                            : 'Tennis',
                                                    ),
                                                )
                                                .join(', ')}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    club.status === 'approved'
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                            >
                                                {t(club.status_label)}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="hidden sm:table-cell">
                                            {club.sessions_count}
                                        </TableCell>
                                        <TableCell className="space-x-1 text-right">
                                            {club.status === 'draft' && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    type="button"
                                                    onClick={() =>
                                                        approve(club.id)
                                                    }
                                                    title={t('Publish')}
                                                >
                                                    <Check className="h-4 w-4" />
                                                </Button>
                                            )}
                                            {club.status === 'pending' && (
                                                <>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        type="button"
                                                        onClick={() =>
                                                            approve(club.id)
                                                        }
                                                        title={t('Approve')}
                                                    >
                                                        <Check className="h-4 w-4" />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        type="button"
                                                        onClick={() =>
                                                            reject(club.id)
                                                        }
                                                        title={t('Decline')}
                                                    >
                                                        <X className="h-4 w-4" />
                                                    </Button>
                                                </>
                                            )}
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={clubsRoutes.show({
                                                        locale,
                                                        club: club.id,
                                                    })}
                                                    title={t('View')}
                                                >
                                                    <Eye className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={clubsRoutes.edit({
                                                        locale,
                                                        club: club.id,
                                                    })}
                                                    title={t('Edit')}
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                type="button"
                                                onClick={() =>
                                                    destroyClub(club)
                                                }
                                                title={t('Remove')}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                    <DataPagination meta={paginated} />
                </div>
            </div>
        </>
    );
}

ClubsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        { title: 'Clubs', href: clubsRoutes.index(wayfinderLocale()) },
    ],
};
