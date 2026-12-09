import type { PriceLock } from '@/types/global';

export type CartLine = {
    id: number;
    quantity: number;
    max_quantity: number;
    is_limited: boolean;
    /** Why this line cannot be bought right now, or null. */
    problem: string | null;
    /** The number the member picked, while it is still theirs to have. */
    edition: { piece_id: number; label: string } | null;
    /** A number was picked but has since been taken or let go. */
    edition_lost: boolean;
    price_lock: PriceLock | null;
    unit_amount: string;
    display_unit_amount: string;
    display_line_amount: string;
    product: {
        id: number;
        slug: string;
        name: string;
        cover_asset: string | null;
        type: 'limited_edition' | 'simple';
    };
};

export type CartPageData = {
    lines: CartLine[];
    total: string;
    display_total: string;
    can_checkout: boolean;
    purchases_enabled: boolean;
};
