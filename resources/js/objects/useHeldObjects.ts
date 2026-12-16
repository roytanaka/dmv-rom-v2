// The Objects already held at the time a dialog would reserve them for (#1061, ADR-0039 §7), asked
// of the server whenever the dialog's time changes, so the Object picker can show each as "Taken
// at" before save. `params` returns the time to ask about (an existing Shift, or a written start,
// length and kind), or null while the dialog is closed or has no time yet; the list is then empty.
// Only the latest answer lands, so a slow reply to an earlier time never overwrites a newer one.
// The server's clash check on save stays the rule.
import type { HeldObject } from '@/types';
import { ref, watch, type Ref } from 'vue';

export type HeldObjectsParams = Record<string, string | number>;

export function useHeldObjects(groupSlug: () => string, params: () => HeldObjectsParams | null): Ref<HeldObject[]> {
    const held = ref<HeldObject[]>([]);
    let latest = 0;

    watch(
        () => JSON.stringify(params()),
        async () => {
            const query = params();
            const request = ++latest;
            held.value = [];

            if (query === null) {
                return;
            }

            const search = new URLSearchParams(Object.entries(query).map(([key, value]) => [key, String(value)]));
            const response = await fetch(`${route('groups.objects.held', { group: groupSlug() })}?${search.toString()}`, {
                headers: { Accept: 'application/json' },
            }).catch(() => null);

            if (request !== latest || response === null || !response.ok) {
                return;
            }

            const data = (await response.json()) as { held: HeldObject[] };

            if (request === latest) {
                held.value = data.held;
            }
        },
        { immediate: true },
    );

    return held;
}
