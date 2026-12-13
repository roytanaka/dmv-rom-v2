<script setup lang="ts">
// The chosen Groups of a `chosen` Shift (#1012, ADR-0021 §4), shared by New shift, Edit shift
// and Bulk create. Tick rows for every pickable Group, and a select of saved group lists:
// picking a list adds its Groups to the ticks and the select returns to its prompt. The Shift
// stores the Groups, not the list. Group and list names are content, shown as stored.
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { NativeSelect, type NativeSelectValue } from '@/components/ui/native-select';
import { type AudienceChoices } from '@/types';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

const props = defineProps<{ choices: AudienceChoices; idPrefix: string; error?: string }>();
const selected = defineModel<number[]>({ required: true });

const toggle = (id: number, on: boolean) => {
    selected.value = on ? [...selected.value, id] : selected.value.filter((groupId) => groupId !== id);
};

// The select acts on the value picked, then returns to its prompt. Its model stays null, so Vue
// never re-renders the <select> and the DOM would keep the pick: a new key remounts it (#1015).
const listSelectKey = ref(0);
const addList = (id: NativeSelectValue) => {
    const list = props.choices.lists.find((candidate) => candidate.id === id);
    if (list) selected.value = [...new Set([...selected.value, ...list.group_ids])];
    listSelectKey.value++;
};
</script>

<template>
    <div class="flex flex-col gap-3">
        <div v-if="choices.lists.length > 0" class="grid gap-2">
            <Label :for="`${idPrefix}-audience-list`">{{ trans('group.scheduling_panel.shift_field.audience_list') }}</Label>
            <NativeSelect :id="`${idPrefix}-audience-list`" :key="listSelectKey" :model-value="null" @update:model-value="addList">
                <option :value="null">{{ trans('group.scheduling_panel.shift_field.audience_list_none') }}</option>
                <option v-for="list in choices.lists" :key="list.id" :value="list.id">{{ list.name }}</option>
            </NativeSelect>
        </div>
        <fieldset class="flex flex-col gap-1.5">
            <legend class="mb-1.5 text-sm font-medium">{{ trans('group.scheduling_panel.shift_field.audience_groups') }}</legend>
            <div class="grid max-h-48 gap-x-4 overflow-y-auto sm:grid-cols-2 pointer-coarse:pl-3">
                <label v-for="group in choices.groups" :key="group.id" class="flex items-center gap-2 text-sm pointer-coarse:min-h-11">
                    <Checkbox :checked="selected.includes(group.id)" @update:checked="(on: boolean) => toggle(group.id, on)" />
                    {{ group.name }}
                </label>
            </div>
            <InputError :message="error" />
        </fieldset>
    </div>
</template>
