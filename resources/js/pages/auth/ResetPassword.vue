<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import PasswordLengthHint from '@/components/PasswordLengthHint.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

interface Props {
    token: string;
    email: string;
    passwordMin: number;
}

const props = defineProps<Props>();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.post(route('password.store'), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
};
</script>

<template>
    <AuthLayout :title="trans('auth.reset_password.title')" :description="trans('auth.reset_password.description')" locale-switch>
        <Head :title="trans('auth.reset_password.title')" />

        <form @submit.prevent="submit">
            <div class="grid gap-6">
                <div class="grid gap-2">
                    <Label for="email">{{ trans('auth.reset_password.email') }}</Label>
                    <Input id="email" type="email" name="email" autocomplete="email" v-model="form.email" class="mt-1 block w-full" readonly />
                    <InputError :message="form.errors.email" class="mt-2" />
                </div>

                <div class="grid gap-2">
                    <Label for="password">{{ trans('auth.reset_password.password') }}</Label>
                    <PasswordInput
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        v-model="form.password"
                        class="mt-1"
                        autofocus
                        :placeholder="trans('auth.reset_password.password')"
                        aria-describedby="password-hint"
                    />
                    <PasswordLengthHint id="password-hint" :password="form.password" :min="passwordMin" />
                    <InputError :message="form.errors.password" />
                </div>

                <div class="grid gap-2">
                    <Label for="password_confirmation">{{ trans('auth.reset_password.confirm') }}</Label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        v-model="form.password_confirmation"
                        class="mt-1"
                        :placeholder="trans('auth.reset_password.confirm')"
                    />
                    <InputError :message="form.errors.password_confirmation" />
                </div>

                <Button type="submit" class="mt-4 w-full" :loading="form.processing">{{ trans('auth.reset_password.submit') }}</Button>
            </div>
        </form>
    </AuthLayout>
</template>
