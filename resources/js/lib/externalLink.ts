/**
 * Whether an address leaves the app (#1244): `http` or `https`, on another host than
 * `currentHost` (`window.location.host`). `route()` returns full addresses, so the scheme alone
 * says nothing. Relative addresses, anchors, `mailto:`, `tel:` and broken addresses do not leave.
 */
export function isExternalHref(href: string | null | undefined, currentHost: string): boolean {
    if (!href) return false;

    try {
        const url = new URL(href, `https://${currentHost}`);

        return ['http:', 'https:'].includes(url.protocol) && url.host !== currentHost;
    } catch {
        return false;
    }
}
