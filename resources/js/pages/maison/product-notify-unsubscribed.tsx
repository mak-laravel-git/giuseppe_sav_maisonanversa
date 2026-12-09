import { useTranslation } from 'react-i18next';
import { MaisonSeoHead } from '@/components/maison/seo/maison-seo-head';
import { PageHero } from '@/components/maison/ui/page-hero';

export default function ProductNotifyUnsubscribed() {
    const { t } = useTranslation();

    return (
        <>
            <MaisonSeoHead />
            <PageHero
                eyebrow={t('Notify me')}
                title={t('Unsubscribed')}
                subtitle={t(
                    'We will not send you an email about this product.',
                )}
            />
        </>
    );
}
