<script setup lang="ts">
// One fiscal-year chip or report tab on the hours reports (#1254). An Inertia link that shows the
// Button component's spinner (`PhCircleNotch`) while the report it opens is loading, so a click on
// a slow report gets an answer at once. The shared state is {@link useReportLoading}.
import { useReportLoading } from '@/composables/useReportLoading';
import { Link } from '@inertiajs/vue3';
import { PhCircleNotch } from '@phosphor-icons/vue';

defineProps<{
    href: string;
    // The chip or tab for the report in view.
    active?: boolean;
}>();

const { isLoading, visit } = useReportLoading();
</script>

<template>
    <Link
        :href="href"
        v-bind="visit(href)"
        :aria-current="active ? 'page' : undefined"
        class="inline-flex items-center gap-1.5 rounded-md px-3 py-1 text-sm font-medium"
        :class="active ? 'bg-rom-ink text-white' : 'text-rom-ink hover:bg-muted border-border border'"
    >
        <!-- The spinner is the documented `rounded-full` exception (round by nature). -->
        <PhCircleNotch v-if="isLoading(href)" class="size-4 animate-spin" aria-hidden="true" />
        <slot />
    </Link>
</template>
