<script setup lang="ts">
// Dashboard panel 3 (PRD #814): the newest Posts the Member can read. The list and its body
// arrive with #1027; until then the panel shows its empty line.
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import { trans } from 'laravel-vue-i18n';

export type DashboardPost = Record<string, unknown>;

defineProps<{
    posts: DashboardPost[];
}>();
</script>

<template>
    <DashboardPanel :heading="trans('dashboard.news.heading')" :empty="trans('dashboard.news.empty')" :is-empty="posts.length === 0" />
</template>
