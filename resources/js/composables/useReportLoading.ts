// Shows that the next report is loading (#1254). A report's fiscal-year chips and its report tabs
// are Inertia links; the big DMV reports can take a few seconds, and Inertia's thin bar alone left
// testers thinking the click did nothing. Every report page shares this one state: the clicked
// chip shows a spinner (`isLoading`), and the table under it is dimmed and marked busy (`busy`)
// until the visit finishes, whether it succeeded, failed or was cancelled.
//
// The state is module-level on purpose: the chip that starts a visit (in a nav component) and the
// table that shows it (in the page) are different components, and only one visit runs at a time.
import { computed, ref } from 'vue';

const pendingHref = ref<string | null>(null);

const clear = () => {
    pendingHref.value = null;
};

export function useReportLoading() {
    return {
        // Whether a report visit is running.
        busy: computed(() => pendingHref.value !== null),
        // Whether the visit running is the one this link started.
        isLoading: (href: string) => pendingHref.value === href,
        // Inertia's visit events for a report link: bind them on the <Link>.
        visit: (href: string) => ({
            onStart: () => {
                pendingHref.value = href;
            },
            onFinish: clear,
            onError: clear,
            onCancel: clear,
        }),
    };
}
