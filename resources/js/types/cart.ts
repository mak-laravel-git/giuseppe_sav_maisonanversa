import type { CheckoutShared, PriceLock } from '@/types/global';

export type CartLine = {
    id: number;
    quantity: number;
    max_quantity: number;
    /** Why the quantity cannot go up any further, or null while it can. */
    limit_message: string | null;
    is_limited: boolean;
    /** Why this line cannot be bought right now, or null. */
    problem: string | null;
    /** The number the member picked, while it is still theirs to have. */
    edition: { piece_id: number; label: string; number: string } | null;
    /** A number was picked but has since been taken or let go. */
    edition_lost: boolean;
    /** When the held number goes back to the register (ISO 8601). */
    hold_expires_at: string | null;
    /** Edition and number, or the variant, under the product's name. */
    subtitle: string;
    /** What a set contains, per set; empty for any other product. */
    bundle_items: { name: string; quantity: number }[];
    /** Optional catalog SKU for this bag line. */
    sku: string | null;
    /** The option chosen, for a product that has options. */
    variant: { id: number; name: string; sku?: string | null } | null;
    price_lock: PriceLock | null;
    unit_amount: string;
    display_unit_amount: string;
    display_line_amount: string;
    product: {
        id: number;
        slug: string;
        name: string;
        cover_asset: string | null;
        type: 'limited_edition' | 'simple' | 'bundle';
    };
};

/** A product the bag suggests ("Maak het ritueel compleet"). */
export type RitualSuggestion = {
    id: number;
    slug: string;
    name: string;
    cover_asset: string | null;
    kind: 'available' | 'coming_soon';
    /** The product has options, so it is chosen on its own page. */
    needs_choice: boolean;
    type: 'limited_edition' | 'simple' | 'bundle';
    display_amount: string;
    checkout: CheckoutShared;
};

export type CartGiftData = {
    is_gift: boolean;
    message: string;
    max_length: number;
};

export type CartPageData = {
    lines: CartLine[];
    total: string;
    display_total: string;
    vat: { rate: string; amount: string; display_amount: string };
    can_checkout: boolean;
    purchases_enabled: boolean;
    shipping_included: boolean;
    gift: CartGiftData;
    ritual: RitualSuggestion[];
    /** Numbers that were let go since the bag was last shown. */
    notices: string[];
};

/** The editable bag wording for the visitor's language (defaults already filled in). */
export type BagTexts = {
    title: string;
    empty_message: string;
    empty_link_label: string;
    gift_label: string;
    gift_helper: string;
    gift_placeholder: string;
    ritual_heading: string;
    shipping_line: string;
    payment_line: string;
    continue_label: string;
    checkout_label: string;
};
