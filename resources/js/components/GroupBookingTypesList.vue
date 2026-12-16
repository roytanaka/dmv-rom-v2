<script setup lang="ts">
// The Group tours section's Booking types list (#794, #1076, ADR-0032 §1, §4, §6) — a Booker or
// Chair keeps the Group's booking types. It sits inside the Settings form but saves as you go: each
// action hits its own endpoint and the server re-checks the BookingTypePolicy. Every action keeps
// the page's state (`preserveState`), so unsaved changes in the form survive it, and every button
// is a plain button, so none submits the form. Each row has one Edit button (name, rates, retire or
// restore, delete one added in error, in a dialog); retired types fold under "Show N retired".
// Type names are content, shown as authored (ADR-0004).
import InputError from '@/components/InputError.vue';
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
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
const keepPage = { preserveScroll: true, preserveState: true } as const;

const activeTypes = computed(() => props.types.filter((type) => type.active));
const retiredTypes = computed(() => props.types.filter((type) => !type.active));
const showRetired = ref(false);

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

const saveType = () => {
    const options = { ...keepPage, onSuccess: () => (dialogOpen.value = false) };
    if (editing.value) {
        typeForm.patch(route('booking-types.update', { bookingType: editing.value.id }), options);
    } else {
        typeForm.post(route('groups.booking-types.store', { group: props.groupSlug }), options);
    }
};

// Retire (active → false) or restore (false → true) the type being edited.
const setActive = (type: SettingsBookingType, active: boolean) =>
    router.patch(route('booking-types.update', { bookingType: type.id }), { active }, { ...keepPage, onSuccess: () => (dialogOpen.value = false) });

// Reorder the active types by swapping one with its neighbour, then send the whole id list in the
// new order, the retired types after them.
const moveType = (index: number, delta: number) => {
    const ids = activeTypes.value.map((type) => type.id);
    const target = index + delta;
    if (target < 0 || target >= ids.length) {
        return;
    }
    [ids[index], ids[target]] = [ids[target], ids[index]];
    router.patch(
        route('groups.booking-types.reorder', { group: props.groupSlug }),
        { ids: [...ids, ...retiredTypes.value.map((type) => type.id)] },
        keepPage,
    );
};

// Delete, behind a confirm. The server refuses while any Booking uses the type.
// The dialog's open state is separate from the target: AlertDialogAction closes the dialog before
// its click handler runs, so `deleting` must outlive the close.
const deleting = ref<SettingsBookingType | null>(null);
const deleteOpen = ref(false);
const askDelete = (type: SettingsBookingType) => {
    dialogOpen.value = false;
    deleting.value = type;
    deleteOpen.value = true;
};
const rowError = ref<string | undefined>(undefined);

const confirmDelete = () => {
    if (!deleting.value) {
        return;
    }
    rowError.value = undefined;
    router.delete(route('booking-types.destroy', { bookingType: deleting.value.id }), {
        ...keepPage,
        onError: (errors) => (rowError.value = errors.booking_type),
        onFinish: () => (deleteOpen.value = false),
    });
};

const money = (value: string) => `$${value}`;
</script>

