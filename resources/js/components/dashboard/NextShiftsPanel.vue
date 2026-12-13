<script setup lang="ts">
// Dashboard panel 2 (PRD #814, #1026): the Member's next 3 Sign-ups across every Group, soonest
// first, each linking to its Schedule. With none, the empty line links to the Schedule section of
// each of the Member's Groups that runs scheduling (`scheduleLinks`), or stands alone.
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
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
const timeRange = (shift: DashboardShift) =>
    trans('dashboard.shifts.time_range', { start: formatTime(shift.starts_at), end: formatTime(shift.ends_at) });
</script>

<template>
    <DashboardPanel
        :heading="trans('dashboard.shifts.heading')"
        :empty="trans('dashboard.shifts.empty')"
        :is-empty="shifts.length === 0 && scheduleLinks.length === 0"
    >
        <ul v-if="shifts.length > 0" class="flex flex-col gap-2">
            <li v-for="shift in shifts" :key="shift.starts_at + shift.href">
                <Link :href="shift.href" class="hover:bg-muted block rounded-md border p-3 text-sm">
                    <span class="block font-medium">{{ formatShiftDate(shift.starts_at, page.props.locale, timeZone) }}</span>
                    <span class="block">{{ timeRange(shift) }}</span>
                    <span class="text-muted-foreground block">
                        {{ shift.group }}<template v-if="shift.kind"> · {{ shift.kind }}</template>
                    </span>
                </Link>
            </li>
        </ul>
        <div v-else class="text-muted-foreground flex flex-col gap-1 text-sm">
            <p>{{ trans('dashboard.shifts.empty') }}</p>
            <p>
                {{ trans('dashboard.shifts.find') }}
                <template v-for="(link, index) in scheduleLinks" :key="link.href">
                    <template v-if="index > 0">, </template>
                    <Link :href="link.href" class="text-foreground underline">{{ link.name }}</Link>
                </template>
            </p>
        </div>
    </DashboardPanel>
</template>
