<script setup lang="ts">
// Dashboard panel 2 (PRD #814, #1027): Invitations waiting for the Member's reply, soonest
// first. Each entry names the occasion, its date and times, and its Host (an Invitation
// belongs to a Host, not a Group: ADR-0034), and links to the Invitation's page.
// Accept and Decline reply in place (#1028) through the Invitation Reply endpoint with
// `from: 'dashboard'`, so the Guest stays here and the entry drops off. An Invitation with
// Options needs a choice, so its Accept opens the Invitation's page instead.
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { type Answer } from '@/invitations/reply';
import { formatDateOnly } from '@/lib/dates';
import { type SharedData } from '@/types';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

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

// One form for the panel; `replyingTo` says which entry a refusal (the Invitation is full)
// belongs under.
const replyingTo = ref<number | null>(null);
const form = useForm<{ reply: Answer; from: 'dashboard' }>({ reply: 'accepted', from: 'dashboard' });

const reply = (invitation: DashboardInvitation, answer: Answer) => {
    replyingTo.value = invitation.id;
    form.reply = answer;
    form.put(route('invitations.reply', { invitation: invitation.id }), { preserveScroll: true });
};
</script>

<template>
    <DashboardPanel
        :heading="trans('dashboard.invitations.heading')"
        :empty="trans('dashboard.invitations.empty')"
        :is-empty="invitations.length === 0"
        :count="invitations.length"
    >
        <ul class="divide-y">
            <li v-for="invitation in invitations" :key="invitation.id" class="flex flex-col gap-1 px-4 py-5 sm:px-6">
                <TextLink :href="route('invitations.show', { invitation: invitation.id })" class="text-lg font-semibold">{{
                    invitation.name
                }}</TextLink>
                <p>{{ formatDate(invitation.date) }} · {{ invitation.start_time }}–{{ invitation.end_time }}</p>
                <p class="text-muted-foreground text-sm">{{ trans('dashboard.invitations.host', { name: invitation.host }) }}</p>
                <div class="mt-3 flex flex-wrap gap-3">
                    <Button v-if="invitation.has_options" as-child>
                        <Link :href="route('invitations.show', { invitation: invitation.id })">{{ trans('invitations.reply.accept') }}</Link>
                    </Button>
                    <Button v-else :disabled="form.processing" @click="reply(invitation, 'accepted')">
                        {{ trans('invitations.reply.accept') }}
                    </Button>
                    <Button variant="outline" :disabled="form.processing" @click="reply(invitation, 'declined')">
                        {{ trans('invitations.reply.decline') }}
                    </Button>
                </div>
                <InputError v-if="replyingTo === invitation.id" :message="form.errors.reply" class="mt-2" />
            </li>
        </ul>
        <template #footer>
            <TextLink :href="route('invitations')" class="text-sm font-semibold">{{ trans('dashboard.invitations.all') }}</TextLink>
        </template>
    </DashboardPanel>
</template>
