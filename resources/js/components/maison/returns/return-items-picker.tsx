import { useTranslation } from 'react-i18next';
import { cn } from '@/lib/utils';
import type { OrderItemLine } from '@/types/order';

/** Order item id => units chosen to return. */
export type ReturnSelection = Record<number, number>;

/** Everything that can still be returned, all of it chosen. */
export function fullSelection(items: OrderItemLine[]): ReturnSelection {
    return Object.fromEntries(
        items
            .filter((item) => item.returnable_quantity > 0)
            .map((item) => [item.id, item.returnable_quantity]),
    );
}

/** What the chosen units come to, as "249,00". */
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
 * each. The choice is submitted as `items[orderItemId] = units`; an unticked
 * line sends 0.
 */
export function ReturnItemsPicker({
    items,
    value,
    onChange,
    tone = 'dark',
}: {
    items: OrderItemLine[];
    value: ReturnSelection;
    onChange: (next: ReturnSelection) => void;
    tone?: 'dark' | 'light';
}) {
    const { t } = useTranslation();
    const returnable = items.filter((item) => item.returnable_quantity > 0);
    const dark = tone === 'dark';

    return (
        <div className="space-y-4">
            <ul
                className={cn(
                    'divide-y',
                    dark ? 'divide-gold/15' : 'divide-gold/25',
                )}
            >
                {returnable.map((item) => {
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
