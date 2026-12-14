<script setup lang="ts">
// One Dashboard panel (PRD #814): a framed card with its heading, then either its body (default
// slot) or its one translated empty line. Every panel always renders, so the page keeps the same
// shape. `count`, when given and above zero, shows beside the heading so a Member sees at a glance
// that something waits. The `footer` slot (a "see more" link) renders in the card's footer bar,
// under the body or the empty line, only when a panel passes one.
defineProps<{
    heading: string;
    empty: string;
    isEmpty: boolean;
    count?: number;
}>();
</script>

<template>
    <section class="bg-card text-card-foreground flex flex-col border shadow-xs">
        <header class="flex items-center justify-between gap-3 border-b px-4 py-4 sm:px-6">
            <h2 class="text-rom-ink text-xl font-semibold tracking-normal">{{ heading }}</h2>
            <span
                v-if="count"
                class="bg-primary text-primary-foreground flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-bold"
            >
                {{ count }}
            </span>
        </header>
        <p v-if="isEmpty" class="text-muted-foreground flex-1 px-4 py-5 text-base sm:px-6">{{ empty }}</p>
        <div v-else class="flex-1">
            <slot />
        </div>
        <footer v-if="$slots.footer" class="bg-muted/60 border-t px-4 py-3 sm:px-6">
            <slot name="footer" />
        </footer>
    </section>
</template>
