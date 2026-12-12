import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { MaisonLink } from '@/components/maison/maison-link';
import { PlaceholderImage } from '@/components/maison/placeholder-image';
import { ProductCover } from '@/components/maison/product/product-catalog-card';
import { Eyebrow } from '@/components/maison/ui/eyebrow';
import { MaisonButton } from '@/components/maison/ui/maison-button';
import { Reveal } from '@/components/maison/ui/reveal';
import { Section, Wrap } from '@/components/maison/ui/section';
import { useLocale } from '@/hooks/use-locale';
import { foundingProductUrl } from '@/lib/maison-navigation';

export type HomeProductData = {
    name?: string;
    eyebrow?: string;
    intro?: string;
    status?: string;
    edition_total?: number | null;
    cover?: string | null;
    features?: string[];
    includes?: string[];
};

const FALLBACK_FEATURES = [
    'Carbon frame',
    'Titanium face',
    'Genuine leather grip',
    'Heritage Certificate + Passport',
    'Founding Circle invitation',
    'Premium packaging',
] as const;

function statusLabel(t: (key: string) => string, status: string): string {
    switch (status) {
        case 'active':
            return t('Available');
        case 'coming_soon':
            return t('Coming soon');
        default:
            return t('Sold out');
    }
}

export function HomeProduct({ product }: { product?: HomeProductData | null }) {
    const { t } = useTranslation();
    const { locale } = useLocale();
    const { foundingRegister } = usePage().props;
    const fromProduct = (product?.features ?? []).filter(
        (value) => value.trim() !== '',
    );
    const usingFallback = fromProduct.length === 0;
    const list = usingFallback ? [...FALLBACK_FEATURES] : fromProduct;
    const editionTotal =
        product?.edition_total ?? foundingRegister?.places_total ?? 100;
    const name = product?.name?.trim() || t('Heritage Nº 001');
    const eyebrow = product?.eyebrow?.trim() || name;
    const intro =
        product?.intro?.trim() ||
        t(
            'The Founding Edition. Limited to 100 pieces in Europe. Each accompanied by a Heritage Certificate, Passport and a personal letter.',
        );
    const status = product?.status ?? 'active';
    const totalLabel = String(editionTotal).padStart(3, '0');

    return (
        <Section tone="cream2">
            <Wrap>
                <div className="grid items-center gap-10 ma-md:grid-cols-2 ma-md:gap-12 ma-lg:grid-cols-[1fr_1.3fr_1fr] ma-lg:gap-15">
                    <Reveal>
                        <Eyebrow tone="gold2">{eyebrow}</Eyebrow>
                        <h2 className="mt-3 mb-4 font-serif text-[clamp(28px,3.5vw,46px)] leading-[1.15] font-medium tracking-[0.06em] uppercase">
                            {t('The First.')}
                            <br />
                            {t('The Original.')}
                            <br />
                            {t('Yours.')}
                        </h2>
                        <p className="mb-5 text-[15px] leading-[1.8] text-choc3">
                            {intro}
                        </p>
                        <ul className="mb-8 flex flex-col gap-2">
                            {list.map((spec) => (
                                <li
                                    key={spec}
                                    className="flex items-center gap-2.5 font-sans text-[13px] text-choc3 before:text-[20px] before:leading-0 before:text-gold2 before:content-['·']"
                                >
                                    {usingFallback ? t(spec) : spec}
                                </li>
                            ))}
                        </ul>
                        <MaisonButton
                            as={MaisonLink}
                            variant="choc"
                            href={foundingProductUrl(locale)}
                        >
                            {t('Discover the Racket →')}
                        </MaisonButton>
                    </Reveal>

                    <Reveal className="relative aspect-3/4 w-full overflow-hidden">
                        <ProductCover src={product?.cover ?? null} alt={name} />
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_40%_35%,rgba(141,112,90,0.05)_0%,transparent_60%)]"
                        />
                        <div className="pointer-events-none absolute inset-0 bg-linear-to-t from-choc/55 via-choc/5 to-choc/5" />
                        <div className="absolute top-6 right-6 text-right font-serif text-[10px] tracking-[0.2em] text-gold/55 uppercase">
                            {name}
                            <br />
                            {statusLabel(t, status)}
                        </div>
                        <div className="absolute bottom-6 left-6 flex items-center gap-3">
                            <div className="flex size-10 items-center justify-center overflow-hidden border border-gold">
                                <PlaceholderImage
                                    asset="logo-icon"
                                    ratio="1 / 1"
                                    alt=""
                                    captioned={false}
                                    className="size-full"
                                />
                            </div>
                            <p className="font-sans text-[7px] leading-[1.8] tracking-[0.18em] text-sand uppercase">
                                Maison Anversa
                                <br />
                                {t('Antwerp · Belgium')}
                            </p>
                        </div>
                    </Reveal>

                    <Reveal className="ma-md:col-span-2 ma-lg:col-span-1">
                        <div className="mx-auto w-full max-w-70 border border-gold/25 px-6 py-8 text-center ma-lg:mx-0 ma-lg:max-w-none">
                            <div className="mb-1.5 font-serif text-[68px] leading-none font-light text-gold2 lining-nums">
                                {editionTotal}
                            </div>
                            <div className="font-sans text-[8px] font-light tracking-[0.28em] text-choc3 uppercase">
                                {t('Pieces Only')}
                                <br />
                                {t('Europe')}
                            </div>
                            <div className="mx-auto my-3.5 h-px w-7 bg-gold/30" />
                            <div className="font-sans text-[8px] leading-[2] font-light tracking-[0.2em] text-choc3 uppercase">
                                {t('Each piece individually')}
                                <br />
                                {t('numbered')}
                            </div>
                            <div className="mt-3.5 font-serif text-lg font-medium tracking-[0.1em] text-choc lining-nums">
                                001 / {totalLabel}
                            </div>
                        </div>
                    </Reveal>
                </div>
            </Wrap>
        </Section>
    );
}
