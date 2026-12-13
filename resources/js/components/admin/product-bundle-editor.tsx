import { useForm } from '@inertiajs/react';
import { Loader2, Plus, Save, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPanel } from '@/components/admin/admin-resource-shell';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import products from '@/routes/admin/products';

export type BundleItemRow = {
    child_product_id: string;
    product_variant_id: string;
    quantity: string;
};

export type SimpleProductCandidate = {
    id: number;
    name: string;
    variants: { id: number; name: string }[];
};

const MAX_ITEMS = 20;

/**
 * Children of a Set: each Simple product (and fixed option) one set takes from stock.
 */
export function ProductBundleEditor({
    productId,
    items,
    candidates,
}: {
    productId: number;
    items: BundleItemRow[];
    candidates: SimpleProductCandidate[];
}) {
    const { t } = useTranslation();
    const form = useForm<{ items: BundleItemRow[] }>(
        products.bundleItems.update({
            locale: wayfinderLocale(),
            product: productId,
        }),
        { items },
    );

    const rows = form.data.items;

    function setRows(next: BundleItemRow[]): void {
        form.setData('items', next);
    }

    function setField(
        index: number,
        field: keyof BundleItemRow,
        value: string,
    ): void {
        setRows(
            rows.map((row, at) =>
                at === index ? { ...row, [field]: value } : row,
            ),
        );
    }

    function error(path: string): string | undefined {
        return (form.errors as Record<string, string | undefined>)[path];
    }

    function submit(event: FormEvent): void {
        event.preventDefault();
        form.submit({ preserveScroll: true });
    }

    return (
        <AdminPanel
            title={t('Set contents')}
            description={t(
                'Simple products included in this set. Buying the set reduces each child’s stock by the quantity below. When a child has options, pick one fixed option.',
            )}
        >
            <form onSubmit={submit} className="space-y-5">
                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('No products in this set yet.')}
                    </p>
                ) : null}

                {rows.map((row, index) => {
                    const candidate = candidates.find(
                        (item) => String(item.id) === row.child_product_id,
                    );
                    const variants = candidate?.variants ?? [];

                    return (
                        <div
                            key={index}
                            className="grid gap-3 rounded-md border p-4 sm:grid-cols-[1fr_1fr_6rem_auto]"
                        >
                            <div className="grid gap-2">
                                <Label>{t('Product')}</Label>
                                <select
                                    className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                                    value={row.child_product_id}
                                    onChange={(event) => {
                                        setRows(
                                            rows.map((current, at) =>
                                                at === index
                                                    ? {
                                                          ...current,
                                                          child_product_id:
                                                              event.target
                                                                  .value,
                                                          product_variant_id:
                                                              '',
                                                      }
                                                    : current,
                                            ),
                                        );
                                    }}
                                >
                                    <option value="">
                                        {t('Choose a product')}
                                    </option>
                                    {candidates.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={error(
                                        `items.${index}.child_product_id`,
                                    )}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label>{t('Fixed option')}</Label>
                                <select
                                    className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                                    value={row.product_variant_id}
                                    disabled={variants.length === 0}
                                    onChange={(event) =>
                                        setField(
                                            index,
                                            'product_variant_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        {variants.length === 0
                                            ? t('No options')
                                            : t('Choose an option')}
                                    </option>
                                    {variants.map((variant) => (
                                        <option
                                            key={variant.id}
                                            value={variant.id}
                                        >
                                            {variant.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    message={error(
                                        `items.${index}.product_variant_id`,
                                    )}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label>{t('Qty')}</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    value={row.quantity}
                                    onChange={(event) =>
                                        setField(
                                            index,
                                            'quantity',
                                            event.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={error(`items.${index}.quantity`)}
                                />
                            </div>
                            <div className="flex items-end">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    onClick={() =>
                                        setRows(
                                            rows.filter(
                                                (_, at) => at !== index,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        </div>
                    );
                })}

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={rows.length >= MAX_ITEMS}
                        onClick={() =>
                            setRows([
                                ...rows,
                                {
                                    child_product_id: '',
                                    product_variant_id: '',
                                    quantity: '1',
                                },
                            ])
                        }
                    >
                        <Plus className="size-4" />
                        {t('Add product')}
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? (
                            <Loader2 className="size-4 animate-spin" />
                        ) : (
                            <Save className="size-4" />
                        )}
                        {t('Save set contents')}
                    </Button>
                </div>
                <InputError message={error('items')} />
            </form>
        </AdminPanel>
    );
}
