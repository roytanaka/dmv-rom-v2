<script setup lang="ts">
// Dashboard panel 2 (PRD #814): the Member's next Shifts. The list and its body arrive with
// #1026; until then the panel shows its empty line.
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import { trans } from 'laravel-vue-i18n';

export type DashboardShift = Record<string, unknown>;

defineProps<{
    shifts: DashboardShift[];
}>();
</script>

<template>
    <DashboardPanel :heading="trans('dashboard.shifts.heading')" :empty="trans('dashboard.shifts.empty')" :is-empty="shifts.length === 0" />
</template>
