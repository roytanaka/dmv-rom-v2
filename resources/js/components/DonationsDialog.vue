<script setup lang="ts">
// A membership's Donations (#1212, ADR-0038 §16), opened from a roster row by whoever keeps the
// Group's Donations: the list, newest first, and one form that adds a Donation or changes the one
// picked with Edit. The date can't be in the future; the amount is optional, in dollars and cents.
// The server re-checks every write (the Donation Form Requests).
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateOnly } from '@/lib/dates';
import { type RosterDonation, type RosterMember, type SharedData } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    // The row whose Donations are open, re-read from the roster after each save; null when closed.
    member: RosterMember | null;
}>();

const emit = defineEmits<{ close: [] }>();

const page = usePage<SharedData>();
const money = (amount: string) => new Intl.NumberFormat(page.props.locale, { style: 'currency', currency: 'CAD' }).format(Number(amount));

const open = computed({
    get: () => props.member !== null,
    set: (next: boolean) => {
        if (!next) emit('close');
    },
});

const donations = computed<RosterDonation[]>(() => props.member?.donations ?? []);

// The Donation being changed, or null when the form adds a new one.
const editingId = ref<number | null>(null);
const form = useForm<{ date: string; amount: string }>({ date: '', amount: '' });
form.transform((data) => ({ date: data.date, amount: data.amount === '' ? null : data.amount }));

const resetForm = () => {
    editingId.value = null;
    form.reset();
    form.clearErrors();
};

watch(
    () => props.member?.membership_id,
    () => resetForm(),
);

const edit = (donation: RosterDonation) => {
    editingId.value = donation.id;
    form.date = donation.date;
    form.amount = donation.amount ?? '';
    form.clearErrors();
};

const submit = () => {
    const options = { preserveScroll: true, onSuccess: resetForm };
    if (editingId.value !== null) {
        form.patch(route('donations.update', { donation: editingId.value }), options);
    } else if (props.member?.membership_id) {
        form.post(route('donations.store', { membership: props.member.membership_id }), options);
    }
};

const remove = (donation: RosterDonation) => {
    if (window.confirm(trans('group.donations.confirm_delete'))) {
        router.delete(route('donations.destroy', { donation: donation.id }), {
            preserveScroll: true,
            onSuccess: () => {
                if (editingId.value === donation.id) resetForm();
            },
        });
    }
};

const today = new Date().toLocaleDateString('en-CA');
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ trans('group.donations.title', { name: member ? `${member.first_name} ${member.last_name}` : '' }) }}</DialogTitle>
            </DialogHeader>

            <Table v-if="donations.length">
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ trans('group.donations.column_date') }}</TableHead>
                        <TableHead class="text-right">{{ trans('group.donations.column_amount') }}</TableHead>
                        <TableHead
                            ><span class="sr-only">{{ trans('group.donations.edit') }}</span></TableHead
                        >
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="donation in donations" :key="donation.id" :class="{ 'bg-muted': editingId === donation.id }">
                        <TableCell>{{ formatDateOnly(donation.date, page.props.locale) }}</TableCell>
                        <TableCell class="text-right tabular-nums">{{ donation.amount !== null ? money(donation.amount) : '' }}</TableCell>
                        <TableCell class="text-right">
                            <Button type="button" variant="ghost" size="sm" @click="edit(donation)">{{ trans('group.donations.edit') }}</Button>
                            <Button type="button" variant="ghost" size="sm" class="text-destructive" @click="remove(donation)">{{
                                trans('group.donations.delete')
                            }}</Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            <p v-else class="text-muted-foreground text-sm">{{ trans('group.donations.empty') }}</p>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="donation-date">{{ trans('group.donations.date_label') }}</Label>
                        <Input id="donation-date" v-model="form.date" type="date" :max="today" required />
                        <InputError :message="form.errors.date" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="donation-amount">{{ trans('group.donations.amount_label') }}</Label>
                        <Input id="donation-amount" v-model="form.amount" type="number" inputmode="decimal" min="0" step="0.01" />
                        <InputError :message="form.errors.amount" />
                    </div>
                </div>
                <div class="flex gap-2">
                    <Button type="submit" size="sm" :disabled="form.processing">{{
                        trans(editingId !== null ? 'group.donations.save' : 'group.donations.add')
                    }}</Button>
                    <Button v-if="editingId !== null" type="button" variant="ghost" size="sm" :disabled="form.processing" @click="resetForm">
                        {{ trans('group.donations.cancel') }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
