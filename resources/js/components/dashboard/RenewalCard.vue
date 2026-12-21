<script setup lang="ts">
// The Renewal card (#939 follow-up): the first thing on the Dashboard while the Member must act on
// the Renewal, so it isn't missed in the account menu. DashboardController sends it only to a
// Member who sees the Renew link, so it goes once Records types the paid-through year. Before the
// form is saved it asks the Member to renew; after, it says only the payment is left.
import { Button } from '@/components/ui/button';
import { useLocalizedHref } from '@/composables/useLocalizedHref';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

export interface DashboardRenewalCard {
    year: number;
    submitted: boolean;
    provisional: boolean;
}

const props = defineProps<{
    card: DashboardRenewalCard;
}>();

// Ziggy's route() isn't locale-aware; localizeHref maps segments per ADR-0008.
const localizeHref = useLocalizedHref();

const state = computed(() => (props.card.submitted ? 'submitted' : props.card.provisional ? 'provisional' : 'due'));
const period = computed(() => trans('renewal.period', { year: String(props.card.year), next: String(props.card.year + 1) }));
</script>

<template>
    <section
        class="bg-card text-card-foreground border-l-primary flex flex-col gap-4 border border-l-8 px-4 py-5 shadow-xs sm:flex-row sm:items-center sm:justify-between sm:px-6"
        aria-labelledby="renewal-card-heading"
    >
        <div class="flex flex-col gap-1">
            <h2 id="renewal-card-heading" class="text-rom-ink text-xl font-semibold tracking-normal">
                {{ trans(`dashboard.renewal.${state}.heading`, { year: String(card.year) }) }}
            </h2>
            <p>{{ trans(`dashboard.renewal.${state}.body`, { period }) }}</p>
        </div>
        <Button as-child size="lg" :variant="card.submitted ? 'outline' : 'default'" class="shrink-0">
            <Link :href="localizeHref('/renew')">{{ trans(`dashboard.renewal.${state}.action`) }}</Link>
        </Button>
    </section>
</template>
