import type { PriceLock } from '@/types/global';

/**
 * What stands where the price would be when the viewer may not see it. The
 * server sends no amount in that case; this only explains why. Null means the
 * house shows nothing at all where the price would be.
 */
export function priceLockLabel(
    t: (key: string) => string,
    lock: PriceLock,
): string | null {
    switch (lock) {
        case 'login':
            return t('Log in to see the price');
        case 'founding_circle':
            return t('Price for Founding Circle members');
        case 'on_request':
            return t('Price on request');
        case 'no_price':
            return null;
    }
}
