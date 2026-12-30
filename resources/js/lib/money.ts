/**
 * An amount with its euro sign the way the reader's language writes it:
 * "€ 450,00" in Dutch and French, "€450.00" in English. Matches Money::display().
 */
export function formatMoney(amount: number | string, locale: string): string {
    const value =
        typeof amount === 'string' ? Number.parseFloat(amount) : amount;
    const english = locale.startsWith('en');
    const digits = new Intl.NumberFormat(english ? 'en-GB' : 'nl-BE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number.isFinite(value) ? value : 0);

    return english ? `€${digits}` : `€\u00A0${digits}`;
}
