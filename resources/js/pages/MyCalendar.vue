<script setup lang="ts">
// My Calendar (spec #898): one Member's Sign-ups across every Group and the Invitations they
// accepted, a month at a time, as an Agenda (a list by day). Read-only: each entry is a link to
// its Shift's Schedule or its Invitation's page. Entries arrive start-ordered from
// MyCalendarController; days are grouped on the org wall clock by the same pure module the Group
// Schedule's Agenda uses, and split at `opensOn` the same way (#697).
// The month shown is `?month=YYYYMM` (#1045): previous, next and Today are Inertia links, with no
// earliest or latest month. The Group filter is `?filter=` (#1048), applied on the server; every
// link this page makes goes through `calendarHref`, so month steps keep the filter.
// An Agenda / Calendar toggle (#1047) switches to a month grid of the same entries; the choice is
// remembered in the browser under its own key (not the URL), and the first paint is always the
// Agenda. Switching views is no visit, so the filter stays set.
import CalendarEntryCard, { type CalendarEntry } from '@/components/my-calendar/CalendarEntryCard.vue';
import MyCalendarMonth from '@/components/my-calendar/MyCalendarMonth.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectSeparator, SelectTrigger, SelectValue } from '@/components/ui/select';
import ViewToggle from '@/components/ViewToggle.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { groupShiftsByDay, splitAtDay } from '@/scheduling/agenda';
import { MY_CALENDAR_VIEW_KEY, useRememberedView } from '@/scheduling/viewPreference';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { PhCaretLeft, PhCaretRight } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    month: { year: number; month: number };
    today: string;
    opensOn: string;
    entries: CalendarEntry[];
    scheduleLinks: { name: string; href: string }[];
    filter: string;
    filterGroups: { slug: string; name: string }[];
}>();

const page = usePage<SharedData>();

const title = computed(() => trans('nav.personal.calendar'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: title.value, href: route('calendar') }]);

// The month's name, e.g. "September 2026". A plain calendar month, so read as a local date.
const monthLabel = computed(() =>
    new Intl.DateTimeFormat(page.props.locale, { month: 'long', year: 'numeric' }).format(new Date(props.month.year, props.month.month - 1, 1)),
);

// Every My Calendar URL this page links to: a month (`YYYYMM`, none for the current one) and the
// filter, carried by default so stepping months keeps it. "all" stays off the URL.
const calendarHref = ({ month, filter = props.filter }: { month?: string; filter?: string }) =>
    route('calendar', { ...(month ? { month } : {}), ...(filter !== 'all' ? { filter } : {}) });

const shownMonth = computed(() => `${props.month.year}${String(props.month.month).padStart(2, '0')}`);

// A month `offset` months from the one shown, as its URL. Date rolls the year over.
const monthHref = (offset: number) => {
    const month = new Date(props.month.year, props.month.month - 1 + offset, 1);
    return calendarHref({ month: `${month.getFullYear()}${String(month.getMonth() + 1).padStart(2, '0')}` });
};
const todayHref = computed(() => calendarHref({}));
const previousHref = computed(() => monthHref(-1));
const nextHref = computed(() => monthHref(1));
// The Group filter: a visit to the same month with the new choice.
const filterModel = computed({
    get: () => props.filter,
    set: (filter: string) => router.get(calendarHref({ month: shownMonth.value, filter }), {}, { preserveScroll: true }),
});
// What a filtered page says it shows.
const filterName = computed(() =>
    props.filter === 'invitations' ? trans('my_calendar.filter_invitations') : props.filterGroups.find((group) => group.slug === props.filter)?.name,
);
const clearFilterHref = computed(() => calendarHref({ month: shownMonth.value, filter: 'all' }));

const isCurrentMonth = computed(() => props.today.startsWith(`${props.month.year}-${String(props.month.month).padStart(2, '0')}`));

// A day heading, as the Group Schedule's Agenda spells it. Parsed as local midnight so a UTC
// shift never lands it on the day before.
const formatDay = (date: string) =>
    new Intl.DateTimeFormat(page.props.locale, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date(`${date}T00:00:00`));

const days = computed(() => groupShiftsByDay(props.entries, page.props.timezone));
const split = computed(() => splitAtDay(days.value, props.opensOn));
const showEarlier = ref(false);
const shownDays = computed(() => (showEarlier.value ? days.value : split.value.later));

