// A dollar amount from the server (a decimal string) in Canadian dollars, written the locale's way.
export function formatMoney(amount: string, locale: string): string {
    return new Intl.NumberFormat(locale, { style: 'currency', currency: 'CAD' }).format(Number(amount));
}
