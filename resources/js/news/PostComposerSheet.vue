<script setup lang="ts">
// The New post side sheet (ADR-0040, spec #980): the same right-hand sheet and rich text editor
// the Broadcast composer uses, holding an Audience picker, a title and a body. The Audiences
// come from the server (only those the viewer may post to); one is pre-selected when it is the
// only one, or when the opener names it (`audienceKey`, e.g. a filtered feed's empty state).
// The server re-checks the chosen Audience on store.
//
// Given a `post`, the same sheet edits it (#986): filled with its title and body, no Audience
// picker (a Post keeps its Audience), saving through `posts.update`, which sets the edited time.
//
// "Also email it" (#983) shows on a new Post only: ticked, the server also sends the Post as a
// normal Broadcast to the same Audience. Editing never sends email, so the edit sheet has no box.
// "Pin it" (#985) also shows on a new Post only.
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import InputError from '@/components/InputError.vue';
import RichTextEditor from '@/emailing/RichTextEditor.vue';
import { composerFields } from '@/news/composerFields';
import type { PostAudienceOption, PostCard } from '@/news/types';
import type { SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, watch } from 'vue';

const props = defineProps<{
    open: boolean;
    audiences: PostAudienceOption[];
    // Pre-select this Audience (a PostAudienceOption key) when the sheet opens for a new Post.
    audienceKey?: string | null;
    // The Post being edited; absent for a new Post.
    post?: PostCard | null;
}>();

const emit = defineEmits<{ (e: 'update:open', value: boolean): void }>();

const page = usePage<SharedData>();

const form = useForm({ audience_key: '', title: '', body: '', email: false, pinned: false });

const editing = computed(() => !!props.post);

// Reset each time the sheet opens: filled with the Post when editing, otherwise blank with the
// Audience pre-selected when there is only one. The fields become the form's defaults first,
// because a successful submit makes the submitted data useForm's defaults, so `reset()` alone
// would bring back the last post's text and ticks.
watch(
    () => props.open,
    (open) => {
        if (open) {
            form.defaults(composerFields(props.post, props.audiences, props.audienceKey));
            form.reset();
            form.clearErrors();
        }
    },
    { immediate: true },
);

const chosen = computed(() => props.audiences.find((option) => option.key === form.audience_key) ?? null);
const sendable = computed(
    () => (editing.value || chosen.value !== null) && form.title.trim() !== '' && form.body.replace(/<[^>]*>/g, '').trim() !== '',
);

// The server validates `audience` / `group_id`, which the form posts through `transform`.
const audienceError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;
    return errors.audience ?? errors.group_id;
});

function submit(): void {
    if (!sendable.value || form.processing) {
        return;
    }

    if (props.post) {
        form.transform((data) => ({ title: data.title, body: data.body })).patch(route('posts.update', { post: props.post.id }), {
            preserveScroll: true,
            onSuccess: () => emit('update:open', false),
        });
        return;
    }

    form.transform((data) => ({
        audience: chosen.value?.audience,
        group_id: chosen.value?.group_id,
        title: data.title,
        body: data.body,
        email: data.email,
        pinned: data.pinned,
    })).post(route('posts.store'), {
        preserveScroll: true,
        onSuccess: () => emit('update:open', false),
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="(value: boolean) => emit('update:open', value)">
        <SheetContent class="flex w-full flex-col gap-0 overflow-y-auto sm:max-w-md">
            <SheetHeader class="mb-4">
                <SheetTitle>{{ editing ? trans('news.edit_post') : trans('news.new_post') }}</SheetTitle>
            </SheetHeader>

            <form class="flex flex-1 flex-col gap-4" @submit.prevent="submit">
                <div v-if="!editing">
                    <Label for="post-audience" class="mb-1 block">{{ trans('news.form.audience') }}</Label>
                    <NativeSelect id="post-audience" v-model="form.audience_key" class="w-full">
                        <option value="" disabled>{{ trans('news.form.audience_placeholder') }}</option>
                        <option v-for="option in audiences" :key="option.key" :value="option.key">{{ option.label }}</option>
                    </NativeSelect>
                    <InputError :message="audienceError" />
                </div>

                <div>
                    <Label for="post-title" class="mb-1 block">{{ trans('news.form.title') }}</Label>
                    <Input id="post-title" v-model="form.title" />
                    <InputError :message="form.errors.title" />
                </div>

                <div>
                    <Label class="mb-1 block">{{ trans('news.form.body') }}</Label>
                    <RichTextEditor v-model="form.body" />
                    <InputError :message="form.errors.body" />
                </div>

                <div v-if="!editing" class="flex items-center gap-2">
                    <Checkbox id="post-email" :checked="form.email" @update:checked="(checked: boolean) => (form.email = checked)" />
                    <Label for="post-email">{{ trans('news.form.email') }}</Label>
                </div>
                <p v-if="!editing && form.email && page.props.composerEmailHeld" class="text-muted-foreground -mt-2 text-sm">
                    {{ trans('broadcasts.composer.email_held') }}
                </p>

                <!-- Anyone who may post to an Audience may pin in it (#985), so "Pin it" shows once
                     one is chosen; pinning replaces its previous pin. -->
                <div v-if="!editing && chosen" class="flex items-center gap-2">
                    <Checkbox id="post-pinned" :checked="form.pinned" @update:checked="(on: boolean) => (form.pinned = on)" />
                    <Label for="post-pinned">{{ trans('news.pin.pin_it') }}</Label>
                </div>

                <div class="mt-auto flex justify-end gap-2 pt-4">
                    <Button type="button" variant="outline" @click="emit('update:open', false)">{{ trans('news.cancel') }}</Button>
                    <Button type="submit" :disabled="!sendable || form.processing">{{ editing ? trans('news.save') : trans('news.publish') }}</Button>
                </div>
            </form>
        </SheetContent>
    </Sheet>
</template>
