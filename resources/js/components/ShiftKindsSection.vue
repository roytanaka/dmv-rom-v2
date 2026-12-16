<script setup lang="ts">
// Group Settings › Shift kinds (#567, ADR-0021 §3; one form #1077, spec #1071): the Scheduler or
// Chair adds, renames, retires, reinstates, reorders and flags off-site the Group's kinds. A list
// that saves as you go: each action hits its own endpoint (the server re-checks the
// SchedulePolicy `manageShiftKinds` gate) and the Save bar's count ignores it. Every visit
// preserves page state, so the page's unsaved switch changes survive a list action; the fresh
// list arrives as props. One Edit per row opens a dialog (rename, off-site, retire or reinstate);
// retired kinds fold under "Show N retired". There is no delete: a retired kind keeps labelling
// its old Shifts. The section sits inside the settings <form>, so every button here is
// type="button" and the only text fields live in the dialog (its own form, in a portal).
import FormSection from '@/components/FormSection.vue';
import InputError from '@/components/InputError.vue';
import ListItemEditDialog from '@/components/ListItemEditDialog.vue';
import RetiredFold from '@/components/RetiredFold.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { moveAmongActive } from '@/lib/listOrder';
import { router, useForm } from '@inertiajs/vue3';
import { PhArrowDown, PhArrowUp } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

export type SettingsShiftKind = { id: number; name: string; active: boolean; offSite: boolean; sortOrder: number; tours: string[] };

const props = defineProps<{
    // The full list in picker order, retired kinds included. Each names its mapped Tours (#788).
    shiftKinds: SettingsShiftKind[];
    groupSlug: string;
}>();

const activeKinds = computed(() => props.shiftKinds.filter((kind) => kind.active));
const retiredKinds = computed(() => props.shiftKinds.filter((kind) => !kind.active));

// A list action keeps the page's state (the unsaved switch changes) and its scroll.
const KEEP = { preserveScroll: true, preserveState: true } as const;

// One dialog adds a kind (name only) or edits one (name and off-site; Retire / Reinstate at once).
const editing = ref<SettingsShiftKind | null>(null);
const dialogOpen = ref(false);
const kindForm = useForm<{ name: string; off_site: boolean }>({ name: '', off_site: false });

const openAdd = () => {
    kindForm.clearErrors();
    kindForm.name = '';
    kindForm.off_site = false;
    editing.value = null;
    dialogOpen.value = true;
};

const openEdit = (kind: SettingsShiftKind) => {
    kindForm.clearErrors();
    kindForm.name = kind.name;
    kindForm.off_site = kind.offSite;
    editing.value = kind;
    dialogOpen.value = true;
};

const close = () => (dialogOpen.value = false);

const saveKind = () => {
    if (editing.value) {
        kindForm
            .transform((data) => ({ name: data.name, off_site: data.off_site }))
            .patch(route('shift-kinds.update', { shiftKind: editing.value.id }), { ...KEEP, onSuccess: close });
    } else {
        kindForm
            .transform((data) => ({ name: data.name }))
            .post(route('groups.shift-kinds.store', { group: props.groupSlug }), { ...KEEP, onSuccess: close });
    }
};

// Retire (active → false) or reinstate (false → true): one PATCH carrying the flag.
const setActive = (active: boolean) => {
    if (editing.value) {
        router.patch(route('shift-kinds.update', { shiftKind: editing.value.id }), { active }, { ...KEEP, onSuccess: close });
    }
};

// Up / Down swap a kind with its nearest active neighbour and send the whole id list.
const move = (id: number, delta: -1 | 1) => {
    const ids = moveAmongActive(props.shiftKinds, id, delta);
    if (ids) {
        router.patch(route('groups.shift-kinds.reorder', { group: props.groupSlug }), { ids }, KEEP);
    }
};
</script>

