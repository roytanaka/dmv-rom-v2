<script setup lang="ts">
// A Donor's identity fields (#1210, ADR-0038 §16), shared by Add donor and Edit donor: names
// required, the rest optional. Labels come from the Member record's, so the screens name a field
// alike. Pass the dialog's `useForm` object as `:fields`; the inputs write into it. A `locked`
// field shows disabled.
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type DonorFields, type DonorForm } from '@/types';
import { trans } from 'laravel-vue-i18n';

defineProps<{ errors: Partial<Record<string, string>>; idPrefix: string; locked?: (keyof DonorFields)[] }>();

const fields = defineModel<DonorForm>('fields', { required: true });

const INPUTS: { key: keyof DonorFields; type: string; required?: boolean }[] = [
    { key: 'first_name', type: 'text', required: true },
    { key: 'last_name', type: 'text', required: true },
    { key: 'email', type: 'email' },
    { key: 'phone', type: 'tel' },
    { key: 'alternate_phone', type: 'tel' },
    { key: 'business_phone', type: 'tel' },
    { key: 'membership_number', type: 'text' },
];
</script>

<template>
    <div class="grid gap-3">
        <div v-for="input in INPUTS" :key="input.key" class="grid gap-2">
            <Label :for="`${idPrefix}-${input.key}`">{{ trans(`records.field.${input.key}`) }}</Label>
            <Input
                :id="`${idPrefix}-${input.key}`"
                v-model="fields[input.key]"
                :type="input.type"
                :required="input.required"
                :disabled="locked?.includes(input.key)"
                maxlength="255"
            />
            <InputError :message="errors[input.key]" />
        </div>
    </div>
</template>