// Agenda or Calendar, remembered apart from the Group Schedule's choice. A month step remounts
// the page, which reads the choice back, so the view survives stepping.
const view = useRememberedView(MY_CALENDAR_VIEW_KEY);
// The empty line: in the Agenda when no day is shown, in the Calendar when the month is empty.
const showEmpty = computed(() => (view.value === 'agenda' ? shownDays.value.length === 0 : props.entries.length === 0));
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-6 p-4 sm:p-6">
            <header class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h1 class="text-rom-ink text-lg font-semibold">{{ title }}</h1>
                    <ViewToggle v-model="view" />
                </div>
                <!-- Month stepper: each step is a visit that keeps the scroll position. -->
                <nav class="flex items-center gap-1" :aria-label="trans('my_calendar.months_label')">
                    <Button variant="ghost" size="icon" as-child>
                        <Link :href="previousHref" preserve-scroll :aria-label="trans('my_calendar.previous')">
                            <PhCaretLeft />
                        </Link>
                    </Button>
                    <p class="text-rom-ink min-w-0 flex-1 text-center text-base font-medium capitalize sm:flex-none sm:px-2">
                        {{ monthLabel }}
                    </p>
                    <Button variant="ghost" size="icon" as-child>
                        <Link :href="nextHref" preserve-scroll :aria-label="trans('my_calendar.next')">
                            <PhCaretRight />
                        </Link>
                    </Button>
                    <Button variant="outline" class="ml-1" as-child>
                        <Link :href="todayHref" preserve-scroll :aria-current="isCurrentMonth ? 'date' : undefined">
                            {{ trans('my_calendar.today') }}
                        </Link>
                    </Button>
                </nav>
                <div class="grid gap-2 sm:max-w-56">
                    <Label for="my-calendar-filter">{{ trans('my_calendar.filter_label') }}</Label>
                    <Select v-model="filterModel">
                        <SelectTrigger id="my-calendar-filter">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{{ trans('my_calendar.filter_all') }}</SelectItem>
                            <SelectItem value="invitations">{{ trans('my_calendar.filter_invitations') }}</SelectItem>
                            <template v-if="filterGroups.length > 0">
                                <SelectSeparator />
                                <SelectItem v-for="group in filterGroups" :key="group.slug" :value="group.slug">{{ group.name }}</SelectItem>
                            </template>
                        </SelectContent>
                    </Select>
                </div>
                <!-- A filtered page says so, so it never passes for the whole calendar. -->
                <p v-if="filter !== 'all'" class="text-sm">
                    {{ trans('my_calendar.filtered', { name: filterName ?? '' }) }}
                    <Link
                        :href="clearFilterHref"
                        preserve-scroll
                        class="text-rom-slate hover:text-rom-slate-700 font-semibold underline underline-offset-2"
                        >{{ trans('my_calendar.clear_filter') }}</Link
                    >
                </p>
            </header>

            <section v-if="view === 'agenda'" class="flex flex-col gap-4" :aria-label="trans('my_calendar.agenda_label')">
                <Button v-if="!showEarlier && split.earlier.length" type="button" variant="link" class="self-start px-0" @click="showEarlier = true">
                    {{ trans('my_calendar.show_earlier') }}
                </Button>

                <div v-for="day in shownDays" :key="day.date" class="flex flex-col gap-2">
                    <h2 class="text-muted-foreground text-sm font-medium tracking-wide uppercase">{{ formatDay(day.date) }}</h2>
                    <CalendarEntryCard v-for="entry in day.shifts" :key="`${entry.kind}-${entry.id}`" :entry="entry" />
                </div>
            </section>

            <MyCalendarMonth v-else :days="days" :month="month" :today="today" />

            <!-- A plain line, so an empty month never reads as a broken page. With nothing ahead
                 at all, it points at the Member's own Groups' Schedules. -->
            <div v-if="showEmpty" class="flex flex-col gap-2">
                <p class="text-muted-foreground">{{ trans(entries.length === 0 ? 'my_calendar.empty' : 'my_calendar.nothing_more') }}</p>
                <p v-if="scheduleLinks.length > 0" class="text-sm">
                    {{ trans('my_calendar.find') }}
                    <template v-for="(link, index) in scheduleLinks" :key="link.href">
                        <template v-if="index > 0">, </template>
                        <Link :href="link.href" class="text-rom-slate hover:text-rom-slate-700 font-semibold underline underline-offset-2">{{
                            link.name
                        }}</Link>
                    </template>
                </p>
            </div>
        </div>
    </AppLayout>
</template>