<template>
    <FormSection id="shift-kinds" :title="trans('group.scheduling_panel.shift_kinds.heading')">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-muted-foreground text-base">{{ trans('group.scheduling_panel.shift_kinds.saves_as_you_go') }}</p>
            <Button type="button" class="min-h-11 text-base" @click="openAdd">{{ trans('group.scheduling_panel.shift_kinds.add_label') }}</Button>
        </div>

        <p v-if="activeKinds.length === 0" class="text-muted-foreground text-base">
            {{ trans('group.scheduling_panel.shift_kinds.empty') }}
        </p>
        <ul v-else class="flex flex-col divide-y">
            <li v-for="(kind, index) in activeKinds" :key="kind.id" class="flex items-center gap-2 py-2">
                <div class="flex shrink-0">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :disabled="index === 0"
                        :aria-label="trans('group.scheduling_panel.shift_kinds.move_up_named', { name: kind.name })"
                        @click="move(kind.id, -1)"
                    >
                        <PhArrowUp class="size-5" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :disabled="index === activeKinds.length - 1"
                        :aria-label="trans('group.scheduling_panel.shift_kinds.move_down_named', { name: kind.name })"
                        @click="move(kind.id, 1)"
                    >
                        <PhArrowDown class="size-5" />
                    </Button>
                </div>
                <div class="flex min-w-0 flex-1 flex-col">
                    <span class="text-base font-semibold break-words">{{ kind.name }}</span>
                    <!-- The Tours this kind maps to (#788), read-only; a Vetting officer maps them. -->
                    <span v-if="kind.tours.length > 0" class="text-muted-foreground text-sm">
                        {{ trans('group.tours.kind_tours', { tours: kind.tours.join(', ') }) }}
                    </span>
                    <span v-if="kind.offSite" class="text-muted-foreground text-sm">{{
                        trans('group.scheduling_panel.shift_kinds.off_site_note')
                    }}</span>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11 shrink-0 text-base"
                    :aria-label="trans('group.scheduling_panel.shift_kinds.edit_title', { name: kind.name })"
                    @click="openEdit(kind)"
                >
                    {{ trans('group.scheduling_panel.shift_kinds.edit') }}
                </Button>
            </li>
        </ul>

        <RetiredFold
            :count="retiredKinds.length"
            :show-label="transChoice('group.scheduling_panel.shift_kinds.show_retired', retiredKinds.length, { count: String(retiredKinds.length) })"
            :hide-label="trans('group.scheduling_panel.shift_kinds.hide_retired')"
        >
            <ul class="flex flex-col divide-y">
                <li v-for="kind in retiredKinds" :key="kind.id" class="flex items-center gap-2 py-2">
                    <span class="text-muted-foreground min-w-0 flex-1 text-base break-words">{{ kind.name }}</span>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 shrink-0 text-base"
                        :aria-label="trans('group.scheduling_panel.shift_kinds.edit_title', { name: kind.name })"
                        @click="openEdit(kind)"
                    >
                        {{ trans('group.scheduling_panel.shift_kinds.edit') }}
                    </Button>
                </li>
            </ul>
        </RetiredFold>

        <ListItemEditDialog
            v-model:open="dialogOpen"
            :title="
                editing
                    ? trans('group.scheduling_panel.shift_kinds.edit_title', { name: editing.name })
                    : trans('group.scheduling_panel.shift_kinds.add_label')
            "
            :save-label="trans('group.scheduling_panel.save')"
            :cancel-label="trans('group.scheduling_panel.cancel')"
            :processing="kindForm.processing"
            :active="editing?.active"
            :retire-label="trans('group.scheduling_panel.shift_kinds.retire')"
            :reinstate-label="trans('group.scheduling_panel.shift_kinds.reinstate')"
            @save="saveKind"
            @set-active="setActive"
        >
            <div class="grid gap-2">
                <Label for="shift-kind-name" class="text-base">{{ trans('group.scheduling_panel.shift_kinds.name_label') }}</Label>
                <Input id="shift-kind-name" v-model="kindForm.name" required maxlength="255" class="h-11 text-base" />
                <InputError :message="kindForm.errors.name" />
            </div>
            <!-- Off-site (#587, ADR-0026 §4): an event station's Objects are held a day either side. -->
            <label v-if="editing" class="flex min-h-11 items-center gap-3 text-base">
                <Checkbox class="size-6" :checked="kindForm.off_site" @update:checked="(on: boolean) => (kindForm.off_site = on)" />
                {{ trans('group.scheduling_panel.shift_kinds.off_site') }}
            </label>
        </ListItemEditDialog>
    </FormSection>
</template>
