<script setup lang="ts">
// The Group tours section's Booking types list (#794, #1076, ADR-0032 §1, §4, §6) — a Booker or
// Chair keeps the Group's booking types. It sits inside the Settings form but saves as you go: each
// action hits its own endpoint and the server re-checks the BookingTypePolicy. Every action keeps
// the page's state (`preserveState`), so unsaved changes in the form survive it, and every button
// is a plain button, so none submits the form. Each row has one Edit button (name, rates, retire or
// restore, delete one added in error, in a ListItemEditDialog); retired types fold under a
// RetiredFold, as Shift kinds do (#1077). Type names are content, shown as authored (ADR-0004).
import InputError from '@/components/InputError.vue';
import ListItemEditDialog from '@/components/ListItemEditDialog.vue';
import RetiredFold from '@/components/RetiredFold.vue';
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
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { moveAmongActive } from '@/lib/listOrder';
import { router, useForm } from '@inertiajs/vue3';
import { PhArrowDown, PhArrowUp } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

export type SettingsBookingType = {
    id: number;
    name: string;
    ratePerVisitor: string;
    ratePerDocentHour: string;
    active: boolean;
    sortOrder: number;
};

export type SettingsBookings = {
    types: SettingsBookingType[];
    shiftKindId: number | null;
    label: string | null;
    copyEmail: string | null;
    shiftKinds: { id: number; name: string; active: boolean }[];
};

const props = defineProps<{
    types: SettingsBookingType[];
    groupSlug: string;
}>();

// Every list action keeps the page's state (the form's unsaved changes) and its scroll.
const KEEP = { preserveScroll: true, preserveState: true } as const;

const activeTypes = computed(() => props.types.filter((type) => type.active));
const retiredTypes = computed(() => props.types.filter((type) => !type.active));

// One dialog adds a type or edits one: name and both rates; an edited one can also be retired,
// restored or deleted from it.
const editing = ref<SettingsBookingType | null>(null);
const dialogOpen = ref(false);
const typeForm = useForm<{ name: string; rate_per_visitor: string; rate_per_docent_hour: string }>({
    name: '',
    rate_per_visitor: '0',
    rate_per_docent_hour: '0',
});

const openAdd = () => {
    typeForm.clearErrors();
    typeForm.name = '';
    typeForm.rate_per_visitor = '0';
    typeForm.rate_per_docent_hour = '0';
    editing.value = null;
    dialogOpen.value = true;
};

const openEdit = (type: SettingsBookingType) => {
    typeForm.clearErrors();
    typeForm.name = type.name;
    typeForm.rate_per_visitor = type.ratePerVisitor;
    typeForm.rate_per_docent_hour = type.ratePerDocentHour;
    editing.value = type;
    dialogOpen.value = true;
};

const close = () => (dialogOpen.value = false);

const saveType = () => {
    if (editing.value) {
        typeForm.patch(route('booking-types.update', { bookingType: editing.value.id }), { ...KEEP, onSuccess: close });
    } else {
        typeForm.post(route('groups.booking-types.store', { group: props.groupSlug }), { ...KEEP, onSuccess: close });
    }
};

// Retire (active → false) or restore (false → true) the type being edited.
const setActive = (active: boolean) => {
    if (editing.value) {
        router.patch(route('booking-types.update', { bookingType: editing.value.id }), { active }, { ...KEEP, onSuccess: close });
    }
};

// Up / Down swap a type with its nearest active neighbour and send the whole id list.
const move = (id: number, delta: -1 | 1) => {
    const ids = moveAmongActive(props.types, id, delta);
    if (ids) {
        router.patch(route('groups.booking-types.reorder', { group: props.groupSlug }), { ids }, KEEP);
    }
};

// Delete, behind a confirm. The server refuses while any Booking uses the type.
// The dialog's open state is separate from the target: AlertDialogAction closes the dialog before
// its click handler runs, so `deleting` must outlive the close.
const deleting = ref<SettingsBookingType | null>(null);
const deleteOpen = ref(false);
const askDelete = () => {
    deleting.value = editing.value;
    close();
    deleteOpen.value = true;
};
const rowError = ref<string | undefined>(undefined);

const confirmDelete = () => {
    if (!deleting.value) {
        return;
    }
    rowError.value = undefined;
    router.delete(route('booking-types.destroy', { bookingType: deleting.value.id }), {
        ...KEEP,
        onError: (errors) => (rowError.value = errors.booking_type),
        onFinish: () => (deleteOpen.value = false),
    });
};

const money = (value: string) => `$${value}`;
</script>

