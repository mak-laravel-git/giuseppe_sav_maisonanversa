import type { Auth } from '@/types/auth';
import type { BagTexts, CartPageData } from '@/types/cart';
import type { Locale } from '@/types/locale';
import type { SharedNotifications } from '@/types/notification';
import type { SeoDocument } from '@/types/seo';

export type RegistrationShared = {
    /** False while new sign-ups are paused (env and/or Admin). */
    enabled?: boolean;
};

/** Why the viewer may not see a price; the amount is empty when set. */
export type PriceLock = 'login' | 'founding_circle' | 'on_request' | 'no_price';

/** One option (size, colour, ...) of a stock product. */
export type CheckoutVariant = {
    id: number;
    name: string;
    sku?: string | null;
    amount: string;
    display_amount: string;
    in_stock: boolean;
    /** The option's own photo; the product's photos are shown without one. */
    image_url?: string | null;
};

export type CheckoutShared = {
    /** False while purchases are paused (env and/or Admin). */
    enabled?: boolean;
    /** False when this product is not on sale (coming soon, archived, unpublished). */
    purchasable?: boolean;
    productId: number | null;
    productSlug?: string | null;
    currency: string;
    amount: string;
    displayAmount: string;
    priceLock?: PriceLock | null;
    productName: string;
    deliveryLabel: string | null;
    productType?: 'limited_edition' | 'simple' | 'bundle';
    /** Optional product-level catalog SKU when the line has no option SKU. */
    sku?: string | null;
    /** The options the buyer chooses from; empty for a product without options. */
    variants?: CheckoutVariant[];
    editionPieceId?: number | null;
    editionNumber?: number | null;
    editionLabel?: string | null;
};

export type SiteShared = {
    phone: string | null;
    whatsapp: string;
    emailHello: string;
    emailPress: string;
    instagramUrl: string;
    whatsappHref: string;
    phoneHref: string | null;
    emailHelloHref: string;
    emailPressHref: string;
};

export type CommerceShared = {
    shippingEstimateMin: string;
    shippingEstimateMax: string;
    shippingEuIncluded: boolean;
    defaultExpectedDeliveryLabel: string | null;
    pricesIncludeTax: boolean;
};

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            locale: Locale;
            availableLocales: Locale[];
            availableImages: string[];
            checkout: CheckoutShared;
            /** Lines in the bag (0 for a visitor with none); null for staff, who have no bag. */
            cartCount: number | null;
            /** The bag's contents for the slide-in panel; empty for a visitor with none, null for staff. */
            bag: CartPageData | null;
            /** The bag wording in the visitor's language (editable in the dashboard). */
            bagTexts: BagTexts;
            registration: RegistrationShared;
            foundingRegister: {
                taken_count: number;
                remaining_count: number;
                places_total: number;
                latest_entry: { number: string; label: string } | null;
            };
            commerce: CommerceShared;
            site: SiteShared;
            seo: SeoDocument;
            notifications?: SharedNotifications | null;
            chat?: { unreadTotal: number } | null;
            [key: string]: unknown;
        };
    }
}
