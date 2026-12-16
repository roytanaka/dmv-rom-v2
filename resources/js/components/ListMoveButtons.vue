<script setup lang="ts">
// The Up / Down pair on an active row of a save-as-you-go settings list (spec #1071): 44px icon
// buttons with named labels ("Move Gallery tour up"). Plain buttons, so they never submit the
// settings form around them.
import { Button } from '@/components/ui/button';
import { PhArrowDown, PhArrowUp } from '@phosphor-icons/vue';

defineProps<{ upLabel: string; downLabel: string; first: boolean; last: boolean }>();
const emit = defineEmits<{ move: [delta: -1 | 1] }>();
</script>

<template>
    <div class="flex shrink-0">
        <Button type="button" variant="ghost" size="icon" class="size-11" :disabled="first" :aria-label="upLabel" @click="emit('move', -1)">
            <PhArrowUp class="size-5" />
        </Button>
        <Button type="button" variant="ghost" size="icon" class="size-11" :disabled="last" :aria-label="downLabel" @click="emit('move', 1)">
            <PhArrowDown class="size-5" />
        </Button>
    </div>
</template>
