<script setup lang="ts">
// Add Object (#1061, ADR-0039 §3, §3a) — a name and an optional Folder of the Group's own. The
// server answers with the tab, the new Object selected. A name an Archived Object already has is
// refused with that Object's id on `archived`; the dialog then offers to restore it instead, and
// opens it once restored. Lean form: label, control, error.
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    groupSlug: string;
    folders: { id: number; path: string }[];
    // The Group's Archived Objects, so a clash names the Archived one as it is spelled.
    archived: { id: number; name: string }[];
    // The tab's address for an Object, so a restored one opens selected.
    objectHref: (id: number) => string;
}>();
const open = defineModel<boolean>('open', { required: true });

const form = useForm<{ name: string; folder_id: number | null }>({ name: '', folder_id: null });

// The Archived Object the name clashed with, and its own name (not the casing that was typed).
const archivedId = computed(() => {
    const id = (form.errors as Record<string, string | undefined>).archived;
    return id ? Number(id) : null;
});
const archivedName = computed(() => props.archived.find((object) => object.id === archivedId.value)?.name ?? form.name);
const restoring = ref(false);

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.reset();
    form.clearErrors();
});

const submit = () =>
    form.post(route('groups.objects.store', { group: props.groupSlug }), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });

const restore = () => {
    const id = archivedId.value;
    if (id === null) return;

    restoring.value = true;
    router.patch(
        route('objects.update', { object: id }),
        { status: 'available' },
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                router.visit(props.objectHref(id), { preserveScroll: true });
            },
            onFinish: () => (restoring.value = false),
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ trans('group.objects_page.add.title') }}</DialogTitle>
            </DialogHeader>
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label for="new-object-name">{{ trans('group.objects_page.add.name_label') }}</Label>
                    <Input id="new-object-name" v-model="form.name" required maxlength="255" />
                    <InputError :message="form.errors.name" />
                    <Button
                        v-if="archivedId !== null"
                        type="button"
                        variant="outline"
                        size="sm"
                        class="self-start"
                        :disabled="restoring"
                        @click="restore"
                    >
                        {{ trans('group.objects_page.add.restore', { name: archivedName }) }}
                    </Button>
                </div>
                <div class="grid gap-2">
                    <Label for="new-object-folder">{{ trans('group.objects_page.add.folder_label') }}</Label>
                    <NativeSelect id="new-object-folder" v-model="form.folder_id">
                        <option :value="null">{{ trans('group.objects_page.add.no_folder') }}</option>
                        <option v-for="folder in folders" :key="folder.id" :value="folder.id">{{ folder.path }}</option>
                    </NativeSelect>
                    <InputError :message="form.errors.folder_id" />
                </div>
                <div class="flex gap-2">
                    <Button type="submit" size="sm" :disabled="form.processing">{{ trans('group.objects_page.add.save') }}</Button>
                    <Button type="button" variant="ghost" size="sm" :disabled="form.processing" @click="open = false">
                        {{ trans('group.objects_page.actions.cancel') }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
