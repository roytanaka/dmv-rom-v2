<script setup lang="ts">
// Edit donor (#1210, ADR-0038 §16): a Friends Group officer fixes a Donor's name, email, phones
// and membership number from the roster. Offered only on a row whose `donor_fields` the server
// sent, a Donor whose every Membership the officer manages; UpdateDonorRequest re-checks. Email
// and membership number show disabled once the Donor has signed in (`donor_locked`).
import DonorFieldInputs from '@/components/DonorFieldInputs.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { type DonorForm, type RosterMember } from '@/types';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, watch } from 'vue';

const member = defineModel<RosterMember | null>('member', { required: true });

const form = useForm<DonorForm>({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    alternate_phone: '',
    business_phone: '',
    membership_number: '',
});

watch(member, (next) => {
    if (next?.donor_fields) {
        const fields = next.donor_fields;
        (Object.keys(form.data()) as (keyof DonorForm)[]).forEach((key) => (form[key] = fields[key] ?? ''));
        form.clearErrors();
    }
});

const open = computed({
    get: () => member.value !== null,
    set: (isOpen: boolean) => {
        if (!isOpen) member.value = null;
    },
});

const submit = () => {
    if (member.value === null) return;
    form.patch(route('group-donors.update', { membership: member.value.membership_id }), {
        preserveScroll: true,
        onSuccess: () => (member.value = null),
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{{ trans('group.donor.edit_title', { name: member ? `${member.first_name} ${member.last_name}` : '' }) }}</DialogTitle>
            </DialogHeader>
            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <DonorFieldInputs :fields="form" :errors="form.errors" :locked="member?.donor_locked" id-prefix="edit-donor" />
                <div class="flex gap-2">
                    <Button type="submit" size="sm" :disabled="form.processing">{{ trans('group.roster.save') }}</Button>
                    <Button type="button" variant="ghost" size="sm" :disabled="form.processing" @click="member = null">
                        {{ trans('group.roster.cancel') }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
