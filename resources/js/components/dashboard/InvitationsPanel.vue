<script setup lang="ts">
// Dashboard panel 1 (PRD #814): Invitations waiting for the Member's reply. The list and its
// body arrive with #1025; until then the panel shows its empty line.
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import { trans } from 'laravel-vue-i18n';

export type DashboardInvitation = Record<string, unknown>;

defineProps<{
    invitations: DashboardInvitation[];
}>();
</script>

<template>
    <DashboardPanel
        :heading="trans('dashboard.invitations.heading')"
        :empty="trans('dashboard.invitations.empty')"
        :is-empty="invitations.length === 0"
    />
</template>
