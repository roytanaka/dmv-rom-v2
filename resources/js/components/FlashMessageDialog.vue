<script setup lang="ts">
// Write or edit a Flash Message on Communications (#1161, ADR-0043 §3–§4). Lean form: To (new
// messages only: an edit keeps its Audience), Message (rich text, no images), Show until, and the
// name it is signed with. The server sanitises the body, holds the end date to today or later on
// the org clock, and re-asks who may send to the Audience.
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import RichTextEditor from '@/emailing/RichTextEditor.vue';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, watch } from 'vue';

export interface FlashAudienceOption {
    key: string;
    audience: string;
    group_id: number | null;
    label: string;
}

export interface FlashMessageRow {
    id: number;
    to: string;
    excerpt: string;
    body: string;
    author: string | null;
    endsOn: string;
}

const props = defineProps<{
    /** Edit this message; when absent, write a new one. */
    message: FlashMessageRow | null;
    audiences: FlashAudienceOption[];
    defaultEndsOn: string;
    signedAs: string;
}>();
const open = defineModel<boolean>('open', { required: true });

const form = useForm({ to: '', body: '', ends_on: '' });

// A new message is signed by the sender; an edit keeps its author.
const signer = computed(() => (props.message ? props.message.author : props.signedAs));

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.to = props.audiences[0]?.key ?? '';
    form.body = props.message?.body ?? '';
    form.ends_on = props.message?.endsOn ?? props.defaultEndsOn;
    form.clearErrors();
});

function submit(): void {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };

    if (props.message) {
        form.transform((data) => ({ body: data.body, ends_on: data.ends_on })).put(
            route('flash-messages.update', { flashMessage: props.message.id }),
            options,
        );
        return;
    }

    const chosen = props.audiences.find((option) => option.key === form.to);
    form.transform((data) => ({
        audience: chosen?.audience ?? '',
        group_id: chosen?.group_id ?? null,
        body: data.body,
        ends_on: data.ends_on,
    })).post(route('flash-messages.store'), options);
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ trans(message ? 'communications.flash.edit' : 'communications.flash.new') }}</DialogTitle>
            </DialogHeader>
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <div v-if="!message" class="flex max-w-sm flex-col gap-1.5">
                    <Label for="flash-to">{{ trans('communications.flash.to') }}</Label>
                    <NativeSelect id="flash-to" v-model="form.to" class="w-full">
                        <option v-for="option in audiences" :key="option.key" :value="option.key">{{ option.label }}</option>
                    </NativeSelect>
                    <InputError :message="(form.errors as Record<string, string | undefined>).audience" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <Label>{{ trans('communications.flash.message') }}</Label>
                    <RichTextEditor v-model="form.body" />
                    <InputError :message="form.errors.body" />
                </div>

                <div class="flex max-w-xs flex-col gap-1.5">
                    <Label for="flash-ends-on">{{ trans('communications.flash.ends_on') }}</Label>
                    <Input id="flash-ends-on" v-model="form.ends_on" type="date" required />
                    <InputError :message="form.errors.ends_on" />
                </div>

                <!-- An imported message with no author (#1136) is unsigned: no Signed line. -->
                <p v-if="signer" class="text-sm">{{ trans('communications.flash.signed', { name: signer }) }}</p>

                <div class="flex gap-2">
                    <Button type="submit" :disabled="form.processing">
                        {{ trans(message ? 'communications.flash.save' : 'communications.flash.save_new') }}
                    </Button>
                    <Button type="button" variant="ghost" :disabled="form.processing" @click="open = false">
                        {{ trans('communications.flash.cancel') }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
