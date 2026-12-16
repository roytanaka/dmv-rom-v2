<script setup lang="ts">
// The one Edit dialog of a save-as-you-go settings list row (#1077, spec #1071), also its Add
// dialog: the caller's fields go in the slot, Save submits them, and, for an existing item, a
// Retire or Reinstate button acts at once. The dialog is its own <form> in a portal, so Enter in
// its fields never submits the page's main settings form. Labels come pre-translated. Shared by
// Shift kinds and (later) Booking types.
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';

defineProps<{
    title: string;
    saveLabel: string;
    cancelLabel: string;
    processing?: boolean;
    // The item's state; leave it out for an Add dialog (no Retire / Reinstate).
    active?: boolean;
    retireLabel?: string;
    reinstateLabel?: string;
}>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ save: []; setActive: [active: boolean] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
            </DialogHeader>
            <form class="flex flex-col gap-4" @submit.prevent="emit('save')">
                <slot />
                <div class="flex flex-wrap items-center gap-2">
                    <Button type="submit" class="min-h-11 text-base" :disabled="processing">{{ saveLabel }}</Button>
                    <Button type="button" variant="ghost" class="min-h-11 text-base" :disabled="processing" @click="open = false">
                        {{ cancelLabel }}
                    </Button>
                    <Button
                        v-if="active !== undefined"
                        type="button"
                        variant="outline"
                        class="ml-auto min-h-11 text-base"
                        :disabled="processing"
                        @click="emit('setActive', !active)"
                    >
                        {{ active ? retireLabel : reinstateLabel }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
