import { activeSectionHref } from '@/chrome/activeSection';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed, type ComputedRef } from 'vue';

interface RailRow {
    href?: string;
    children?: RailRow[];
}

const hrefsOf = (rows: RailRow[]): string[] => rows.flatMap((row) => [...(row.href === undefined ? [] : [row.href]), ...hrefsOf(row.children ?? [])]);

/**
 * The side nav row the current page belongs to (#1243): over every row the Member has, the longest
 * address the page is at or under. So a Group stays highlighted on its inner pages, and Emergency
 * information, whose address sits under Members, is highlighted alone. Null when no row matches.
 */
export function useActiveRailHref(): {
    activeHref: ComputedRef<string | null>;
    /** Whether the highlighted row is this one or beneath it. */
    holdsActive: (row: RailRow) => boolean;
    /** `page` on the row's own page, `true` on a page beneath it, nothing on every other row. */
    ariaCurrent: (href?: string) => 'page' | 'true' | undefined;
} {
    const page = usePage<SharedData>();

    const activeHref = computed(() => {
        const { myGroups, otherGroups, officer } = page.props.rail;

        return activeSectionHref(hrefsOf([myGroups, otherGroups, officer].flatMap((zone): RailRow[] => zone?.items ?? [])), page.url);
    });

    const holdsActive = (row: RailRow) => activeHref.value !== null && hrefsOf([row]).includes(activeHref.value);

    const ariaCurrent = (href?: string) => {
        if (href === undefined || href !== activeHref.value) return undefined;

        return page.url.split(/[?#]/)[0] === href ? 'page' : 'true';
    };

    return { activeHref, holdsActive, ariaCurrent };
}
