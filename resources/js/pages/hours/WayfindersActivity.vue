<script setup lang="ts">
// Wayfinders activity (#1152, spec #1147) — Legacy's Project Activity Report. For one month, each
// Member beside each Visitor Wayfinders Schedule they held a Sign-up on, whatever the Schedule's
// state. No hours: it says who took part in which event.
//
// An org report (ADR-0022 §4): the server gates it to the DMV officers, Records, or the
// super-tier. The month in view is the `?month=YYYY-MM` query param, last month by default; the
// picker runs from this month back to the earliest Wayfinders Sign-up. All chrome is translated
// (ADR-0004); member and Schedule names render as-authored.
import HoursReportActions from '@/components/HoursReportActions.vue';
import OrgHoursReportNav from '@/components/OrgHoursReportNav.vue';
import ReportBusy from '@/components/ReportBusy.vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { NativeSelect, type NativeSelectValue } from '@/components/ui/native-select';
import { Table } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMonth } from '@/lib/dates';
import { reportsCrumb } from '@/lib/orgReports';
import { type BreadcrumbItem, type DmvWayfindersActivity, type SharedData } from '@/types';
import { Head, router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = defineProps<DmvWayfindersActivity>();

const page = usePage<SharedData>();

const title = computed(() => trans('hours.dmv.wayfinders.title'));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [reportsCrumb(), { title: title.value, href: route('hours.wayfinders-activity') }]);

// `month` is a first-of-month ISO date, a calendar month rather than an instant.
const monthName = (iso: string) => formatMonth(iso, page.props.locale, 'long');

// Picking a month navigates by `?month=`, so the view is addressable.
const pick = (value: NativeSelectValue) => router.get(route('hours.wayfinders-activity', { month: String(value) }));

const csvHref = computed(() => route('hours.wayfinders-activity.csv', { month: props.month.value }));
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <header class="flex flex-col gap-1">
                <h1 class="text-rom-ink text-lg font-semibold">{{ title }}</h1>
                <p class="text-muted-foreground text-sm">{{ trans('hours.dmv.wayfinders.lead') }}</p>
            </header>

            <OrgHoursReportNav active="wayfinders" />

            <HoursReportActions :csv-href="csvHref" />

            <div class="flex flex-wrap items-center gap-2 print:hidden">
                <label for="month-pick" class="text-muted-foreground text-sm font-semibold tracking-wide uppercase">
                    {{ trans('hours.dmv.wayfinders.pick_month') }}
                </label>
                <NativeSelect id="month-pick" class="w-auto" :model-value="month.value" @update:model-value="pick">
                    <option v-for="option in months" :key="option.value" :value="option.value">{{ monthName(option.month) }}</option>
                </NativeSelect>
            </div>

            <ReportBusy>
                <Card>
                    <!-- Names the month in view: the picker does not print. -->
                    <CardHeader>
                        <CardTitle class="text-base">{{ monthName(month.month) }}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table pin-first-column class="border-t-0">
                            <thead>
                                <tr class="text-muted-foreground border-border border-b text-left text-xs tracking-wide uppercase">
                                    <th class="py-2 pr-4 font-semibold">{{ trans('hours.dmv.wayfinders.column.member') }}</th>
                                    <th class="py-2 font-semibold">{{ trans('hours.dmv.wayfinders.column.schedule') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(row, index) in rows" :key="index" class="border-border/60 border-b">
                                    <td class="text-rom-ink py-1.5 pr-4 font-medium">{{ row.member }}</td>
                                    <td class="py-1.5">{{ row.schedule }}</td>
                                </tr>
                                <tr v-if="!rows.length">
                                    <td colspan="2" class="text-muted-foreground py-8 text-center">{{ trans('hours.dmv.wayfinders.empty') }}</td>
                                </tr>
                            </tbody>
                        </Table>
                    </CardContent>
                </Card>
            </ReportBusy>
        </div>
    </AppLayout>
</template>
