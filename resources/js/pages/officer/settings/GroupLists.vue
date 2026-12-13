<script setup lang="ts">
// DMV Settings › Group lists (#1012, ADR-0021 §4): the super-tier's saved group lists, such as
// "MIS". One card per list (name, Groups as tick rows, Save, Delete) and one card to create a
// list. A Shift form adds a list's Groups in one step; the Shift keeps the Groups, so editing or
// deleting a list never changes a saved Shift. List and Group names are content, shown as stored.
import DmvSettingsTabs from '@/components/DmvSettingsTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

interface NamedRow {
    id: number;
    name: string;
}

interface GroupList extends NamedRow {
    groups: NamedRow[];
}

const props = defineProps<{
    groupsHref: string;
    stewardshipsHref: string;
    groupListsHref: string;
    lists: GroupList[];
    groups: NamedRow[];
}>();

const title = computed(() => trans('dmv_settings.title'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: title.value, href: props.groupsHref },
    { title: trans('dmv_settings.section.group_lists'), href: props.groupListsHref },
]);

type ListForm = ReturnType<typeof listForm>;
// A list may still hold a Group archived since; it has no tick row and the server refuses it,
// so the form keeps only the Groups still offered.
const listForm = (list?: GroupList) =>
    useForm<{ name: string; group_ids: number[] }>({
        name: list?.name ?? '',
        group_ids: list?.groups.map((group) => group.id).filter((id) => props.groups.some((group) => group.id === id)) ?? [],
    });

// One form per saved list, made the first time the list renders and kept by id, so an error
// reload keeps the officer's edits. A save resets the form's baseline to what was saved.
const forms = new Map<number, ListForm>();
const formFor = (list: GroupList): ListForm => {
    if (!forms.has(list.id)) forms.set(list.id, listForm(list));
    return forms.get(list.id)!;
};
const createForm = listForm();

const toggle = (form: ListForm, id: number, on: boolean) => {
    form.group_ids = on ? [...form.group_ids, id] : form.group_ids.filter((groupId) => groupId !== id);
};

const save = (id: number) => {
    const form = forms.get(id);
    form?.patch(route('dmv-settings.group-lists.update', { groupList: id }), { preserveScroll: true, onSuccess: () => form.defaults() });
};

const create = () => createForm.post(route('dmv-settings.group-lists.store'), { preserveScroll: true, onSuccess: () => createForm.reset() });

const destroy = (id: number) => {
    if (window.confirm(trans('dmv_settings.group_list.confirm_delete'))) {
        router.delete(route('dmv-settings.group-lists.destroy', { groupList: id }), { preserveScroll: true });
    }
};

// The cards: each saved list, then the create card (id null).
const cards = computed(() => [
    ...props.lists.map((list) => ({ id: list.id as number | null, title: list.name, form: formFor(list) })),
    { id: null as number | null, title: trans('dmv_settings.group_list.new'), form: createForm },
]);
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <div>
                <h1 class="text-rom-ink text-lg font-semibold">{{ title }}</h1>
                <p class="text-muted-foreground mt-1 text-sm">{{ trans('dmv_settings.group_list.description') }}</p>
            </div>

            <DmvSettingsTabs :groups-href="groupsHref" :stewardships-href="stewardshipsHref" :group-lists-href="groupListsHref" />

            <div class="flex max-w-4xl flex-col gap-6">
                <p v-if="lists.length === 0" class="text-muted-foreground text-sm">{{ trans('dmv_settings.group_list.empty') }}</p>

                <Card v-for="card in cards" :key="card.id ?? 'new'">
                    <CardHeader class="p-4 sm:p-6">
                        <CardTitle class="text-lg">{{ card.title }}</CardTitle>
                    </CardHeader>
                    <CardContent class="flex flex-col gap-4 p-4 pt-0 sm:p-6 sm:pt-0">
                        <div class="grid gap-2">
                            <Label :for="`group-list-name-${card.id ?? 'new'}`">{{ trans('dmv_settings.group_list.name') }}</Label>
                            <Input :id="`group-list-name-${card.id ?? 'new'}`" v-model="card.form.name" class="max-w-sm" required />
                            <InputError :message="card.form.errors.name" />
                        </div>

                        <fieldset class="flex flex-col gap-1.5">
                            <legend class="mb-1.5 text-sm font-medium">{{ trans('dmv_settings.group_list.groups') }}</legend>
                            <div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-3">
                                <label v-for="group in groups" :key="group.id" class="flex items-center gap-2 text-sm pointer-coarse:min-h-11">
                                    <Checkbox
                                        :checked="card.form.group_ids.includes(group.id)"
                                        @update:checked="(on: boolean) => toggle(card.form, group.id, on)"
                                    />
                                    {{ group.name }}
                                </label>
                            </div>
                            <InputError :message="card.form.errors.group_ids" />
                        </fieldset>

                        <div class="flex justify-end gap-2">
                            <template v-if="card.id !== null">
                                <Button type="button" variant="outline" :disabled="card.form.processing" @click="destroy(card.id)">
                                    {{ trans('dmv_settings.group_list.delete') }}
                                </Button>
                                <Button type="button" :disabled="!card.form.isDirty || card.form.processing" @click="save(card.id)">
                                    {{ trans('dmv_settings.save') }}
                                </Button>
                            </template>
                            <Button v-else type="button" :disabled="createForm.processing" @click="create">
                                {{ trans('dmv_settings.group_list.create') }}
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </AppLayout>
</template>