<template>
    <div class="flex flex-col gap-3 border-t pt-6">
        <h3 class="text-rom-ink text-base font-semibold">{{ trans('group.booking_types.types_heading') }}</h3>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-muted-foreground text-base">{{ trans('group.booking_types.saves_as_you_go') }}</p>
            <Button type="button" class="min-h-11 text-base" @click="openAdd">{{ trans('group.booking_types.add') }}</Button>
        </div>

        <p v-if="activeTypes.length === 0" class="text-muted-foreground text-base">{{ trans('group.booking_types.empty') }}</p>
        <ul v-else class="flex flex-col divide-y">
            <li v-for="(type, index) in activeTypes" :key="type.id" class="flex items-center gap-2 py-2">
                <div class="flex shrink-0">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :disabled="index === 0"
                        :aria-label="trans('group.booking_types.move_up')"
                        @click="move(type.id, -1)"
                    >
                        <PhArrowUp class="size-5" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :disabled="index === activeTypes.length - 1"
                        :aria-label="trans('group.booking_types.move_down')"
                        @click="move(type.id, 1)"
                    >
                        <PhArrowDown class="size-5" />
                    </Button>
                </div>
                <div class="flex min-w-0 flex-1 flex-col">
                    <span class="text-base font-semibold break-words">{{ type.name }}</span>
                    <span class="text-muted-foreground text-sm">
                        {{ trans('group.booking_types.rates', { visitor: money(type.ratePerVisitor), hour: money(type.ratePerDocentHour) }) }}
                    </span>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11 shrink-0 text-base"
                    :aria-label="trans('group.booking_types.edit_title', { type: type.name })"
                    @click="openEdit(type)"
                >
                    {{ trans('group.booking_types.edit') }}
                </Button>
            </li>
        </ul>
        <InputError :message="rowError" />

        <RetiredFold
            :count="retiredTypes.length"
            :show-label="transChoice('group.booking_types.show_retired', retiredTypes.length, { count: String(retiredTypes.length) })"
            :hide-label="trans('group.booking_types.hide_retired')"
        >
            <ul class="flex flex-col divide-y">
                <li v-for="type in retiredTypes" :key="type.id" class="flex items-center gap-2 py-2">
                    <span class="text-muted-foreground min-w-0 flex-1 text-base break-words">{{ type.name }}</span>
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 shrink-0 text-base"
                        :aria-label="trans('group.booking_types.edit_title', { type: type.name })"
                        @click="openEdit(type)"
                    >
                        {{ trans('group.booking_types.edit') }}
                    </Button>
                </li>
            </ul>
        </RetiredFold>

        <ListItemEditDialog
            v-model:open="dialogOpen"
            :title="editing ? trans('group.booking_types.edit_title', { type: editing.name }) : trans('group.booking_types.add_title')"
            :save-label="trans('group.booking_types.save')"
            :cancel-label="trans('group.booking_types.cancel')"
            :processing="typeForm.processing"
            :active="editing?.active"
            :retire-label="trans('group.booking_types.retire')"
            :reinstate-label="trans('group.booking_types.restore')"
            @save="saveType"
            @set-active="setActive"
        >
            <div class="grid gap-2">
                <Label for="booking-type-name" class="text-base">{{ trans('group.booking_types.name') }}</Label>
                <Input id="booking-type-name" v-model="typeForm.name" required maxlength="255" class="h-11 text-base" />
                <InputError :message="typeForm.errors.name" />
            </div>
            <div class="grid gap-2">
                <Label for="booking-type-visitor" class="text-base">{{ trans('group.booking_types.rate_per_visitor') }}</Label>
                <Input
                    id="booking-type-visitor"
                    v-model="typeForm.rate_per_visitor"
                    type="number"
                    inputmode="decimal"
                    min="0"
                    step="0.01"
                    class="h-11 text-base"
                />
                <InputError :message="typeForm.errors.rate_per_visitor" />
            </div>
            <div class="grid gap-2">
                <Label for="booking-type-hour" class="text-base">{{ trans('group.booking_types.rate_per_docent_hour') }}</Label>
                <Input
                    id="booking-type-hour"
                    v-model="typeForm.rate_per_docent_hour"
                    type="number"
                    inputmode="decimal"
                    min="0"
                    step="0.01"
                    class="h-11 text-base"
                />
                <InputError :message="typeForm.errors.rate_per_docent_hour" />
            </div>
            <!-- Delete one added in error; the server refuses while a Booking uses it. -->
            <div v-if="editing">
                <Button type="button" variant="ghost" class="text-destructive min-h-11 px-0 text-base" @click="askDelete">
                    {{ trans('group.booking_types.delete') }}
                </Button>
            </div>
        </ListItemEditDialog>
    </div>

    <AlertDialog v-model:open="deleteOpen">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>{{ trans('group.booking_types.delete_title', { type: deleting?.name ?? '' }) }}</AlertDialogTitle>
                <AlertDialogDescription>{{ trans('group.booking_types.delete_body') }}</AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel>{{ trans('group.booking_types.cancel') }}</AlertDialogCancel>
                <AlertDialogAction class="bg-destructive text-destructive-foreground hover:bg-destructive/80" @click.prevent="confirmDelete">
                    {{ trans('group.booking_types.delete') }}
                </AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
