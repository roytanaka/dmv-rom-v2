<script setup lang="ts">
import InvitationsPanel, { type DashboardInvitation } from '@/components/dashboard/InvitationsPanel.vue';
import MyGroupsPanel from '@/components/dashboard/MyGroupsPanel.vue';
import NextShiftsPanel, { type DashboardScheduleLink, type DashboardShift } from '@/components/dashboard/NextShiftsPanel.vue';
import RecentNewsPanel, { type DashboardPost } from '@/components/dashboard/RecentNewsPanel.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

// The Dashboard (PRD #814): four fixed panels, the same for every Member, in this order —
// Invitations, My next Shifts, Recent News, My Groups. Each panel is its own component and
// takes one list prop from DashboardController; My Groups reads the shared `rail` prop.
defineProps<{
    invitations: DashboardInvitation[];
    nextShifts: DashboardShift[];
    shiftScheduleLinks: DashboardScheduleLink[];
    recentPosts: DashboardPost[];
}>();

// `computed` so the label survives a full-page locale switch — the messages load
// async, so a `trans()` snapshot taken at setup would capture the raw key.
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: trans('nav.dashboard'),
        href: '/dashboard',
    },
]);
</script>

<template>
    <Head :title="trans('nav.dashboard')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <!-- One column on phones; on wide screens Invitations and Shifts sit side by side.
             DOM order is the panel order, so the reading order never changes. -->
        <div class="grid flex-1 grid-cols-1 content-start gap-8 p-4 sm:p-6 lg:grid-cols-2">
            <InvitationsPanel :invitations="invitations" />
            <NextShiftsPanel :shifts="nextShifts" :schedule-links="shiftScheduleLinks" />
            <RecentNewsPanel :posts="recentPosts" class="lg:col-span-2" />
            <MyGroupsPanel class="lg:col-span-2" />
        </div>
    </AppLayout>
</template>
