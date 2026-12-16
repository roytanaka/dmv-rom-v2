// The Objects tab's addresses (#1062, ADR-0039 §3): the view and the selected Object ride in the
// query string (`?view=favourites`, `?object=12`), so Back, refresh and a shared link all work.
// Each takes the page's current URL (Inertia's `page.url`) and keeps its path, already localised.

const split = (url: string): [string, URLSearchParams] => {
    const [path, query = ''] = url.split('?');
    return [path, new URLSearchParams(query)];
};

const join = (path: string, params: URLSearchParams): string => {
    const query = params.toString();
    return query ? `${path}?${query}` : path;
};

/** The Favourites view. The selected Object belongs to the Objects view, so it is dropped. */
export function favouritesViewHref(url: string): string {
    const [path] = split(url);
    return join(path, new URLSearchParams({ view: 'favourites' }));
}

/** The Objects view, keeping any selected Object. */
export function objectsViewHref(url: string): string {
    const [path, params] = split(url);
    params.delete('view');
    return join(path, params);
}

/** One Object, opened on the Objects view. */
export function objectHref(url: string, objectId: number): string {
    const [path] = split(url);
    return join(path, new URLSearchParams({ object: String(objectId) }));
}
