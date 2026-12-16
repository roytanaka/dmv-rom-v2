<script setup lang="ts">
// One edit of the selected Object (#1061, ADR-0039 §3): Rename, Edit comment or Change folder.
// Each sends only its own field; the server keeps the name unique in the Group (Archived
// included) and takes only the Group's own Folders. Lean form: label, control, error.
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { ObjectDetail } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, watch } from 'vue';

export type ObjectEdit = 'name' | 'comment' | 'folder';

const props = defineProps<{
    object: ObjectDetail;
    edit: ObjectEdit;
    folders: { id: number; path: string }[];
}>();
const open = defineModel<boolean>('open', { required: true });

const form = useForm<{ name: string; comment: string; folder_id: number | null }>({ name: '', comment: '', folder_id: null });

const title = computed(
    () =>
        ({
            name: trans('group.objects_page.actions.rename_title'),
            comment: trans('group.objects_page.actions.comment_title'),
            folder: trans('group.objects_page.actions.folder_title'),
        })[props.edit],
);

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.name = props.object.name;
    form.comment = props.object.comment ?? '';
    form.folder_id = props.object.folder?.id ?? null;
    form.clearErrors();
});

const submit = () =>
    form
        .transform((data) =>
            props.edit === 'name' ? { name: data.name } : props.edit === 'comment' ? { comment: data.comment } : { folder_id: data.folder_id },
        )
        .patch(route('objects.update', { object: props.object.id }), {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
        });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
            </DialogHeader>
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <div v-if="edit === 'name'" class="grid gap-2">
                    <Label for="object-name">{{ trans('group.objects_page.actions.name_label') }}</Label>
                    <Input id="object-name" v-model="form.name" required maxlength="255" />
                    <InputError :message="form.errors.name" />
                </div>
                <div v-else-if="edit === 'comment'" class="grid gap-2">
                    <Label for="object-comment">{{ trans('group.objects_page.actions.comment_label') }}</Label>
                    <Textarea id="object-comment" v-model="form.comment" maxlength="255" rows="3" />
                    <InputError :message="form.errors.comment" />
                </div>
                <div v-else class="grid gap-2">
                    <Label for="object-folder">{{ trans('group.objects_page.actions.folder_label') }}</Label>
                    <NativeSelect id="object-folder" v-model="form.folder_id">
                        <option :value="null">{{ trans('group.objects_page.actions.no_folder') }}</option>
                        <option v-for="folder in folders" :key="folder.id" :value="folder.id">{{ folder.path }}</option>
                    </NativeSelect>
                    <InputError :message="form.errors.folder_id" />
                </div>
                <div class="flex gap-2">
                    <Button type="submit" size="sm" :disabled="form.processing">{{ trans('group.objects_page.actions.save') }}</Button>
                    <Button type="button" variant="ghost" size="sm" :disabled="form.processing" @click="open = false">
                        {{ trans('group.objects_page.actions.cancel') }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
