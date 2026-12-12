import { createContext, useContext } from 'react';
import type { ReactNode } from 'react';
import type { AuthView } from '@/components/maison/modals/auth-modal';
import type { CheckoutShared } from '@/types/global';

/**
 * Per-product checkout context for the order modal. Optional: pages that
 * call `openOrder()` without one keep buying the global (founding SKU).
 */
export type OrderProductContext = CheckoutShared;

/** A number the visitor already chose (e.g. in the opening), so the picker need not ask again. */
export type PreselectedEdition = {
    editionPieceId: number;
    editionLabel: string;
};

/**
 * The shell owns the modals, so any page that needs to open one reaches through
 * here rather than inventing its own overlay.
 */
export type ShellActions = {
    openNewsletter: () => void;
    openOrder: (product?: OrderProductContext) => void;
    openPurchase: (
        product?: OrderProductContext,
        edition?: PreselectedEdition,
    ) => void;
    openCertificate: () => void;
    openAuth: (view?: AuthView) => void;
    /** Opens the shopping bag panel. */
    openBag: () => void;
};

const ShellActionsContext = createContext<ShellActions | null>(null);

export function ShellActionsProvider({
    value,
    children,
}: {
    value: ShellActions;
    children: ReactNode;
}) {
    return (
        <ShellActionsContext.Provider value={value}>
            {children}
        </ShellActionsContext.Provider>
    );
}

export function useShellActions(): ShellActions {
    const actions = useContext(ShellActionsContext);

    if (!actions) {
        throw new Error('useShellActions must be used inside FrontendLayout.');
    }

    return actions;
}

/** Null outside FrontendLayout (e.g. member area cards that only join when authed). */
export function useOptionalShellActions(): ShellActions | null {
    return useContext(ShellActionsContext);
}
