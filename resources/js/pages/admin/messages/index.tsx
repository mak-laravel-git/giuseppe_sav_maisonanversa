import { Head } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { InquiryInbox } from '@/components/admin/inquiry-inbox';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import messages from '@/routes/admin/messages';
import type { Paginated } from '@/types/admin';
import type {
    InquiryFilters,
    InquiryListItem,
    InquiryRouteHelpers,
} from '@/types/inquiry';

export default function MessagesIndex({
    inquiries,
    filters,
    perPageOptions = [10, 15, 25, 50, 100],
}: {
    inquiries: Paginated<InquiryListItem>;
    filters: InquiryFilters;
    perPageOptions?: number[];
}) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={t('Contact messages')} />
            <InquiryInbox
                title={t('Contact messages')}
                description={t('Messages from the contact form, newest first.')}
                icon={Inbox}
                inquiries={inquiries}
                filters={filters}
                perPageOptions={perPageOptions}
                routes={messages as InquiryRouteHelpers}
                emptyLabel={t('No requests found.')}
            />
        </>
    );
}

MessagesIndex.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        { title: 'Berichten', href: messages.index(wayfinderLocale()) },
    ],
};
