import { Head } from '@inertiajs/react';
import { Inbox } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { InquiryShow } from '@/components/admin/inquiry-show';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import { dashboard } from '@/routes/admin';
import messages from '@/routes/admin/messages';
import type { InquiryDetails, InquiryRouteHelpers } from '@/types/inquiry';

export default function MessagesShow({ inquiry }: { inquiry: InquiryDetails }) {
    const { t } = useTranslation();

    return (
        <>
            <Head title={inquiry.name} />
            <InquiryShow
                title={inquiry.name}
                description={t('Read this message and mark it as answered.')}
                icon={Inbox}
                inquiry={inquiry}
                routes={messages as InquiryRouteHelpers}
            />
        </>
    );
}

MessagesShow.layout = {
    breadcrumbs: [
        { title: 'Dashboard', href: dashboard(wayfinderLocale()) },
        { title: 'Berichten', href: messages.index(wayfinderLocale()) },
        { title: 'Gegevens', href: '#' },
    ],
};
