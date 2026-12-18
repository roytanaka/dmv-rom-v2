<script setup lang="ts">
// The My Hours destination (#409, PRD #406, ADR-0022 §8) — a Member's own hours, gathered
// from every Group they have hours in, broken out by month across a fiscal year with a
// year-to-date total. This is the surface that answers the renewal question ("how many
// hours have I put in this year?"), and it lives outside any Group.
//
// It shows the viewer their own hours and nobody else's (§4). The fiscal year runs 1 April
// to 31 March and is named for the year it ends in; the picker navigates to a past year via
// the `?fy=` query param. Scheduled hours read zero until recalculation ships — honest, not
// broken. All chrome is translated (ADR-0004); Group names render as-authored.
import MemberHoursMatrix from '@/components/MemberHoursMatrix.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem, type MemberHours } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { PhArrowRight } from '@phosphor-icons/vue';
import { computed } from 'vue';

defineProps<MemberHours>();

// `computed` so the title survives a full-page locale switch — messages load async, so a
// `trans()` snapshot taken at setup would capture the raw key.
const title = computed(() => trans('nav.personal.hours'));

const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: title.value, href: route('hours') }]);
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <header class="flex flex-col gap-1">
                <!-- The heading names the fiscal year, because the picker below is the only
                     other place it appears and the picker does not print. A filed printout
                     has to say which year it covers. -->
                <h1 class="text-rom-ink text-lg font-semibold">{{ title }} — {{ trans('hours.mine.fiscal_year', { year: String(fiscalYear) }) }}</h1>
                <p class="text-muted-foreground text-sm">{{ trans('hours.mine.lead') }}</p>
            </header>

            <!-- Fiscal-year picker — one link per pickable year, the year in view marked.
                 `print:hidden` because the marked year reads as unmarked on paper: the
                 selected chip is a dark fill the browser drops when printing, which leaves
                 white text on white and makes an unselected year look like the chosen one. -->
            <nav class="flex flex-wrap items-center gap-2 print:hidden" :aria-label="trans('hours.mine.pick_year')">
                <span class="text-muted-foreground text-xs font-semibold tracking-wide uppercase">{{ trans('hours.mine.pick_year') }}</span>
                <Link
                    v-for="year in fiscalYears"
                    :key="year"
                    :href="route('hours', { fy: year })"
                    :aria-current="year === fiscalYear ? 'page' : undefined"
                    class="rounded-md px-3 py-1 text-sm font-medium"
                    :class="year === fiscalYear ? 'bg-rom-ink text-white' : 'text-rom-ink hover:bg-muted border-border border'"
                >
                    {{ trans('hours.mine.fiscal_year', { year: String(year) }) }}
                </Link>
            </nav>

            <!-- Every Member reaches Summary Visitor Interactions from here (#451, ADR-0023 §6):
                 the report is open to all, so it hangs off My Hours rather than only the officer
                 report nav an ordinary Member never sees. -->
            <Link
                :href="route('hours.visitor-summary')"
                class="text-rom-ink hover:bg-muted border-border inline-flex w-fit items-center gap-2 rounded-md border px-3 py-2 text-sm font-medium"
            >
                {{ trans('hours.mine.visitor_summary') }}
                <PhArrowRight class="h-4 w-4" />
            </Link>

            <MemberHoursMatrix :months="months" :groups="groups">
                <template #empty>
                    <p class="text-rom-ink font-medium">{{ trans('hours.mine.empty.heading') }}</p>
                    <p class="text-muted-foreground max-w-md text-sm">{{ trans('hours.mine.empty.body') }}</p>
                </template>
            </MemberHoursMatrix>
        </div>
    </AppLayout>
</template>
