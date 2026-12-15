<script setup lang="ts">
// Dashboard panel 1 (PRD #814, #1026): the Member's next 3 Sign-ups across every Group, soonest
// first, each linking to its Schedule. With none, DashboardPanel shows the empty line; under it the
// footer links to the Schedule section of each of the Member's Groups that runs scheduling
// (`scheduleLinks`), if there are any. The footer always links to My Calendar (#1044).
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import TextLink from '@/components/TextLink.vue';
import { formatShiftDate } from '@/scheduling/agenda';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

/** One upcoming Sign-up. Times are UTC instants; the Group and kind names are content. */
export type DashboardShift = {
    starts_at: string;
    ends_at: string;
    group: string;
    kind: string | null;
    href: string;
};

/** One of the Member's scheduling Groups, linked from the empty line. */
export type DashboardScheduleLink = {
    name: string;
    href: string;
};

defineProps<{
    shifts: DashboardShift[];
    scheduleLinks: DashboardScheduleLink[];
}>();

const page = usePage<SharedData>();

// Read on the org wall clock, as the Schedule's Agenda does, so the panel names the same day.
const timeZone = page.props.timezone;
const formatTime = (iso: string) => new Intl.DateTimeFormat(page.props.locale, { timeStyle: 'short', timeZone }).format(new Date(iso));
// The date block's month and day, on the same org wall clock.
const formatMonth = (iso: string) => new Intl.DateTimeFormat(page.props.locale, { month: 'short', timeZone }).format(new Date(iso));
const formatDay = (iso: string) => new Intl.DateTimeFormat(page.props.locale, { day: 'numeric', timeZone }).format(new Date(iso));
const timeRange = (shift: DashboardShift) =>
    trans('dashboard.shifts.time_range', { start: formatTime(shift.starts_at), end: formatTime(shift.ends_at) });
</script>

<template>
    <DashboardPanel :heading="trans('dashboard.shifts.heading')" :empty="trans('dashboard.shifts.empty')" :is-empty="shifts.length === 0">
        <!-- Full width on wide screens, so the three Shifts sit in a row; stacked on phones. -->
        <ul class="grid grid-cols-1 divide-y lg:grid-cols-3 lg:divide-x lg:divide-y-0">
            <li v-for="shift in shifts" :key="shift.starts_at + shift.href">
                <Link :href="shift.href" class="hover:bg-accent flex h-full items-start gap-4 px-4 py-4 transition-colors sm:px-6">
                    <span class="border-rom-ink flex size-16 shrink-0 flex-col items-center justify-center border leading-tight" aria-hidden="true">
                        <span class="text-xs font-bold tracking-wide uppercase">{{ formatMonth(shift.starts_at) }}</span>
                        <span class="text-2xl font-bold">{{ formatDay(shift.starts_at) }}</span>
                    </span>
                    <span class="flex min-w-0 flex-col">
                        <span class="font-semibold">{{ formatShiftDate(shift.starts_at, page.props.locale, timeZone) }}</span>
                        <span>{{ timeRange(shift) }}</span>
                        <span class="text-muted-foreground text-sm">
                            {{ shift.group }}<template v-if="shift.kind"> · {{ shift.kind }}</template>
                        </span>
                    </span>
                </Link>
            </li>
        </ul>
        <template #footer>
            <div class="flex flex-col gap-2">
                <p v-if="shifts.length === 0 && scheduleLinks.length > 0" class="text-sm">
                    {{ trans('dashboard.shifts.find') }}
                    <template v-for="(link, index) in scheduleLinks" :key="link.href">
                        <template v-if="index > 0">, </template>
                        <Link :href="link.href" class="text-rom-slate hover:text-rom-slate-700 font-semibold underline underline-offset-2">{{
                            link.name
                        }}</Link>
                    </template>
                </p>
                <TextLink :href="route('calendar')" class="self-start text-sm font-semibold">{{ trans('dashboard.shifts.see_all') }}</TextLink>
            </div>
        </template>
    </DashboardPanel>
</template>
