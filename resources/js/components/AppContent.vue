<script setup lang="ts">
import { SidebarInset } from '@/components/ui/sidebar';

interface Props {
    class?: string;
}

defineProps<Props>();
</script>

<template>
    <!-- text-foreground: the sidebar wrapper paints everything text-sidebar-foreground
         (near-white for the charcoal rail); the content pane opts back into ink text.
         min-w-0: let this flex item shrink below its content's intrinsic width so the
         top bar's section scroll-strip scrolls internally instead of widening the page.
         min-h-0: the top bar now lives above this row, so the inset fills the row via
         flex-1 rather than the primitive's min-h-svh (which would overflow by 1 header).
         outline-hidden: closing the Beta banner focuses the whole pane (#1243). -->
    <SidebarInset :class="['text-foreground min-h-0 min-w-0 outline-hidden', $props.class]">
        <slot />
    </SidebarInset>
</template>
