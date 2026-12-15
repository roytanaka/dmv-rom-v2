/**
 * The reader's Agenda / Calendar choice (#360, ADR-0021 §7), remembered client-side only: no
 * member column, no route, no server state. Shared by the Group Schedule and My Calendar
 * (#1047), each under its own key so a choice on one never changes the other.
 *
 * The ref starts on the Agenda and is hydrated from localStorage on mount, so SSR and the
 * first paint are always the Agenda. `localStorage` is touched only inside `onMounted` /
 * `watch`, which never run during SSR.
 */
import { onMounted, ref, watch, type Ref } from 'vue';

export type CalendarView = 'agenda' | 'calendar';

export const SCHEDULE_VIEW_KEY = 'dmv.scheduling.view';
export const MY_CALENDAR_VIEW_KEY = 'dmv.my_calendar.view';

/** A stored value read back as a view, or null when nothing (or something unknown) is saved. */
export function readView(saved: string | null): CalendarView | null {
    return saved === 'agenda' || saved === 'calendar' ? saved : null;
}

/** The view ref, remembered under `key`. Call from a component's setup. */
export function useRememberedView(key: string): Ref<CalendarView> {
    const view = ref<CalendarView>('agenda');

    onMounted(() => {
        view.value = readView(localStorage.getItem(key)) ?? view.value;
    });

    watch(view, (value) => localStorage.setItem(key, value));

    return view;
}
