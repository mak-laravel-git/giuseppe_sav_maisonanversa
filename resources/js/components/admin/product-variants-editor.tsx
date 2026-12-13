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

export type VariantRow = {
    id: number | null;
    name: string;
    name_en: string;
    name_fr: string;
    stock_quantity: string;
    amount: string;
    sku: string;
};

const MAX_VARIANTS = 30;

/**
 * The free options of a stock product (a size, a colour, ...). Each has its own
 * stock and, when it should cost something else, its own price; the name is typed
 * for each language. The list is saved on its own, as a whole.
 */
export function ProductVariantsEditor({
    productId,
    variants,
}: {
    productId: number;
    variants: VariantRow[];
}) {
    const { t } = useTranslation();
    const form = useForm<{ variants: VariantRow[] }>(
        products.variants.update({
            locale: wayfinderLocale(),
            product: productId,
        }),
        { variants },
    );

    const rows = form.data.variants;

    function setRows(next: VariantRow[]): void {
        form.setData('variants', next);
    }

    function setField(index: number, field: keyof VariantRow, value: string) {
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
            title={t('Options')}
            description={t(
                'Sizes, colours or other choices. Each option has its own stock and can have its own price and SKU. The buyer chooses one before the product goes in the bag.',
            )}
        >
            <form onSubmit={submit} className="space-y-5">
                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'No options. The product is sold as one, with the stock above.',
                        )}
                    </p>
                ) : (
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'With options, the stock of each option counts and the stock above is not used. An empty price means the product price.',
                        )}
                    </p>
                )}

                {rows.map((row, index) => (
                    <div
                        key={row.id ?? `new-${index}`}
                        className="grid gap-3 rounded-lg border p-4 sm:grid-cols-6"
                    >
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor={`variant-${index}-name`}>
                                {t('Name (Dutch)')}
                            </Label>
                            <Input
                                id={`variant-${index}-name`}
                                value={row.name}
                                maxLength={120}
                                onChange={(event) =>
                                    setField(index, 'name', event.target.value)
                                }
                            />
                            <InputError
                                message={error(`variants.${index}.name`)}
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor={`variant-${index}-name-en`}>
                                {t('Name (English)')}
                            </Label>
                            <Input
                                id={`variant-${index}-name-en`}
                                value={row.name_en}
                                maxLength={120}
                                onChange={(event) =>
                                    setField(
                                        index,
                                        'name_en',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={error(`variants.${index}.name_en`)}
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor={`variant-${index}-name-fr`}>
                                {t('Name (French)')}
                            </Label>
                            <Input
                                id={`variant-${index}-name-fr`}
                                value={row.name_fr}
                                maxLength={120}
                                onChange={(event) =>
                                    setField(
                                        index,
                                        'name_fr',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={error(`variants.${index}.name_fr`)}
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor={`variant-${index}-stock`}>
                                {t('Stock')}
                            </Label>
                            <Input
                                id={`variant-${index}-stock`}
                                type="number"
                                min={0}
                                value={row.stock_quantity}
                                onChange={(event) =>
                                    setField(
                                        index,
                                        'stock_quantity',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={error(
                                    `variants.${index}.stock_quantity`,
                                )}
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor={`variant-${index}-amount`}>
                                {t('Own price (optional)')}
                            </Label>
                            <Input
                                id={`variant-${index}-amount`}
                                inputMode="decimal"
                                value={row.amount}
                                placeholder={t('Product price')}
                                onChange={(event) =>
                                    setField(
                                        index,
                                        'amount',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={error(`variants.${index}.amount`)}
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor={`variant-${index}-sku`}>
                                {t('SKU')}
                            </Label>
                            <Input
                                id={`variant-${index}-sku`}
                                value={row.sku}
                                maxLength={64}
                                placeholder={t('Optional')}
                                onChange={(event) =>
                                    setField(index, 'sku', event.target.value)
                                }
                            />
                            <InputError
                                message={error(`variants.${index}.sku`)}
                            />
                        </div>
                        <div className="flex items-end sm:col-span-2 sm:justify-end">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() =>
                                    setRows(rows.filter((_, at) => at !== index))
                                }
                            >
                                <Trash2 className="size-4" />
                                {t('Remove')}
                            </Button>
                        </div>
                    </div>
                ))}

                <InputError message={error('variants')} />

                <div className="flex flex-wrap gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={rows.length >= MAX_VARIANTS}
                        onClick={() =>
                            setRows([
                                ...rows,
                                {
                                    id: null,
                                    name: '',
                                    name_en: '',
                                    name_fr: '',
                                    stock_quantity: '0',
                                    amount: '',
                                    sku: '',
                                },
                            ])
                        }
                    >
                        <Plus className="size-4" />
                        {t('Add option')}
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? (
                            <Loader2 className="size-4 animate-spin" />
                        ) : (
                            <Save className="size-4" />
                        )}
                        {t('Save options')}
                    </Button>
                </div>
            </form>
        </AdminPanel>
    );
}
