<script setup lang="ts">
// The Save bar of a long form (#1072): sticks to the bottom of the content while the form is in
// view. Left: the last-changed line, or whatever the default slot holds. Right: the `status` slot
// (unsaved or error count, "Saved"), Discard when the page passes `onDiscard`, and the submit
// button. Below `sm` it is one line (status, Discard, Save); the last-changed line hides.
import { Button } from '@/components/ui/button';

defineProps<{
    saveLabel: string;
    processing?: boolean;
    lastChanged?: string | null;
    discardLabel?: string;
    onDiscard?: () => void;
    // A viewer who may not edit sees only the last-changed line.
    readOnly?: boolean;
}>();
</script>

<template>
    <div class="bg-background sticky bottom-0 z-10 flex items-center gap-3 border-t py-3">
        <p v-if="lastChanged" class="text-muted-foreground text-sm" :class="{ 'hidden sm:block': !readOnly }">{{ lastChanged }}</p>
        <slot />
        <div v-if="!readOnly" class="flex min-w-0 flex-1 items-center gap-3 sm:ml-auto sm:flex-none sm:gap-4">
            <slot name="status" />
            <div class="ml-auto flex shrink-0 gap-2 sm:ml-0">
                <Button v-if="onDiscard" type="button" variant="outline" :disabled="processing" @click="onDiscard()">
                    {{ discardLabel }}
                </Button>
                <Button type="submit" :disabled="processing">{{ saveLabel }}</Button>
            </div>
        </div>
    </div>
</template>
