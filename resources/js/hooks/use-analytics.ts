import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

declare global {
    interface Window {
        gtag?: (...args: unknown[]) => void;
    }
}

/** One product line in a GA4 e-commerce event. */
export type AnalyticsItem = {
    item_id: string;
    item_name: string;
    price?: number;
    quantity?: number;
};

export type EcommerceEvent = 'add_to_cart' | 'begin_checkout' | 'purchase';

function allowsAnalytics(raw: string | null | undefined): boolean {
    if (!raw) {
        return false;
    }

    try {
        return Boolean((JSON.parse(raw) as { analytics?: boolean }).analytics);
    } catch {
        return false;
    }
}

/**
 * Sends a GA4 e-commerce event, and only when the visitor agreed to analytics.
 * Without that consent the page never loads gtag, so there is nothing to call.
 */
export function useAnalytics(): (
    event: EcommerceEvent,
    params: Record<string, unknown>,
) => void {
    const { cookieConsent } = usePage<{ cookieConsent?: string | null }>()
        .props;
    const allowed = allowsAnalytics(cookieConsent);

    return useCallback(
        (event, params) => {
            if (!allowed || typeof window.gtag !== 'function') {
                return;
            }

            window.gtag('event', event, params);
        },
        [allowed],
    );
}

/** Euro amount from a "1234.50" string, for event values. */
export function toNumber(amount: string): number {
    const value = Number.parseFloat(amount);

    return Number.isFinite(value) ? value : 0;
}
