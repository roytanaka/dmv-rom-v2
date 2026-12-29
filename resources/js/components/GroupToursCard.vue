<script setup lang="ts">
// The Settings tab's Tours card (#788, ADR-0033 §1, §4) — a Vetting officer or Chair keeps the
// Group's Tour list: add, rename, retire, restore, reorder, set open to all, map each Tour onto
// shift kinds, and delete one added in error. Each action hits its own endpoint and the server
// re-checks the TourPolicy; the page reloads with the fresh list, so no local list state is kept.
// Tour names are content, shown as authored (ADR-0004).
//
// Add a tour sits at the top and opens a dialog, like Shift kinds (#1255). Active tours show first,
// then retired ones under a "Retired" label, each part in its saved order. The arrows move a tour
// within its own part; the reorder still sends one full id list (active, then retired), so
// retiring or restoring a tour keeps its sort_order and its place among its new part.
import InputError from '@/components/InputError.vue';
import ListItemEditDialog from '@/components/ListItemEditDialog.vue';
import TextLink from '@/components/TextLink.vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router, useForm } from '@inertiajs/vue3';
import { PhArrowDown, PhArrowUp } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

export type SettingsTour = { id: number; name: string; active: boolean; openToAll: boolean; sortOrder: number; shiftKindIds: number[] };

const props = defineProps<{
    tours: SettingsTour[];
    shiftKinds: { id: number; name: string; active: boolean }[];
    groupSlug: string;
}>();

// Add a Tour, in a dialog: name only. It lands at the end of the order, active, not open to all.
const addForm = useForm<{ name: string }>({ name: '' });
const addOpen = ref(false);
const openAdd = () => {
    addForm.clearErrors();
    addForm.reset('name');
    addOpen.value = true;
};
const addTour = () =>
    addForm.post(route('groups.tours.store', { group: props.groupSlug }), {
        preserveScroll: true,
        onSuccess: () => {
            addForm.reset('name');
            addOpen.value = false;
        },
    });

// Active tours first, then retired ones, each in the order the server sent (sort_order, then name).
const activeTours = computed(() => props.tours.filter((tour) => tour.active));
const retiredTours = computed(() => props.tours.filter((tour) => !tour.active));
const parts = computed(() =>
    [
        { key: 'active', label: null, tours: activeTours.value },
        { key: 'retired', label: trans('group.tours.retired_heading'), tours: retiredTours.value },
    ].filter((part) => part.tours.length > 0),
);

// The name being edited inline, keyed by Tour id, with one error slot for a rejected rename or delete.
const nameDrafts = ref<Record<number, string>>({});
const rowError = ref<string | undefined>(undefined);

const startRename = (tour: SettingsTour) => {
    rowError.value = undefined;
    nameDrafts.value = { ...nameDrafts.value, [tour.id]: tour.name };
};

const cancelRename = (id: number) => {
    const rest = { ...nameDrafts.value };
    delete rest[id];
    nameDrafts.value = rest;
};

const saveRename = (id: number) =>
    router.patch(
        route('tours.update', { tour: id }),
        { name: nameDrafts.value[id] },
        {
            preserveScroll: true,
            onSuccess: () => cancelRename(id),
            onError: (errors) => (rowError.value = errors.name),
        },
    );

const patchTour = (id: number, data: { active?: boolean; open_to_all?: boolean }) =>
    router.patch(route('tours.update', { tour: id }), data, { preserveScroll: true });

// Reorder by swapping a Tour with its neighbour in its own part (active or retired), then sending
// the whole id list: active ids, then retired ids.
const moveTour = (tour: SettingsTour, delta: -1 | 1) => {
    const active = activeTours.value.map((item) => item.id);
    const retired = retiredTours.value.map((item) => item.id);
    const part = tour.active ? active : retired;
    const index = part.indexOf(tour.id);
    const target = index + delta;
    if (index < 0 || target < 0 || target >= part.length) {
        return;
    }
    [part[index], part[target]] = [part[target], part[index]];
    router.patch(route('groups.tours.reorder', { group: props.groupSlug }), { ids: [...active, ...retired] }, { preserveScroll: true });
};

