import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, BellRing, Download, Send } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { DataPagination } from '@/components/admin/data-pagination';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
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
import { useLocale } from '@/hooks/use-locale';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import products from '@/routes/admin/products';
import notifyRequestRoutes from '@/routes/admin/products/notify-requests';
import type { Paginated } from '@/types/admin';

interface NotifyRequestRow {
    id: number;
    email: string;
    locale: string;
    signed_up_at: string | null;
    notified_at: string | null;
}

export default function ProductNotifyRequests({
    product,
    waitingCount,
    notifyRequests,
}: {
    product: { id: number; name: string; canAnnounce: boolean };
    waitingCount: number;
    notifyRequests: Paginated<NotifyRequestRow>;
}) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const [open, setOpen] = useState(false);
    const [sending, setSending] = useState(false);
    const args = { locale, product: product.id };

    function send(): void {
        router.post(
            notifyRequestRoutes.send(args).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onFinish: () => {
                    setSending(false);
                    setOpen(false);
                },
            },
        );
    }

    return (
        <>
            <Head title={t('Notify me')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Notify me')}
                    description={product.name}
                    icon={BellRing}
                >
                    <Button variant="outline" asChild>
                        <Link href={products.show(args)}>
                            <ArrowLeft className="h-4 w-4" />
                            {t('Back to product')}
                        </Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={notifyRequestRoutes.export(args).url}>
                            <Download className="h-4 w-4" />
                            {t('Export')}
                        </a>
                    </Button>
                    <AlertDialog open={open} onOpenChange={setOpen}>
                        <AlertDialogTrigger asChild>
                            <Button
                                disabled={
                                    !product.canAnnounce || waitingCount === 0
                                }
                            >
                                <Send className="h-4 w-4" />
                                {t('Send availability email')}
                            </Button>
                        </AlertDialogTrigger>
                        <AlertDialogContent>
                            <AlertDialogHeader>
                                <AlertDialogTitle>
                                    {t('Send availability email')}
                                </AlertDialogTitle>
                                <AlertDialogDescription>
                                    {t(
                                        '{{count}} people will receive an email that this product is available. This cannot be undone.',
                                        { count: waitingCount },
                                    )}
                                </AlertDialogDescription>
                            </AlertDialogHeader>
                            <AlertDialogFooter>
                                <AlertDialogCancel disabled={sending}>
                                    {t('Cancel')}
                                </AlertDialogCancel>
                                <Button disabled={sending} onClick={send}>
                                    {t('Send')}
                                </Button>
                            </AlertDialogFooter>
                        </AlertDialogContent>
                    </AlertDialog>
                </AdminPageHeader>

                <p className="text-sm text-muted-foreground">
                    {t('Waiting for the email: {{count}}', {
                        count: waitingCount,
                    })}
                    {!product.canAnnounce ? (
                        <>
                            {' · '}
                            {t(
                                'Publish the product, set it to active and open it to everyone first.',
                            )}
                        </>
                    ) : null}
                </p>

                <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
                    <Table>
                        <TableHeader>
                            <TableRow className="bg-muted/50 hover:bg-muted/50">
                                <TableHead>{t('Email')}</TableHead>
                                <TableHead className="hidden sm:table-cell">
                                    {t('Language')}
                                </TableHead>
                                <TableHead className="hidden sm:table-cell">
                                    {t('Signed up')}
                                </TableHead>
                                <TableHead>{t('Status')}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {notifyRequests.data.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={4}
                                        className="py-10 text-center text-sm text-muted-foreground"
                                    >
                                        {t('Nobody has signed up yet.')}
                                    </TableCell>
                                </TableRow>
                            ) : (
                                notifyRequests.data.map((notifyRequest) => (
                                    <TableRow key={notifyRequest.id}>
                                        <TableCell className="font-medium">
                                            {notifyRequest.email}
                                        </TableCell>
                                        <TableCell className="hidden uppercase sm:table-cell">
                                            {notifyRequest.locale}
                                        </TableCell>
                                        <TableCell className="hidden sm:table-cell">
                                            {notifyRequest.signed_up_at
                                                ? new Date(
                                                      notifyRequest.signed_up_at,
                                                  ).toLocaleDateString()
                                                : '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">
                                                {notifyRequest.notified_at
                                                    ? t('Notified')
                                                    : t('Waiting')}
                                            </Badge>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                    <DataPagination meta={notifyRequests} />
                </div>
            </div>
        </>
    );
}

ProductNotifyRequests.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        { title: 'Product', href: products.index(wayfinderLocale()) },
    ],
};
