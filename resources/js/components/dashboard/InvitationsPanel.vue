<script setup lang="ts">
// Dashboard panel 1 (PRD #814, #1027): Invitations waiting for the Member's reply, soonest
// first. Each entry names the occasion, its date and times, and its Host (an Invitation
// belongs to a Host, not a Group: ADR-0034), and links to the Invitation's page. Read-only;
// Accept and Decline arrive with #1028, which reads `has_options`.
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import TextLink from '@/components/TextLink.vue';
import { formatDateOnly } from '@/lib/dates';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

export interface DashboardInvitation {
    id: number;
    name: string;
    date: string;
    start_time: string;
    end_time: string;
    host: string;
    has_options: boolean;
}

defineProps<{
    invitations: DashboardInvitation[];
}>();

const locale = computed(() => usePage<SharedData>().props.locale);
const formatDate = (date: string) => formatDateOnly(date, locale.value, 'long');
</script>

<template>
    <DashboardPanel
        :heading="trans('dashboard.invitations.heading')"
        :empty="trans('dashboard.invitations.empty')"
        :is-empty="invitations.length === 0"
    >
        <ul class="flex flex-col gap-3">
            <li v-for="invitation in invitations" :key="invitation.id" class="text-sm">
                <TextLink :href="route('invitations.show', { invitation: invitation.id })">{{ invitation.name }}</TextLink>
                <p class="text-muted-foreground">{{ formatDate(invitation.date) }} · {{ invitation.start_time }}–{{ invitation.end_time }}</p>
                <p class="text-muted-foreground">{{ trans('dashboard.invitations.host', { name: invitation.host }) }}</p>
            </li>
        </ul>
        <TextLink :href="route('invitations')" class="text-sm">{{ trans('dashboard.invitations.all') }}</TextLink>
    </DashboardPanel>
</template>
