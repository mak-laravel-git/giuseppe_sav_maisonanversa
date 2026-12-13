import { HomeAntwerp } from '@/components/maison/home/home-antwerp';
import { HomeCircle } from '@/components/maison/home/home-circle';
import { HomeContentGrid } from '@/components/maison/home/home-content-grid';
import { HomeHero } from '@/components/maison/home/home-hero';
import type { HomeHeroContent } from '@/components/maison/home/home-hero';
import { HomeIntro } from '@/components/maison/home/home-intro';
import { HomeManifesto } from '@/components/maison/home/home-manifesto';
import { HomeMarquee } from '@/components/maison/home/home-marquee';
import { HomeNewsletter } from '@/components/maison/home/home-newsletter';
import { HomePreorder } from '@/components/maison/home/home-preorder';
import {
    HomeProduct,
    type HomeProductData,
} from '@/components/maison/home/home-product';
import { HomeRegister } from '@/components/maison/home/home-register';
import { HomeSessions } from '@/components/maison/home/home-sessions';
import { HomeStory } from '@/components/maison/home/home-story';
import { HomeUnboxing } from '@/components/maison/home/home-unboxing';
import { MaisonSeoHead } from '@/components/maison/seo/maison-seo-head';
import type { Edition } from '@/types/edition';
import type { HomeContentPayload } from '@/types/home-content';
import type { SessionCard } from '@/types/session';

export default function Home({
    edition,
    product,
    hero,
    homeContent,
    upcomingSessions = [],
    openSessionsThisWeek = 0,
}: {
    edition: Edition;
    product?: HomeProductData | null;
    hero: HomeHeroContent;
    homeContent: HomeContentPayload;
    upcomingSessions?: SessionCard[];
    openSessionsThisWeek?: number;
}) {
    return (
        <>
            <MaisonSeoHead />
            <HomeHero hero={hero} />
            {homeContent.marquee ? (
                <HomeMarquee items={homeContent.marquee.items} />
            ) : null}
            {homeContent.intro ? (
                <HomeIntro content={homeContent.intro} />
            ) : null}
            {homeContent.story ? (
                <HomeStory content={homeContent.story} />
            ) : null}
            <HomeSessions
                sessions={upcomingSessions}
                openSessionsThisWeek={openSessionsThisWeek}
            />
            {homeContent.antwerp ? (
                <HomeAntwerp content={homeContent.antwerp} />
            ) : null}
            {homeContent.product ? (
                <HomeProduct product={product} content={homeContent.product} />
            ) : null}
            {homeContent.register ? (
                <HomeRegister content={homeContent.register} />
            ) : null}
            {homeContent.unboxing ? (
                <HomeUnboxing content={homeContent.unboxing} />
            ) : null}
            {homeContent.circle ? (
                <HomeCircle content={homeContent.circle} />
            ) : null}
            <HomePreorder edition={edition} includes={product?.includes} />
            {homeContent.contentGrid ? (
                <HomeContentGrid content={homeContent.contentGrid} />
            ) : null}
            {homeContent.manifesto ? (
                <HomeManifesto content={homeContent.manifesto} />
            ) : null}
            {homeContent.newsletter ? (
                <HomeNewsletter content={homeContent.newsletter} />
            ) : null}
        </>
    );
}
