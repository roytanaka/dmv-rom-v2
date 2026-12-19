<script setup lang="ts">
// Set password (#1177, ADR-0035 §7): the one page a Member sees after the First sign-in, until
// they save a v2 password. Every other page sends them back here (EnsurePasswordIsChosen); the
// header keeps the language switch and Sign out so the page is never a trap.
import BetaBanner from '@/components/BetaBanner.vue';
import BrandLogo from '@/components/BrandLogo.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

defineProps<{
    firstName: string;
    passwordMin: number;
}>();

const page = usePage<SharedData>();
// A plain anchor, not an Inertia visit, so the i18n bridge reboots in the other language (#110).
const otherLocales = computed(() => page.props.localeSwitcher.options.filter((option) => option.url !== null));

const form = useForm({
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.put(route('set-password.update'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head :title="trans('auth.set_password.title')" />

    <div class="bg-background flex min-h-svh flex-col">
        <BetaBanner />
        <header class="flex justify-end gap-6 px-6 pt-4 text-sm sm:px-8">
            <a
                v-for="option in otherLocales"
                :key="option.code"
                :href="option.url ?? undefined"
                :lang="option.code"
                class="underline underline-offset-4"
            >
                {{ option.label }}
            </a>
            <Link method="post" :href="route('logout')" as="button" class="cursor-pointer underline underline-offset-4">
                {{ trans('auth.set_password.sign_out') }}
            </Link>
        </header>

        <main class="flex flex-1 justify-center px-6 pt-6 pb-12">
            <div class="flex w-full max-w-md flex-col gap-7">
                <div class="flex justify-center">
                    <BrandLogo variant="black" class="h-10 w-auto" />
                </div>

                <div class="space-y-2.5 text-center">
                    <h1 class="text-3xl font-bold tracking-tight">{{ trans('auth.set_password.heading', { name: firstName }) }}</h1>
                    <p class="text-muted-foreground">{{ trans('auth.set_password.intro') }}</p>
                </div>

                <form @submit.prevent="submit" class="flex flex-col gap-5">
                    <div class="grid gap-2">
                        <Label for="password">{{ trans('auth.set_password.password') }}</Label>
                        <Input
                            id="password"
                            type="password"
                            name="password"
                            autocomplete="new-password"
                            required
                            autofocus
                            v-model="form.password"
                            aria-describedby="password-hint"
                        />
                        <p id="password-hint" class="text-muted-foreground text-sm">
                            {{ trans('auth.set_password.password_hint', { min: String(passwordMin) }) }}
                        </p>
                        <InputError :message="form.errors.password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password_confirmation">{{ trans('auth.set_password.confirm') }}</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            autocomplete="new-password"
                            required
                            v-model="form.password_confirmation"
                        />
                        <InputError :message="form.errors.password_confirmation" />
                    </div>

                    <Button type="submit" class="mt-1.5 w-full" :loading="form.processing">
                        {{ trans('auth.set_password.submit') }}
                    </Button>
                </form>
            </div>
        </main>
    </div>
</template>
