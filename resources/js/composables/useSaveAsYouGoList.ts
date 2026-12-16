// A save-as-you-go settings list inside the Group Settings form (spec #1071): Shift kinds (#1077)
// and Booking types (#1076). Active items show; retired ones fold away. One dialog adds or edits an
// item, Retire / Reinstate acts at once, and Up / Down swaps an item with its nearest active
// neighbour. Every visit keeps the page's state (the form's unsaved switches) and its scroll.
import { moveAmongActive } from '@/lib/listOrder';
import { router } from '@inertiajs/vue3';
import { computed, ref, type Ref } from 'vue';

export const KEEP = { preserveScroll: true, preserveState: true } as const;

export function useSaveAsYouGoList<T extends { id: number; active: boolean }>(options: {
    items: () => T[];
    // Load the dialog's form: from the item for Edit, blank for Add (null). Errors are cleared first.
    form: { clearErrors: () => unknown };
    fill: (item: T | null) => void;
    updateUrl: (item: T) => string;
    reorderUrl: () => string;
}) {
    const active = computed(() => options.items().filter((item) => item.active));
    const retired = computed(() => options.items().filter((item) => !item.active));

    const editing = ref(null) as Ref<T | null>;
    const dialogOpen = ref(false);
    const open = (item: T | null) => {
        options.form.clearErrors();
        options.fill(item);
        editing.value = item;
        dialogOpen.value = true;
    };
    const close = () => (dialogOpen.value = false);

    // Retire (active → false) or reinstate (false → true) the item being edited.
    const setActive = (value: boolean) => {
        if (editing.value) {
            router.patch(options.updateUrl(editing.value), { active: value }, { ...KEEP, onSuccess: close });
        }
    };

    // Send the whole id list in its new order.
    const move = (id: number, delta: -1 | 1) => {
        const ids = moveAmongActive(options.items(), id, delta);
        if (ids) {
            router.patch(options.reorderUrl(), { ids }, KEEP);
        }
    };

    return { active, retired, editing, dialogOpen, openAdd: () => open(null), openEdit: (item: T) => open(item), close, setActive, move };
}
