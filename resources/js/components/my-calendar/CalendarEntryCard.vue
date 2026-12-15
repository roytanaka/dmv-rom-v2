<script setup lang="ts">
// One My Calendar entry (spec #898, #1044): a read-only card that is one link to where the entry
// can be changed (a Sign-up opens its Shift's Schedule, an Invitation its own page). No take,
// drop, Reply or Option controls. The Agenda lists these by day; the Calendar view's day sheet
// reuses them (#1047).
import { formatShiftDate } from '@/scheduling/agenda';
import { signUpDetails } from '@/scheduling/myCalendar';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

type EntryBase = {
    id: number;
    starts_at: string;
    ends_at: string;
    title: string;
    href: string;
    is_past: boolean;
};

/**
 * One entry as MyCalendarController sends it. Times are UTC instants read on the org wall clock.
 * `title` is the headline (a Sign-up's Group name, an Invitation's name); the names are content,
 * rendered as authored. An Invitation shows its Host, not a Group (ADR-0034).
 */
export type CalendarEntry =
    | (EntryBase & { kind: 'sign_up'; group: string; shift_kind: string | null; tour: string | null })
    | (EntryBase & { kind: 'invitation'; host: string; options: string[] });

const props = defineProps<{ entry: CalendarEntry }>();

const page = usePage<SharedData>();
const timeZone = page.props.timezone;
const formatTime = (iso: string) => new Intl.DateTimeFormat(page.props.locale, { timeStyle: 'short', timeZone }).format(new Date(iso));

const date = computed(() => formatShiftDate(props.entry.starts_at, page.props.locale, timeZone));
const timeRange = computed(() => trans('my_calendar.time_range', { start: formatTime(props.entry.starts_at), end: formatTime(props.entry.ends_at) }));
// The line under the times: a Sign-up's shift kind and Tour, or an Invitation's Host and the
// Options the Guest chose.
const details = computed(() =>
    props.entry.kind === 'sign_up'
        ? signUpDetails(props.entry.shift_kind, props.entry.tour)
        : [trans('my_calendar.host', { name: props.entry.host }), ...props.entry.options],
);
</script>

<template>
    <Link
        :href="entry.href"
        class="bg-card hover:bg-accent flex flex-col gap-0.5 border px-4 py-3 transition-colors"
        :class="entry.is_past ? 'text-muted-foreground' : 'text-card-foreground'"
    >
        <span class="text-sm font-medium" :class="entry.is_past ? '' : 'text-muted-foreground'">
            {{ date }}<template v-if="entry.is_past"> · {{ trans('my_calendar.past') }}</template>
        </span>
        <span class="font-semibold" :class="entry.is_past ? '' : 'text-rom-ink'">{{ entry.title }}</span>
        <span class="tabular-nums">{{ timeRange }}</span>
        <span v-if="details.length" class="text-muted-foreground text-sm">{{ details.join(' · ') }}</span>
    </Link>
</template>
