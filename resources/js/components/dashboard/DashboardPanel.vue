<script setup lang="ts">
// One Dashboard panel (PRD #814): its heading, then either its body (default slot) or its one
// translated empty line. Every panel always renders, so the page keeps the same shape.
// The `footer` slot (a "see more" link) renders either way, under the body or the empty line.
defineProps<{
    heading: string;
    empty: string;
    isEmpty: boolean;
}>();
</script>

<template>
    <section class="flex flex-col gap-3">
        <h2 class="text-rom-ink text-sm font-semibold tracking-wide uppercase">{{ heading }}</h2>
        <p v-if="isEmpty" class="text-muted-foreground text-sm">{{ empty }}</p>
        <slot v-else />
        <slot name="footer" />
    </section>
</template>
