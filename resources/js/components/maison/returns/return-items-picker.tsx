import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { OrderItemLine } from '@/types/order';

/** Order item id => units chosen to return. */
export type ReturnSelection = Record<number, number>;

/** orderItemId => childKey => units */
export type BundleReturnSelection = Record<number, Record<string, number>>;

/** Everything that can still be returned, all of it chosen. */
export function fullSelection(items: OrderItemLine[]): {
    items: ReturnSelection;
    bundleItems: BundleReturnSelection;
} {
    const nextItems: ReturnSelection = {};
    const nextBundle: BundleReturnSelection = {};

    for (const item of items) {
        const children = (item.bundle_children ?? []).filter(
            (child) => child.returnable_quantity > 0,
        );

        if (children.length > 0) {
            nextBundle[item.id] = Object.fromEntries(
                children.map((child) => [child.key, child.returnable_quantity]),
            );
            continue;
        }

        if (item.returnable_quantity > 0) {
            nextItems[item.id] = item.returnable_quantity;
        }
    }

    return { items: nextItems, bundleItems: nextBundle };
}

/** What the chosen units come to, as "249,00" (set children have no line price). */
export function selectionTotal(
    items: OrderItemLine[],
    selection: ReturnSelection,
): string {
    const cents = items.reduce(
        (sum, item) =>
            sum +
            Math.round(Number.parseFloat(item.unit_amount) * 100) *
                (selection[item.id] ?? 0),
        0,
    );

    return new Intl.NumberFormat('nl-BE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(cents / 100);
}

/**
 * Lets the customer pick which products of an order go back, and how many of
 * each. Sets expand to their children. Submitted as `items[id]` and
 * `bundle_items[orderItemId][childKey]`.
 */
export function ReturnItemsPicker({
    items,
    value,
    bundleValue,
    onChange,
    onBundleChange,
    tone = 'dark',
}: {
    items: OrderItemLine[];
    value: ReturnSelection;
    bundleValue: BundleReturnSelection;
    onChange: (next: ReturnSelection) => void;
    onBundleChange: (next: BundleReturnSelection) => void;
    tone?: 'dark' | 'light';
}) {
    const { t } = useTranslation();
    const dark = tone === 'dark';

    const returnable = items.filter((item) => {
        const children = item.bundle_children ?? [];
        if (children.some((child) => child.returnable_quantity > 0)) {
            return true;
        }

        return item.returnable_quantity > 0;
    });

    return (
        <div className="space-y-4">
            <ul
                className={cn(
                    'divide-y',
                    dark ? 'divide-gold/15' : 'divide-gold/25',
                )}
            >
                {returnable.map((item) => {
                    const children = (item.bundle_children ?? []).filter(
                        (child) => child.returnable_quantity > 0,
                    );

                    if (children.length > 0) {
                        return (
                            <li key={item.id} className="space-y-3 py-3">
                                <p
                                    className={cn(
                                        'font-sans text-sm',
                                        dark ? 'text-cream' : 'text-choc',
                                    )}
                                >
                                    {item.name}
                                </p>
                                <ul className="space-y-2 pl-4">
                                    {children.map((child) => {
                                        const chosen =
                                            bundleValue[item.id]?.[child.key] ??
                                            0;

                                        return (
                                            <li
                                                key={child.key}
                                                className="flex items-start gap-3"
                                            >
                                                <input
                                                    type="checkbox"
                                                    id={`return-bundle-${item.id}-${child.key}`}
                                                    checked={chosen > 0}
                                                    onChange={(event) => {
                                                        const forItem = {
                                                            ...(bundleValue[
                                                                item.id
                                                            ] ?? {}),
                                                            [child.key]:
                                                                event.target
                                                                    .checked
                                                                    ? child.returnable_quantity
                                                                    : 0,
                                                        };
                                                        onBundleChange({
                                                            ...bundleValue,
                                                            [item.id]: forItem,
                                                        });
                                                    }}
                                                    className="mt-1"
                                                />
                                                <label
                                                    htmlFor={`return-bundle-${item.id}-${child.key}`}
                                                    className="min-w-0 flex-1 cursor-pointer"
                                                >
                                                    <span
                                                        className={cn(
                                                            'block',
                                                            dark
                                                                ? 'text-cream'
                                                                : 'text-choc',
                                                        )}
                                                    >
                                                        {child.name}
                                                    </span>
                                                </label>
                                                {child.returnable_quantity >
                                                1 ? (
                                                    <select
                                                        aria-label={t(
                                                            'Quantity',
                                                        )}
                                                        value={chosen}
                                                        onChange={(event) =>
                                                            onBundleChange({
                                                                ...bundleValue,
                                                                [item.id]: {
                                                                    ...(bundleValue[
                                                                        item.id
                                                                    ] ?? {}),
                                                                    [child.key]:
                                                                        Number(
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        ),
                                                                },
                                                            })
                                                        }
                                                        className={cn(
                                                            'border px-2 py-1 font-sans text-sm',
                                                            dark
                                                                ? 'border-gold/25 bg-choc text-cream'
                                                                : 'border-gold/40 bg-cream text-choc',
                                                        )}
                                                    >
                                                        {Array.from(
                                                            {
                                                                length:
                                                                    child.returnable_quantity +
                                                                    1,
                                                            },
                                                            (_, units) => (
                                                                <option
                                                                    key={units}
                                                                    value={
                                                                        units
                                                                    }
                                                                >
                                                                    {units}
                                                                </option>
                                                            ),
                                                        )}
                                                    </select>
                                                ) : null}
                                                <input
                                                    type="hidden"
                                                    name={`bundle_items[${item.id}][${child.key}]`}
                                                    value={chosen}
                                                />
                                            </li>
                                        );
                                    })}
                                </ul>
                            </li>
                        );
                    }

                    const chosen = value[item.id] ?? 0;

                    return (
                        <li
                            key={item.id}
                            className="flex items-start gap-3 py-3"
                        >
                            <input
                                type="checkbox"
                                id={`return-item-${item.id}`}
                                checked={chosen > 0}
                                onChange={(event) =>
                                    onChange({
                                        ...value,
                                        [item.id]: event.target.checked
                                            ? item.returnable_quantity
                                            : 0,
                                    })
                                }
                                className="mt-1"
                            />
                            <label
                                htmlFor={`return-item-${item.id}`}
                                className="min-w-0 flex-1 cursor-pointer"
                            >
                                <span
                                    className={cn(
                                        'block',
                                        dark ? 'text-cream' : 'text-choc',
                                    )}
                                >
                                    {item.name}
                                    {item.edition_number
                                        ? ` — Nº ${item.edition_number}`
                                        : ''}
                                </span>
                                <span
                                    className={cn(
                                        'mt-1 block font-sans text-xs',
                                        dark ? 'text-sand' : 'text-choc3',
                                    )}
                                >
                                    {item.unit_price}
                                </span>
                            </label>

                            {item.returnable_quantity > 1 ? (
                                <select
                                    aria-label={t('Quantity')}
                                    value={chosen}
                                    onChange={(event) =>
                                        onChange({
                                            ...value,
                                            [item.id]: Number(
                                                event.target.value,
                                            ),
                                        })
                                    }
                                    className={cn(
                                        'border px-2 py-1 font-sans text-sm',
                                        dark
                                            ? 'border-gold/25 bg-choc text-cream'
                                            : 'border-gold/40 bg-cream text-choc',
                                    )}
                                >
                                    {Array.from(
                                        {
                                            length:
                                                item.returnable_quantity + 1,
                                        },
                                        (_, units) => (
                                            <option key={units} value={units}>
                                                {units}
                                            </option>
                                        ),
                                    )}
                                </select>
                            ) : null}

                            <input
                                type="hidden"
                                name={`items[${item.id}]`}
                                value={chosen}
                            />
                        </li>
                    );
                })}
            </ul>

            <p
                className={cn(
                    'font-serif text-sm italic',
                    dark ? 'text-sand' : 'text-choc3',
                )}
            >
                {t(
                    'Include everything that came with it: box, Heritage Passport, cards and accessories.',
                )}
            </p>
        </div>
    );
}