// The kind-mapping dialog: one checkbox per shift kind, saved as the full set.
const mapping = ref<SettingsTour | null>(null);
const mapForm = useForm<{ shift_kinds: number[] }>({ shift_kinds: [] });

const openMapping = (tour: SettingsTour) => {
    mapForm.clearErrors();
    mapForm.shift_kinds = [...tour.shiftKindIds];
    mapping.value = tour;
};

const toggleKind = (id: number, on: boolean) => {
    mapForm.shift_kinds = on ? [...mapForm.shift_kinds, id] : mapForm.shift_kinds.filter((kindId) => kindId !== id);
};

const saveMapping = () => {
    if (!mapping.value) {
        return;
    }
    mapForm.patch(route('tours.shift-kinds.update', { tour: mapping.value.id }), {
        preserveScroll: true,
        onSuccess: () => (mapping.value = null),
    });
};

// Delete, behind a confirm. The server refuses while a qualification or Sign-up points at the Tour.
// The dialog's open state is separate from the target: AlertDialogAction closes the dialog before
// its click handler runs, so `deleting` must outlive the close.
const deleting = ref<SettingsTour | null>(null);
const deleteOpen = ref(false);
const askDelete = (tour: SettingsTour) => {
    deleting.value = tour;
    deleteOpen.value = true;
};

const confirmDelete = () => {
    if (!deleting.value) {
        return;
    }
    rowError.value = undefined;
    router.delete(route('tours.destroy', { tour: deleting.value.id }), {
        preserveScroll: true,
        onError: (errors) => (rowError.value = errors.tour),
        onFinish: () => (deleteOpen.value = false),
    });
};
</script>

