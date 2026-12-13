/** One return made for an order line, as the order page lists it. */
export type OrderItemReturn = {
    return_id: number | null;
    number: string | null;
    status_key: string | null;
    status: string | null;
    quantity: number;
    amount: string;
    edition_number: string | null;
    bundle_child_name?: string | null;
    requested_at: string | null;
    /** True once the refund went through and the item went back into stock. */
    back_in_stock: boolean;
};

/** Frozen children of a Set line (total units for the ordered quantity). */
export type OrderBundleContent = {
    name: string;
    quantity: number;
    sku?: string | null;
};

/** Selectable set child for a return request. */
export type OrderBundleChild = {
    key: string;
    name: string;
    quantity_per_set: number;
    returnable_quantity: number;
};

/** One line of an order: what was bought and what has become of it. */
export type OrderItemLine = {
    id: number;
    name: string;
    qty: number;
    unit_price: string;
    /** Unit price × quantity. */
    price: string;
    /** Plain decimal ("249.00"), for sums on the page. */
    unit_amount: string;
    edition_number: string | null;
    /** Optional catalog SKU frozen on the line. */
    sku?: string | null;
    /** The VAT inside this line; null on orders placed before VAT was recorded. */
    vat_amount: string | null;
    vat_rate: string | null;
    /** Set composition from the order-line snapshot; empty for non-sets. */
    bundle_contents?: OrderBundleContent[];
    /** Set children with remaining returnable qty for the picker. */
    bundle_children?: OrderBundleChild[];
    returnable_quantity: number;
    returns: OrderItemReturn[];
};
