import { Head, router, useForm } from '@inertiajs/react';
import { Loader2, Mail, Pencil, Plus, Send, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPageHeader } from '@/components/admin/admin-page-header';
import { AdminPanel } from '@/components/admin/admin-resource-shell';
import { ConfirmDeleteDialog } from '@/components/admin/confirm-delete-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import notificationEmails from '@/routes/admin/notification-emails';

type Recipient = {
    id: number;
    email: string;
    name: string | null;
    types: string[];
    is_active: boolean;
};

type TypeOption = { value: string; label: string };

type Routing = TypeOption & { emails: string[]; is_fallback: boolean };

type RecipientForm = {
    email: string;
    name: string;
    types: string[];
    is_active: boolean;
};

function RecipientDialog({
    recipient,
    types,
    onClose,
}: {
    recipient: Recipient | null;
    types: TypeOption[];
    onClose: () => void;
}) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    const form = useForm<RecipientForm>({
        email: recipient?.email ?? '',
        name: recipient?.name ?? '',
        types: recipient?.types ?? [],
        is_active: recipient?.is_active ?? true,
    });
    const typesError = Object.entries(form.errors).find(([key]) =>
        key.startsWith('types'),
    )?.[1];

    function submit(event: FormEvent) {
        event.preventDefault();

        form.submit(
            recipient
                ? notificationEmails.update({
                      locale,
                      notificationRecipient: recipient.id,
                  })
                : notificationEmails.store(locale),
            { preserveScroll: true, onSuccess: onClose },
        );
    }

    function toggleType(value: string, checked: boolean) {
        form.setData(
            'types',
            checked
                ? [...form.data.types, value]
                : form.data.types.filter((type) => type !== value),
        );
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {recipient
                            ? t('Edit notification email')
                            : t('Add notification email')}
                    </DialogTitle>
                    <DialogDescription>
                        {t('This address is never shown on the website.')}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-5">
                    <div className="grid gap-2">
                        <Label htmlFor="recipient-email">{t('Email')}</Label>
                        <Input
                            id="recipient-email"
                            type="email"
                            required
                            maxLength={255}
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                        />
                        <InputError message={form.errors.email} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="recipient-name">{t('Name')}</Label>
                        <Input
                            id="recipient-name"
                            maxLength={255}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <fieldset className="grid gap-3">
                        <legend className="mb-3 text-sm font-medium">
                            {t('Receives')}
                        </legend>
                        {types.map((type) => (
                            <Label
                                key={type.value}
                                className="flex items-center gap-2 font-normal"
                            >
                                <Checkbox
                                    checked={form.data.types.includes(
                                        type.value,
                                    )}
                                    onCheckedChange={(checked) =>
                                        toggleType(type.value, checked === true)
                                    }
                                />
                                {t(type.label)}
                            </Label>
                        ))}
                        <InputError message={typesError} />
                    </fieldset>
                    <Label className="flex items-center gap-2 font-normal">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(checked) =>
                                form.setData('is_active', checked === true)
                            }
                        />
                        {t('Active')}
                    </Label>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                        >
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? (
                                <Loader2 className="size-4 animate-spin" />
                            ) : null}
                            {t('Save')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function NotificationEmailsIndex({
    recipients,
    types,
    routing,
}: {
    recipients: Recipient[];
    types: TypeOption[];
    routing: Routing[];
}) {
    const { t } = useTranslation();
    const locale = wayfinderLocale();
    // undefined: closed. null: adding. A recipient: editing it.
    const [editing, setEditing] = useState<Recipient | null | undefined>(
        undefined,
    );
    const [testingId, setTestingId] = useState<number | null>(null);

    function sendTest(recipient: Recipient) {
        router.post(
            notificationEmails.test({
                locale,
                notificationRecipient: recipient.id,
            }).url,
            {},
            {
                preserveScroll: true,
                onStart: () => setTestingId(recipient.id),
                onFinish: () => setTestingId(null),
            },
        );
    }

    function labelFor(value: string): string {
        return t(types.find((type) => type.value === value)?.label ?? value);
    }

    return (
        <>
            <Head title={t('Notification emails')} />
            <div className="w-full space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <AdminPageHeader
                    title={t('Notification emails')}
                    description={t(
                        'Which mailboxes receive messages, orders and returns from the website.',
                    )}
                    icon={Mail}
                >
                    <Button onClick={() => setEditing(null)}>
                        <Plus className="size-4" />
                        {t('Add email')}
                    </Button>
                </AdminPageHeader>

                <AdminPanel title={t('Recipients')}>
                    {recipients.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            {t(
                                'No addresses yet. Notifications go to the default addresses below.',
                            )}
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {recipients.map((recipient) => (
                                <li
                                    key={recipient.id}
                                    className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0 space-y-2">
                                        <p className="font-medium wrap-break-word">
                                            {recipient.email}
                                            {recipient.name ? (
                                                <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                    {recipient.name}
                                                </span>
                                            ) : null}
                                        </p>
                                        <div className="flex flex-wrap gap-1.5">
                                            {recipient.is_active ? null : (
                                                <Badge variant="destructive">
                                                    {t('Inactive')}
                                                </Badge>
                                            )}
                                            {recipient.types.map((type) => (
                                                <Badge
                                                    key={type}
                                                    variant="secondary"
                                                >
                                                    {labelFor(type)}
                                                </Badge>
                                            ))}
                                        </div>
                                    </div>
                                    <div className="flex shrink-0 flex-wrap gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            disabled={testingId !== null}
                                            onClick={() => sendTest(recipient)}
                                        >
                                            {testingId === recipient.id ? (
                                                <Loader2 className="size-4 animate-spin" />
                                            ) : (
                                                <Send className="size-4" />
                                            )}
                                            {t('Send test email')}
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setEditing(recipient)
                                            }
                                        >
                                            <Pencil className="size-4" />
                                            {t('Edit')}
                                        </Button>
                                        <ConfirmDeleteDialog
                                            description={t(
                                                'This address will stop receiving notifications.',
                                            )}
                                            onConfirm={() =>
                                                router.delete(
                                                    notificationEmails.destroy({
                                                        locale,
                                                        notificationRecipient:
                                                            recipient.id,
                                                    }).url,
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            <Button
                                                variant="destructive"
                                                size="sm"
                                            >
                                                <Trash2 className="size-4" />
                                                {t('Remove')}
                                            </Button>
                                        </ConfirmDeleteDialog>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </AdminPanel>

                <AdminPanel
                    title={t('Where notifications go now')}
                    description={t(
                        'A notification without an active recipient goes to its default address, so nothing is lost.',
                    )}
                >
                    <dl className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {routing.map((route) => (
                            <div
                                key={route.value}
                                className="min-w-0 space-y-1"
                            >
                                <dt className="flex flex-wrap items-center gap-2 text-sm font-medium">
                                    {t(route.label)}
                                    {route.is_fallback ? (
                                        <Badge variant="outline">
                                            {t('Default')}
                                        </Badge>
                                    ) : null}
                                </dt>
                                {route.emails.length === 0 ? (
                                    <dd className="text-sm text-destructive">
                                        {t('Nobody receives this.')}
                                    </dd>
                                ) : (
                                    route.emails.map((email) => (
                                        <dd
                                            key={email}
                                            className="text-sm wrap-break-word text-muted-foreground"
                                        >
                                            {email}
                                        </dd>
                                    ))
                                )}
                            </div>
                        ))}
                    </dl>
                </AdminPanel>
            </div>

            {editing !== undefined ? (
                <RecipientDialog
                    key={editing?.id ?? 'new'}
                    recipient={editing}
                    types={types}
                    onClose={() => setEditing(undefined)}
                />
            ) : null}
        </>
    );
}

NotificationEmailsIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        {
            title: 'Notification emails',
            href: notificationEmails.index(wayfinderLocale()),
        },
    ],
};
