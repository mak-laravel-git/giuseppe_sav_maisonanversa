import { Link, router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Check, Eye, EyeOff, RotateCcw, Search, Trash2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { ConfirmDeleteDialog } from '@/components/admin/confirm-delete-dialog';
import { DataPagination } from '@/components/admin/data-pagination';
import { InquirySlaBadge } from '@/components/admin/inquiry-sla-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import type { Paginated } from '@/types/admin';
import type {
    InquiryFilters,
    InquiryKindOption,
    InquiryListItem,
    InquiryRouteHelpers,
} from '@/types/inquiry';

const DEFAULT_PER_PAGE = 15;

function inquiryQuery(
    filters: InquiryFilters,
    showKind: boolean,
): Record<string, string | number | undefined> {
    return {
        search: filters.search || undefined,
        status: filters.status || undefined,
        kind: showKind ? filters.kind || undefined : undefined,
        per_page:
            filters.per_page === DEFAULT_PER_PAGE
                ? undefined
                : filters.per_page,
    };
}

export function InquiryInbox({
    title,
    description,
    icon: Icon,
    inquiries: paginated,
    filters,
    perPageOptions = [10, 15, 25, 50, 100],
    kinds = [],
    routes,
    emptyLabel,
}: {
    title: string;
    description: string;
    icon: LucideIcon;
    inquiries: Paginated<InquiryListItem>;
    filters: InquiryFilters;
    perPageOptions?: number[];
    kinds?: InquiryKindOption[];
    routes: InquiryRouteHelpers;
    emptyLabel: string;
}) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const showKind = kinds.length > 0;
    const answeredMode = Boolean(routes.answered);
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status || 'all');
    const [kind, setKind] = useState(filters.kind || 'all');
    const [perPage, setPerPage] = useState(
        filters.per_page ?? DEFAULT_PER_PAGE,
    );
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        const timeout = setTimeout(() => {
            router.get(
                routes.index(locale).url,
                inquiryQuery(
                    {
                        search,
                        status: status === 'all' ? '' : status,
                        kind: kind === 'all' ? '' : kind,
                        per_page: perPage,
                    },
                    showKind,
                ),
                { preserveState: true, preserveScroll: true, replace: true },
            );
        }, 350);

        return () => clearTimeout(timeout);
    }, [search, status, kind, perPage, locale, routes, showKind]);

    const hasActiveFilters =
        Boolean(search) || status !== 'all' || kind !== 'all';

    function toggleSeen(inquiry: InquiryListItem) {
        router.patch(
            routes.seen({
                locale,
                inquiry: Number(inquiry.id),
            }).url,
            { seen: !inquiry.seen },
            { preserveScroll: true },
        );
    }

    function toggleAnswered(inquiry: InquiryListItem) {
        if (!routes.answered) {
            return;
        }

        router.patch(
            routes.answered({
                locale,
                inquiry: Number(inquiry.id),
            }).url,
            { answered: !inquiry.answered },
            { preserveScroll: true },
        );
    }

    const columnCount = showKind ? 8 : 7;

    return (
        <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <AdminPageHeader
                title={title}
                description={description}
                icon={Icon}
            />

            <div
                className={`grid gap-3 sm:grid-cols-2 ${showKind ? 'lg:grid-cols-4 xl:grid-cols-5' : 'lg:grid-cols-3 xl:grid-cols-4'}`}
            >
                <div className="relative sm:col-span-2">
                    <Label htmlFor="inquiry-search" className="sr-only">
                        {t('Search')}
                    </Label>
                    <Search className="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        id="inquiry-search"
                        className="pl-9"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder={t('Search by email or name...')}
                        aria-label={t('Search')}
                    />
                </div>
                <Select value={status} onValueChange={setStatus}>
                    <SelectTrigger className="w-full" aria-label={t('Status')}>
                        <SelectValue placeholder={t('All statuses')} />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">{t('All statuses')}</SelectItem>
                        {answeredMode ? (
                            <>
                                <SelectItem value="new">{t('New')}</SelectItem>
                                <SelectItem value="answered">
                                    {t('Answered')}
                                </SelectItem>
                            </>
                        ) : (
                            <>
                                <SelectItem value="unseen">
                                    {t('Unread')}
                                </SelectItem>
                                <SelectItem value="seen">
                                    {t('Seen')}
                                </SelectItem>
                            </>
                        )}
                    </SelectContent>
                </Select>
                {showKind ? (
                    <Select value={kind} onValueChange={setKind}>
                        <SelectTrigger
                            className="w-full"
                            aria-label={answeredMode ? t('Subject') : t('Type')}
                        >
                            <SelectValue
                                placeholder={
                                    answeredMode
                                        ? t('All subjects')
                                        : t('All types')
                                }
                            />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                {answeredMode
                                    ? t('All subjects')
                                    : t('All types')}
                            </SelectItem>
                            {kinds.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {t(option.label)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                ) : null}
                <Select
                    value={String(perPage)}
                    onValueChange={(value) => setPerPage(Number(value))}
                >
                    <SelectTrigger
                        className="w-full"
                        aria-label={t('Per page')}
                    >
                        <SelectValue placeholder={t('Per page')} />
                    </SelectTrigger>
                    <SelectContent>
                        {perPageOptions.map((option) => (
                            <SelectItem key={option} value={String(option)}>
                                {t('{{count}} per page', {
                                    count: option,
                                })}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {hasActiveFilters ? (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            setSearch('');
                            setStatus('all');
                            setKind('all');
                        }}
                        className="w-full sm:col-span-2 xl:w-auto xl:justify-self-start"
                    >
                        <X className="h-4 w-4" />
                        {t('Clear filters')}
                    </Button>
                ) : null}
            </div>

            <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
                <Table>
                    <TableHeader>
                        <TableRow className="bg-muted/50 hover:bg-muted/50">
                            <TableHead>{t('Name')}</TableHead>
                            <TableHead>{t('Email')}</TableHead>
                            {showKind ? (
                                <TableHead>
                                    {answeredMode ? t('Subject') : t('Type')}
                                </TableHead>
                            ) : null}
                            <TableHead>{t('Post')}</TableHead>
                            <TableHead>{t('Status')}</TableHead>
                            <TableHead>{t('Priority Support')}</TableHead>
                            <TableHead>{t('Date')}</TableHead>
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
                                    {emptyLabel}
                                </TableCell>
                            </TableRow>
                        ) : (
                            paginated.data.map((inquiry) => (
                                <TableRow key={inquiry.id}>
                                    <TableCell className="font-medium">
                                        {inquiry.name}
                                    </TableCell>
                                    <TableCell>{inquiry.email}</TableCell>
                                    {showKind ? (
                                        <TableCell>
                                            {t(
                                                answeredMode
                                                    ? (inquiry.topic_label ??
                                                          inquiry.type_label)
                                                    : inquiry.type_label,
                                            )}
                                        </TableCell>
                                    ) : null}
                                    <TableCell className="max-w-xs">
                                        <div className="line-clamp-2 text-sm text-muted-foreground">
                                            {inquiry.message || '—'}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                (
                                                    answeredMode
                                                        ? inquiry.answered
                                                        : inquiry.seen
                                                )
                                                    ? 'secondary'
                                                    : 'default'
                                            }
                                        >
                                            {answeredMode
                                                ? inquiry.answered
                                                    ? t('Answered')
                                                    : t('New')
                                                : inquiry.seen
                                                  ? t('Seen')
                                                  : t('Unread')}
                                        </Badge>
                                    </TableCell>
                                    <TableCell>
                                        {inquiry.priority ? (
                                            <InquirySlaBadge
                                                priority={inquiry.priority}
                                                slaDueAt={inquiry.sla_due_at}
                                                slaBreached={
                                                    inquiry.sla_breached
                                                }
                                                seen={inquiry.seen}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap text-muted-foreground">
                                        {inquiry.created_at
                                            ? new Date(
                                                  inquiry.created_at,
                                              ).toLocaleString()
                                            : '—'}
                                    </TableCell>
                                    <TableCell className="space-x-2 text-right">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                        >
                                            <Link
                                                href={
                                                    routes.show({
                                                        locale,
                                                        inquiry: Number(
                                                            inquiry.id,
                                                        ),
                                                    }).url
                                                }
                                            >
                                                <Eye className="h-4 w-4" />
                                                {t('View')}
                                            </Link>
                                        </Button>
                                        {answeredMode ? (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    toggleAnswered(inquiry)
                                                }
                                            >
                                                {inquiry.answered ? (
                                                    <RotateCcw className="h-4 w-4" />
                                                ) : (
                                                    <Check className="h-4 w-4" />
                                                )}
                                                {inquiry.answered
                                                    ? t('Mark as new')
                                                    : t('Mark as answered')}
                                            </Button>
                                        ) : (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    toggleSeen(inquiry)
                                                }
                                            >
                                                {inquiry.seen ? (
                                                    <EyeOff className="h-4 w-4" />
                                                ) : (
                                                    <Eye className="h-4 w-4" />
                                                )}
                                                {inquiry.seen
                                                    ? t('Unread')
                                                    : t('Seen')}
                                            </Button>
                                        )}
                                        <ConfirmDeleteDialog
                                            description={t(
                                                'This request will be permanently deleted.',
                                            )}
                                            onConfirm={() =>
                                                router.delete(
                                                    routes.destroy({
                                                        locale,
                                                        inquiry: Number(
                                                            inquiry.id,
                                                        ),
                                                    }).url,
                                                )
                                            }
                                        >
                                            <Button
                                                variant="destructive"
                                                size="sm"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                                {t('Remove')}
                                            </Button>
                                        </ConfirmDeleteDialog>
                                    </TableCell>
                                </TableRow>
                            ))
                        )}
                    </TableBody>
                </Table>
            </div>
            <DataPagination meta={paginated} />
        </div>
    );
}
