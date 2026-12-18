<script setup lang="ts">
// The Flash Message pop-up (#1162, ADR-0043 §5), on every authenticated page. The server shares
// `flashMessages` on the first page of a visit only, so the dialog opens once a visit and never
// anywhere else. Don't show again and Undo are endpoints; Close stays in the browser, so a message
// not hidden pops up again next visit. The list is kept here once shown: the reloads after a hide
// carry an empty prop, which must not close or empty the dialog.
import FlashMessagePopupItem, { type FlashPopupMessage } from '@/components/FlashMessagePopupItem.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import type { SharedData } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const page = usePage<SharedData>();

const messages = ref<FlashPopupMessage[]>([]);
const hidden = ref<Set<number>>(new Set());
const busy = ref(false);
const open = ref(false);

watch(
    () => page.props.flashMessages,
    (incoming) => {
        if (incoming && incoming.length > 0) {
            messages.value = incoming;
            hidden.value = new Set();
            open.value = true;
        }
    },
    { immediate: true },
);

const left = computed(() => messages.value.filter((message) => !hidden.value.has(message.id)).length);

function setHidden(id: number, hide: boolean): void {
    busy.value = true;
    const url = route(hide ? 'flash-messages.hide' : 'flash-messages.unhide', { flashMessage: id });
    const options = {
        preserveScroll: true,
        preserveState: true,
        only: ['flashMessages'],
        onSuccess: () => {
            const next = new Set(hidden.value);
            if (hide) next.add(id);
            else next.delete(id);
            hidden.value = next;
        },
        onFinish: () => (busy.value = false),
    };

    if (hide) router.post(url, {}, options);
    else router.delete(url, options);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ trans('communications.popup.title') }}</DialogTitle>
                <DialogDescription>
                    {{
                        left > 0 ? transChoice('communications.popup.count', left, { count: String(left) }) : trans('communications.popup.none_left')
                    }}
                </DialogDescription>
            </DialogHeader>

            <!-- Only the list scrolls (ADR-0043 §5): the count line and Close stay in view on a phone.
                 shrink! undoes the dialog body's *:shrink-0 for this one child. -->
            <div class="-mx-6 flex min-h-0 shrink! flex-col overflow-y-auto px-6">
                <FlashMessagePopupItem
                    v-for="message in messages"
                    :key="message.id"
                    :message="message"
                    :hidden="hidden.has(message.id)"
                    :busy="busy"
                    @hide="setHidden(message.id, true)"
                    @undo="setHidden(message.id, false)"
                />
            </div>

            <DialogFooter>
                <Button type="button" @click="open = false">{{ trans('communications.popup.close') }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