<template>
    <!-- The section index (GroupSettings) links here; the scroll margin matches FormSection's. -->
    <Card
        id="tours"
        class="scroll-mt-[calc(var(--header-offset)+var(--section-bar-offset,0px)+4rem)] lg:scroll-mt-[calc(var(--header-offset)+var(--section-bar-offset,0px)+1rem)]"
    >
        <CardHeader>
            <CardTitle>{{ trans('group.tours.heading') }}</CardTitle>
        </CardHeader>
        <CardContent class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-muted-foreground min-w-0 flex-1 text-sm">{{ trans('group.tours.description') }}</p>
                <Button type="button" class="min-h-11 text-base" @click="openAdd">{{ trans('group.tours.add_label') }}</Button>
            </div>

            <p v-if="tours.length === 0" class="text-muted-foreground text-sm">{{ trans('group.tours.empty') }}</p>
            <div v-for="part in parts" :key="part.key" class="flex flex-col gap-2" :data-part="part.key">
                <h3 v-if="part.label" class="text-muted-foreground mt-2 text-sm font-medium">{{ part.label }}</h3>
                <ul class="flex flex-col gap-2">
                    <li v-for="(tour, index) in part.tours" :key="tour.id" class="flex flex-wrap items-center gap-2">
                        <div class="flex flex-col">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-6"
                                :disabled="index === 0"
                                :aria-label="trans('group.tours.move_up')"
                                @click="moveTour(tour, -1)"
                            >
                                <PhArrowUp class="size-4" />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-6"
                                :disabled="index === part.tours.length - 1"
                                :aria-label="trans('group.tours.move_down')"
                                @click="moveTour(tour, 1)"
                            >
                                <PhArrowDown class="size-4" />
                            </Button>
                        </div>
                        <template v-if="nameDrafts[tour.id] !== undefined">
                            <Input v-model="nameDrafts[tour.id]" class="h-8 w-56" @keyup.enter="saveRename(tour.id)" />
                            <Button type="button" size="sm" @click="saveRename(tour.id)">{{ trans('group.tours.save') }}</Button>
                            <Button type="button" size="sm" variant="ghost" @click="cancelRename(tour.id)">
                                {{ trans('group.tours.cancel') }}
                            </Button>
                        </template>
                        <template v-else>
                            <!-- Each name opens its by-Tour qualification screen (#789). -->
                            <TextLink
                                :href="route('groups.tours.show', { group: groupSlug, tour: tour.id })"
                                class="text-sm"
                                :class="{ 'text-muted-foreground line-through': !tour.active }"
                                >{{ tour.name }}</TextLink
                            >
                            <Badge v-if="!tour.active" variant="secondary">{{ trans('group.tours.retired_badge') }}</Badge>
                            <Button type="button" size="sm" variant="ghost" @click="startRename(tour)">{{ trans('group.tours.rename') }}</Button>
                            <Button type="button" size="sm" variant="ghost" @click="openMapping(tour)">
                                {{ trans('group.tours.shift_kinds') }} ({{ tour.shiftKindIds.length }})
                            </Button>
                            <Button v-if="tour.active" type="button" size="sm" variant="ghost" @click="patchTour(tour.id, { active: false })">
                                {{ trans('group.tours.retire') }}
                            </Button>
                            <Button v-else type="button" size="sm" variant="ghost" @click="patchTour(tour.id, { active: true })">
                                {{ trans('group.tours.restore') }}
                            </Button>
                            <Button type="button" size="sm" variant="ghost" @click="askDelete(tour)">{{ trans('group.tours.delete') }}</Button>
                            <label class="text-muted-foreground ml-auto flex items-center gap-1.5 text-sm">
                                <Checkbox :checked="tour.openToAll" @update:checked="(on: boolean) => patchTour(tour.id, { open_to_all: on })" />
                                {{ trans('group.tours.open_to_all') }}
                            </label>
                        </template>
                    </li>
                </ul>
            </div>
            <InputError :message="rowError" />
        </CardContent>
    </Card>

    <ListItemEditDialog
        v-model:open="addOpen"
        :title="trans('group.tours.add_label')"
        :save-label="trans('group.tours.add')"
        :cancel-label="trans('group.tours.cancel')"
        :processing="addForm.processing"
        @save="addTour"
    >
        <div class="grid gap-2">
            <Label for="new-tour" class="text-base">{{ trans('group.tours.name_label') }}</Label>
            <Input id="new-tour" v-model="addForm.name" required maxlength="255" class="h-11 text-base" />
            <InputError :message="addForm.errors.name" />
        </div>
    </ListItemEditDialog>

    <Dialog :open="mapping !== null" @update:open="(open: boolean) => !open && (mapping = null)">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ trans('group.tours.shift_kinds_title', { tour: mapping?.name ?? '' }) }}</DialogTitle>
            </DialogHeader>
            <p v-if="shiftKinds.length === 0" class="text-muted-foreground text-sm">{{ trans('group.tours.no_kinds') }}</p>
            <div v-else class="flex flex-col gap-2">
                <label v-for="kind in shiftKinds" :key="kind.id" class="flex items-center gap-2 text-sm pointer-coarse:min-h-11">
                    <Checkbox :checked="mapForm.shift_kinds.includes(kind.id)" @update:checked="(on: boolean) => toggleKind(kind.id, on)" />
                    <span :class="{ 'text-muted-foreground line-through': !kind.active }">{{ kind.name }}</span>
                </label>
            </div>
            <InputError :message="mapForm.errors.shift_kinds" />
            <DialogFooter>
                <Button type="button" variant="ghost" @click="mapping = null">{{ trans('group.tours.cancel') }}</Button>
                <Button type="button" :disabled="mapForm.processing" @click="saveMapping">{{ trans('group.tours.save') }}</Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <AlertDialog v-model:open="deleteOpen">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>{{ trans('group.tours.delete_title', { tour: deleting?.name ?? '' }) }}</AlertDialogTitle>
                <AlertDialogDescription>{{ trans('group.tours.delete_body') }}</AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel>{{ trans('group.tours.cancel') }}</AlertDialogCancel>
                <AlertDialogAction class="bg-destructive text-destructive-foreground hover:bg-destructive/80" @click.prevent="confirmDelete">
                    {{ trans('group.tours.delete') }}
                </AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
