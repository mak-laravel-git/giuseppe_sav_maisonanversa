/**
 * The shipping countries with their names in the visitor's language, sorted by
 * that name. The server's English name is the fallback.
 */
export function localizedCountries(
    countries: Record<string, string>,
    locale: string,
): [code: string, name: string][] {
    const names = new Intl.DisplayNames([locale], { type: 'region' });

    return Object.entries(countries)
        .map(([code, fallback]): [string, string] => [
            code,
            names.of(code) ?? fallback,
        ])
        .sort(([, a], [, b]) => a.localeCompare(b, locale));
}