<template>
    <div class="flex flex-col gap-3 border-t pt-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-rom-ink text-base font-semibold">{{ trans('group.booking_types.types_heading') }}</h3>
            <Button type="button" variant="outline" class="min-h-11 text-base" @click="openAdd">{{ trans('group.booking_types.add') }}</Button>
        </div>
        <p class="text-muted-foreground text-base">{{ trans('group.booking_types.saves_as_you_go') }}</p>

        <p v-if="types.length === 0" class="text-muted-foreground text-base">{{ trans('group.booking_types.empty') }}</p>
        <ul v-if="activeTypes.length > 0" class="flex flex-col divide-y">
            <li v-for="(type, index) in activeTypes" :key="type.id" class="flex flex-wrap items-center gap-3 py-2">
                <div class="flex">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        :disabled="index === 0"
                        :aria-label="trans('group.booking_types.move_up')"
                        @click="moveType(index, -1)"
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
                        @click="moveType(index, 1)"
                    >
                        <PhArrowDown class="size-5" />
                    </Button>
                </div>
                <div class="flex min-w-0 flex-1 flex-col">
                    <span class="text-base font-semibold">{{ type.name }}</span>
                    <span class="text-muted-foreground text-base">
                        {{ trans('group.booking_types.rates', { visitor: money(type.ratePerVisitor), hour: money(type.ratePerDocentHour) }) }}
                    </span>
                </div>
                <Button type="button" variant="outline" class="min-h-11 text-base" @click="openEdit(type)">
                    {{ trans('group.booking_types.edit') }}
                </Button>
            </li>
        </ul>
        <InputError :message="rowError" />

        <!-- Retired types, folded away: they stay off new Bookings and can be restored. -->
        <div v-if="retiredTypes.length > 0" class="flex flex-col gap-2">
            <div>
                <Button
                    type="button"
                    variant="link"
                    class="text-rom-slate hover:text-rom-slate-700 min-h-11 px-0 text-base underline underline-offset-4"
                    :aria-expanded="showRetired"
                    @click="showRetired = !showRetired"
                >
                    {{
                        showRetired
                            ? trans('group.booking_types.hide_retired')
                            : transChoice('group.booking_types.show_retired', retiredTypes.length, { count: String(retiredTypes.length) })
                    }}
                </Button>
            </div>
            <ul v-if="showRetired" class="flex flex-col divide-y">
                <li v-for="type in retiredTypes" :key="type.id" class="flex flex-wrap items-center gap-3 py-2">
                    <div class="flex min-w-0 flex-1 flex-col">
                        <span class="text-muted-foreground text-base font-semibold">{{ type.name }}</span>
                        <span class="text-muted-foreground text-base">{{ trans('group.booking_types.retired_badge') }}</span>
                    </div>
                    <Button type="button" variant="outline" class="min-h-11 text-base" @click="openEdit(type)">
                        {{ trans('group.booking_types.edit') }}
                    </Button>
                </li>
            </ul>
        </div>
    </div>

    <Dialog :open="dialogOpen" @update:open="(open: boolean) => (dialogOpen = open)">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>
                    {{ editing ? trans('group.booking_types.edit_title', { type: editing.name }) : trans('group.booking_types.add_title') }}
                </DialogTitle>
            </DialogHeader>
            <form class="flex flex-col gap-4" @submit.prevent="saveType">
                <div class="flex flex-col gap-1.5">
                    <Label for="booking-type-name" class="text-base">{{ trans('group.booking_types.name') }}</Label>
                    <Input id="booking-type-name" v-model="typeForm.name" class="h-11 text-base" />
                    <InputError :message="typeForm.errors.name" />
                </div>
                <div class="flex flex-col gap-1.5">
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
                <div class="flex flex-col gap-1.5">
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
                <DialogFooter class="flex flex-wrap gap-2 sm:justify-between">
                    <div v-if="editing" class="flex flex-wrap gap-2">
                        <Button v-if="editing.active" type="button" variant="outline" class="min-h-11 text-base" @click="setActive(editing, false)">
                            {{ trans('group.booking_types.retire') }}
                        </Button>
                        <Button v-else type="button" variant="outline" class="min-h-11 text-base" @click="setActive(editing, true)">
                            {{ trans('group.booking_types.restore') }}
                        </Button>
                        <Button type="button" variant="ghost" class="text-destructive min-h-11 text-base" @click="askDelete(editing)">
                            {{ trans('group.booking_types.delete') }}
                        </Button>
                    </div>
                    <div class="flex flex-wrap gap-2 sm:ml-auto">
                        <Button type="button" variant="ghost" class="min-h-11 text-base" @click="dialogOpen = false">
                            {{ trans('group.booking_types.cancel') }}
                        </Button>
                        <Button type="submit" class="min-h-11 text-base" :disabled="typeForm.processing">{{
                            trans('group.booking_types.save')
                        }}</Button>
                    </div>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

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
