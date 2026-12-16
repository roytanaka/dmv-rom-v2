<script setup lang="ts">
// The fold under a save-as-you-go settings list (#1077, spec #1071): retired items stay out of
// sight until the viewer asks, so the list shows what is in use. The labels come pre-translated
// ("Show 2 retired" / "Hide retired"); the slot holds the retired rows. Renders nothing while
// there are none. Shared by Shift kinds and (later) Booking types.
import { ref, useId } from 'vue';

defineProps<{ count: number; showLabel: string; hideLabel: string }>();

const open = ref(false);
const panelId = useId();
</script>

<template>
    <div v-if="count > 0" class="flex flex-col gap-2 border-t pt-3">
        <button
            type="button"
            class="text-rom-slate decoration-rom-slate/40 hover:text-rom-slate-700 min-h-11 self-start text-base underline underline-offset-4 hover:decoration-current"
            :aria-expanded="open"
            :aria-controls="panelId"
            @click="open = !open"
        >
            {{ open ? hideLabel : showLabel }}
        </button>
        <div v-if="open" :id="panelId">
            <slot />
        </div>
    </div>
</template>
