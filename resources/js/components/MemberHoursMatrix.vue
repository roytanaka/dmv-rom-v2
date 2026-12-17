<script setup lang="ts">
// One Member's Hours record matrix for a fiscal year (#409, #1149, ADR-0022 §8): a card per
// Group they have hours in, each listing April to March with scheduled, extra and total apart
// and a year-to-date row. My Hours mounts it for the viewer; the Member record mounts it for
// the Member on file (#1147). The payload comes from `App\Support\MemberHoursMatrix`.
//
// A Member with no hours in the year gets one plain card; the caller supplies its wording in
// the `empty` slot, since "you" on My Hours is "this Member" on the record.
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table } from '@/components/ui/table';
import { type MyHoursGroupRow, type MyHoursMonthColumn, type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { PhClock } from '@phosphor-icons/vue';

defineProps<{
    months: MyHoursMonthColumn[];
    groups: MyHoursGroupRow[];
}>();

const page = usePage<SharedData>();

// The month name is a calendar month, not an instant: `month` is a first-of-month ISO date,
// so format it in UTC to name the month it is, never sliding a day into the one before.
const formatMonth = (iso: string) =>
    new Intl.DateTimeFormat(page.props.locale, { month: 'short', year: '2-digit', timeZone: 'UTC' }).format(new Date(iso));
</script>

<template>
    <!-- One card per Group the Member has hours in this fiscal year. -->
    <Card v-for="group in groups" :key="group.id">
        <CardHeader>
            <CardTitle class="text-base">{{ group.name }}</CardTitle>
        </CardHeader>
        <CardContent>
            <Table pin-first-column class="border-t-0">
                <thead>
                    <tr class="text-muted-foreground border-border border-b text-left text-xs tracking-wide uppercase">
                        <th class="py-2 pr-4 font-semibold">{{ trans('hours.mine.column.month') }}</th>
                        <th class="py-2 pr-4 text-right font-semibold">{{ trans('hours.mine.column.scheduled') }}</th>
                        <th class="py-2 pr-4 text-right font-semibold">{{ trans('hours.mine.column.extra') }}</th>
                        <th class="py-2 text-right font-semibold">{{ trans('hours.mine.column.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(cell, index) in group.months" :key="cell.year_month" class="border-border/60 border-b">
                        <td class="text-rom-ink py-1.5 pr-4 font-medium">{{ formatMonth(months[index].month) }}</td>
                        <td class="py-1.5 pr-4 text-right tabular-nums">{{ cell.scheduled_hours }}</td>
                        <td class="py-1.5 pr-4 text-right tabular-nums">{{ cell.extra_hours }}</td>
                        <td class="text-rom-ink py-1.5 text-right font-semibold tabular-nums">{{ cell.total_hours }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="text-rom-ink border-border border-t-2 font-semibold">
                        <td class="py-2 pr-4 text-sm tracking-wide uppercase">{{ trans('hours.mine.ytd') }}</td>
                        <td class="py-2 pr-4 text-right tabular-nums">{{ group.ytd.scheduled_hours }}</td>
                        <td class="py-2 pr-4 text-right tabular-nums">{{ group.ytd.extra_hours }}</td>
                        <td class="py-2 text-right tabular-nums">{{ group.ytd.total_hours }}</td>
                    </tr>
                </tfoot>
            </Table>
        </CardContent>
    </Card>

    <!-- No hours in this fiscal year — plain, so it is never mistaken for a broken page. -->
    <Card v-if="!groups.length">
        <CardContent class="flex flex-col items-center gap-2 py-16 text-center">
            <PhClock class="text-muted-foreground h-6 w-6" />
            <slot name="empty" />
        </CardContent>
    </Card>
</template>
