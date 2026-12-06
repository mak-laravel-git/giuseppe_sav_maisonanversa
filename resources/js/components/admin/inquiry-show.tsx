import { Link, router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { ArrowLeft, Check, Eye, EyeOff, RotateCcw, Trash2 } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import {
    AdminPanel,
    AdminResourceShell,
} from '@/components/admin/admin-resource-shell';
import { ConfirmDeleteDialog } from '@/components/admin/confirm-delete-dialog';
import { InquirySlaBadge } from '@/components/admin/inquiry-sla-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import type { InquiryDetails, InquiryRouteHelpers } from '@/types/inquiry';

const META_LABELS: Record<string, string> = {
    datum: 'Datum',
    moment: 'Preferred time',
    soort: 'Soort',
    ervaring: 'Your experience',
    club_name: 'Club',
    location: 'Locatie',
    courts: 'Courts',
    format: 'Formaat',
    order_number: 'Order number',
};

function Field({
    label,
    value,
    mono = false,
    pre = false,
}: {
    label: string;
    value: string;
    mono?: boolean;
    pre?: boolean;
}) {
    return (
        <div className="grid min-w-0 gap-1">
            <p className="text-xs tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <p
                className={cn(
                    'text-sm font-medium wrap-break-word',
                    mono && 'font-mono tabular-nums',
                    pre && 'whitespace-pre-wrap',
                )}
            >
                {value}
            </p>
        </div>
    );
}

function metaValue(value: unknown): string {
    if (typeof value === 'string' || typeof value === 'number') {
        return String(value);
    }

    if (value === null || value === undefined) {
        return '—';
    }

    return JSON.stringify(value);
}

export function InquiryShow({
    title,
    description,
    icon: Icon,
    inquiry,
    routes,
}: {
    title: string;
    description: string;
    icon: LucideIcon;
    inquiry: InquiryDetails;
    routes: InquiryRouteHelpers;
}) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const metaEntries = Object.entries(inquiry.meta ?? {});

    function toggleSeen() {
        router.patch(
            routes.seen({
                locale,
                inquiry: Number(inquiry.id),
            }).url,
            { seen: !inquiry.seen },
            { preserveScroll: true },
        );
    }

    function toggleAnswered() {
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

    return (
        <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
            <AdminPageHeader
                title={title}
                description={description}
                icon={Icon}
            >
                <Button variant="outline" asChild>
                    <Link href={routes.index(locale).url}>
                        <ArrowLeft className="h-4 w-4" /> {t('Back')}
                    </Link>
                </Button>
            </AdminPageHeader>

            <AdminResourceShell
                aside={
                    <AdminPanel
                        title={t('Actions')}
                        description={t(
                            'Mark this request or return to the list.',
                        )}
                    >
                        <div className="flex flex-col gap-2">
                            {routes.answered ? (
                                <>
                                    <Button
                                        className="w-full"
                                        variant={
                                            inquiry.answered
                                                ? 'outline'
                                                : 'default'
                                        }
                                        onClick={toggleAnswered}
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
                                    <Button variant="outline" asChild>
                                        <a
                                            href={`mailto:${inquiry.email}?subject=${encodeURIComponent(`Re: ${inquiry.subject ?? ''}`)}`}
                                        >
                                            {t('Reply by email')}
                                        </a>
                                    </Button>
                                </>
                            ) : (
                                <Button
                                    variant="outline"
                                    className="w-full"
                                    onClick={toggleSeen}
                                >
                                    {inquiry.seen ? (
                                        <EyeOff className="h-4 w-4" />
                                    ) : (
                                        <Eye className="h-4 w-4" />
                                    )}
                                    {inquiry.seen ? t('Unread') : t('Seen')}
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                asChild
                                className="w-full"
                            >
                                <Link href={routes.index(locale).url}>
                                    <ArrowLeft className="h-4 w-4" />{' '}
                                    {t('Back')}
                                </Link>
                            </Button>
                            <ConfirmDeleteDialog
                                description={t(
                                    'This request will be permanently deleted.',
                                )}
                                onConfirm={() =>
                                    router.delete(
                                        routes.destroy({
                                            locale,
                                            inquiry: Number(inquiry.id),
                                        }).url,
                                    )
                                }
                            >
                                <Button
                                    variant="destructive"
                                    className="w-full"
                                >
                                    <Trash2 className="h-4 w-4" /> {t('Remove')}
                                </Button>
                            </ConfirmDeleteDialog>
                        </div>
                    </AdminPanel>
                }
            >
                <AdminPanel
                    title={t('Request')}
                    description={t('Submission as received.')}
                >
                    <div className="mb-5 flex flex-wrap gap-2">
                        <Badge variant="secondary">
                            {t(inquiry.type_label)}
                        </Badge>
                        {inquiry.topic_label ? (
                            <Badge variant="outline">
                                {t(inquiry.topic_label)}
                            </Badge>
                        ) : null}
                        {routes.answered ? (
                            <Badge
                                variant={
                                    inquiry.answered ? 'secondary' : 'default'
                                }
                            >
                                {inquiry.answered ? t('Answered') : t('New')}
                            </Badge>
                        ) : (
                            <Badge
                                variant={inquiry.seen ? 'secondary' : 'default'}
                            >
                                {inquiry.seen ? t('Seen') : t('Unread')}
                            </Badge>
                        )}
                        {inquiry.priority ? (
                            <InquirySlaBadge
                                priority={inquiry.priority}
                                slaDueAt={inquiry.sla_due_at}
                                slaBreached={inquiry.sla_breached}
                                seen={inquiry.seen}
                            />
                        ) : null}
                    </div>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field label={t('Name')} value={inquiry.name} />
                        <Field label={t('Email')} value={inquiry.email} />
                        <Field
                            label={t('Phone')}
                            value={inquiry.phone || '—'}
                        />
                        <Field
                            label={t('Locale')}
                            value={inquiry.locale.toUpperCase()}
                            mono
                        />
                        <Field
                            label={t('Date')}
                            value={
                                inquiry.created_at
                                    ? new Date(
                                          inquiry.created_at,
                                      ).toLocaleString()
                                    : '—'
                            }
                        />
                        <Field label={t('IP')} value={inquiry.ip || '—'} mono />
                    </div>
                    {inquiry.subject ? (
                        <div className="mt-5">
                            <Field
                                label={t('Subject')}
                                value={inquiry.subject}
                            />
                        </div>
                    ) : null}
                    <div className="mt-5">
                        <Field
                            label={t('Post')}
                            value={inquiry.message || '—'}
                            pre
                        />
                    </div>
                    {metaEntries.length > 0 ? (
                        <div className="mt-5 grid gap-5 sm:grid-cols-2">
                            {metaEntries.map(([key, value]) => (
                                <Field
                                    key={key}
                                    label={t(META_LABELS[key] ?? key)}
                                    value={t(metaValue(value))}
                                />
                            ))}
                        </div>
                    ) : null}
                </AdminPanel>
            </AdminResourceShell>
        </div>
    );
}
