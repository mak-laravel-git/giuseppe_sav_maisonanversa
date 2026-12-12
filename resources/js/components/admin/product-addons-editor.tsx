import { useForm } from '@inertiajs/react';
import { Loader2, Plus, Save, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { AdminPanel } from '@/components/admin/admin-resource-shell';
import type { SimpleProductCandidate } from '@/components/admin/product-bundle-editor';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { wayfinderLocale } from '@/lib/wayfinder-defaults';
import products from '@/routes/admin/products';

export type AddonLinkRow = {
    addon_product_id: string;
};

const MAX_ADDONS = 10;

/**
 * Optional extras offered on this product page. Each points at a reusable Simple product.
 */
export function ProductAddonsEditor({
    productId,
    addons,
    candidates,
}: {
    productId: number;
    addons: AddonLinkRow[];
    candidates: SimpleProductCandidate[];
}) {
    const { t } = useTranslation();
    const form = useForm<{ addons: AddonLinkRow[] }>(
        products.addons.update({
            locale: wayfinderLocale(),
            product: productId,
        }),
        { addons },
    );

    const rows = form.data.addons;

    function setRows(next: AddonLinkRow[]): void {
        form.setData('addons', next);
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
            title={t('Add-ons')}
            description={t(
                'Optional extras the buyer may tick on this product page. The same simple product can be linked from many products. Prices are summed in the bag.',
            )}
        >
            <form onSubmit={submit} className="space-y-5">
                {rows.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t('No add-ons yet.')}
                    </p>
                ) : null}

                {rows.map((row, index) => (
                    <div
                        key={index}
                        className="grid gap-3 rounded-md border p-4 sm:grid-cols-[1fr_auto]"
                    >
                        <div className="grid gap-2">
                            <Label>{t('Add-on product')}</Label>
                            <select
                                className="border-input bg-background h-9 rounded-md border px-3 text-sm"
                                value={row.addon_product_id}
                                onChange={(event) =>
                                    setRows(
                                        rows.map((current, at) =>
                                            at === index
                                                ? {
                                                      addon_product_id:
                                                          event.target.value,
                                                  }
                                                : current,
                                        ),
                                    )
                                }
                            >
                                <option value="">{t('Choose a product')}</option>
                                {candidates.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                message={error(
                                    `addons.${index}.addon_product_id`,
                                )}
                            />
                        </div>
                        <div className="flex items-end">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={() =>
                                    setRows(
                                        rows.filter((_, at) => at !== index),
                                    )
                                }
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        </div>
                    </div>
                ))}

                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={rows.length >= MAX_ADDONS}
                        onClick={() =>
                            setRows([...rows, { addon_product_id: '' }])
                        }
                    >
                        <Plus className="size-4" />
                        {t('Add add-on')}
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? (
                            <Loader2 className="size-4 animate-spin" />
                        ) : (
                            <Save className="size-4" />
                        )}
                        {t('Save add-ons')}
                    </Button>
                </div>
                <InputError message={error('addons')} />
            </form>
        </AdminPanel>
    );
}
