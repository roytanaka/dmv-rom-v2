/**
 * A date-only value (`Y-m-d`, e.g. a Last vet date) in the page's language, medium style unless
 * asked otherwise. Read as UTC midnight and formatted in UTC, so the browser's time zone never
 * shifts it a day.
 */
export function formatDateOnly(iso: string, locale: string, style: 'medium' | 'long' = 'medium'): string {
    return new Intl.DateTimeFormat(locale, { dateStyle: style, timeZone: 'UTC' }).format(new Date(`${iso}T00:00:00Z`));
}

/**
 * A calendar month (a first-of-month `Y-m-d`) in the page's language: `short` reads "Apr 26",
 * `long` reads "April 2026". Formatted in UTC, so the month never slides a day into the one before.
 */
export function formatMonth(iso: string, locale: string, style: 'short' | 'long' = 'short'): string {
    const options: Intl.DateTimeFormatOptions = style === 'long' ? { month: 'long', year: 'numeric' } : { month: 'short', year: '2-digit' };

    return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(new Date(`${iso}T00:00:00Z`));
}
