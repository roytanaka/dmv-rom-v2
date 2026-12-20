<script setup lang="ts">
// My Calendar's month grid (#1047): the Calendar view of the one month the page was sent. The
// Group Schedule's Calendar pages within a Schedule's dates and renders full Shift cards with
// their controls, so My Calendar has its own grid. Both lay out the same pure `buildMonthGrid`
// over the Agenda's day groups, so a day reads the same in either view. A day with entries is a
// button into a day sheet listing the Agenda's own read-only cards. Stepping is the page's
// month controls, not this component.
import CalendarEntryCard, { type CalendarEntry } from '@/components/my-calendar/CalendarEntryCard.vue';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { buildMonthGrid, weekdayLabels, type DayGroup, type MonthCell } from '@/scheduling/agenda';
import { formatDayHeading } from '@/scheduling/myCalendar';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    days: DayGroup<CalendarEntry>[];
    month: { year: number; month: number };
    today: string;
    meetingsOption: boolean;
}>();

const page = usePage<SharedData>();

const grid = computed(() => buildMonthGrid(props.days, props.month.year, props.month.month));
const weekdays = computed(() => weekdayLabels(page.props.locale));

const dayNumber = (date: string) => Number(date.slice(8, 10));
const formatDay = (date: string) => formatDayHeading(date, page.props.locale);

// The opened day's cell; a blank or empty day never opens.
const openDay = ref<MonthCell<CalendarEntry> | null>(null);
const sheetOpen = computed({
    get: () => openDay.value !== null,
    set: (open: boolean) => {
        if (!open) openDay.value = null;
    },
});
</script>

<template>
    <section
        class="flex flex-col gap-2"
        :aria-label="trans(props.meetingsOption ? 'my_calendar.calendar_label_meetings' : 'my_calendar.calendar_label')"
    >
        <div class="grid grid-cols-7 gap-1">
            <div v-for="label in weekdays" :key="label" class="text-muted-foreground pb-1 text-center text-xs font-medium tracking-wide uppercase">
                {{ label }}
            </div>

            <template v-for="(week, w) in grid.weeks" :key="w">
                <template v-for="(cell, d) in week" :key="`${w}-${d}`">
                    <div v-if="!cell.date" class="min-h-16 rounded-md"></div>
                    <button
                        v-else-if="cell.shifts.length"
                        type="button"
                        class="hover:border-rom-ink/40 focus-visible:ring-ring flex min-h-16 flex-col gap-1 rounded-md border p-1.5 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none"
                        :class="{ 'bg-accent text-accent-foreground': cell.date === today }"
                        :aria-current="cell.date === today ? 'date' : undefined"
                        :aria-label="`${formatDay(cell.date)}, ${transChoice('my_calendar.entry_count', cell.shifts.length)}`"
                        @click="openDay = cell"
                    >
                        <span class="text-rom-ink text-sm font-medium tabular-nums">{{ dayNumber(cell.date) }}</span>
                        <!-- A phone cell is too narrow for "2 entries" at the 16px floor (ADR-0031 §3),
                             so below sm the chip shows the bare count. -->
                        <span class="bg-secondary text-secondary-foreground mt-auto self-start rounded-full px-1.5 py-0.5 text-sm">
                            <span class="tabular-nums sm:hidden">{{ cell.shifts.length }}</span>
                            <span class="hidden sm:inline">{{ transChoice('my_calendar.entry_count', cell.shifts.length) }}</span>
                        </span>
                    </button>
                    <div
                        v-else
                        class="min-h-16 rounded-md border border-transparent p-1.5"
                        :class="{ 'bg-accent text-accent-foreground': cell.date === today }"
                        :aria-current="cell.date === today ? 'date' : undefined"
                    >
                        <span class="text-muted-foreground text-sm tabular-nums">{{ dayNumber(cell.date) }}</span>
                    </div>
                </template>
            </template>
        </div>

        <!-- Day sheet: the day's Sign-ups and Invitations as the Agenda's own read-only cards. -->
        <Dialog v-model:open="sheetOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ openDay?.date ? formatDay(openDay.date) : '' }}</DialogTitle>
                </DialogHeader>
                <div v-if="openDay" class="flex flex-col gap-3">
                    <CalendarEntryCard v-for="entry in openDay.shifts" :key="`${entry.kind}-${entry.id}`" :entry="entry" />
                </div>
            </DialogContent>
        </Dialog>
    </section>
</template>
