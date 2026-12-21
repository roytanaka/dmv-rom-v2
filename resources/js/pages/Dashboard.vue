<script setup lang="ts">
import InvitationsPanel, { type DashboardInvitation } from '@/components/dashboard/InvitationsPanel.vue';
import MyGroupsPanel from '@/components/dashboard/MyGroupsPanel.vue';
import NextShiftsPanel, { type DashboardShift } from '@/components/dashboard/NextShiftsPanel.vue';
import { type ScheduleLink } from '@/components/ScheduleLinksLine.vue';
import RenewalCard, { type DashboardRenewalCard } from '@/components/dashboard/RenewalCard.vue';
import RecentNewsPanel, { type DashboardPost } from '@/components/dashboard/RecentNewsPanel.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

// The Dashboard (PRD #814): the Renewal card while the Member must renew, then four fixed panels, the same for every Member, in this order —
// My next Shifts, Invitations, Recent News, My Groups. Each panel is its own component and
// takes one list prop from DashboardController; My Groups reads the shared `rail` prop.
defineProps<{
    renewalCard: DashboardRenewalCard | null;
    invitations: DashboardInvitation[];
    nextShifts: DashboardShift[];
    shiftScheduleLinks: ScheduleLink[];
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
        <!-- Each panel is a framed card on a quiet ground. One column on phones; on wide screens
             My next Shifts spans the top, Invitations and Recent News sit side by side under it,
             and My Groups spans the bottom. DOM order is the panel order, so the reading order
             never changes. -->
        <div class="bg-muted flex-1">
            <div class="mx-auto grid max-w-6xl grid-cols-1 content-start gap-6 p-4 sm:p-6 lg:grid-cols-2">
                <RenewalCard v-if="renewalCard" :card="renewalCard" class="lg:col-span-2" />
                <NextShiftsPanel :shifts="nextShifts" :schedule-links="shiftScheduleLinks" class="lg:col-span-2" />
                <InvitationsPanel :invitations="invitations" />
                <RecentNewsPanel :posts="recentPosts" />
                <MyGroupsPanel class="lg:col-span-2" />
            </div>
        </div>
    </AppLayout>
</template>
