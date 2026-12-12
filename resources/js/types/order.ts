/** One return made for an order line, as the order page lists it. */
export type OrderItemReturn = {
    return_id: number | null;
    number: string | null;
    status_key: string | null;
    status: string | null;
    quantity: number;
    amount: string;
    edition_number: string | null;
    requested_at: string | null;
    /** True once the refund went through and the item went back into stock. */
    back_in_stock: boolean;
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
    /** The VAT inside this line; null on orders placed before VAT was recorded. */
    vat_amount: string | null;
    vat_rate: string | null;
    returnable_quantity: number;
    returns: OrderItemReturn[];
};
