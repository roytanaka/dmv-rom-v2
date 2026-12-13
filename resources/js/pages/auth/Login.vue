<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthHeroLayout from '@/layouts/auth/AuthHeroLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { PhArrowRight, PhEye, PhEyeSlash } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';

defineProps<{
    status?: string;
    canResetPassword: boolean;
    applicationOpen: boolean;
    helpPhone: string;
}>();

// Remember me keeps the member signed in on this device (#687; lifetime in ADR-0001).
// Unticked by default so shared museum computers stay safe.
const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const showPassword = ref(false);

const officeEmail = 'volunteers@rom.on.ca';

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <AuthHeroLayout :title="trans('auth.login.heading')" :description="trans('auth.login.welcome')">
        <Head :title="trans('auth.login.heading')" />

        <div v-if="status" class="mb-4 text-sm font-medium text-green-600">
            {{ status }}
        </div>

        <form @submit.prevent="submit" class="flex flex-col gap-6">
            <div class="grid gap-2">
                <Label for="email">{{ trans('auth.login.email') }}</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    autofocus
                    tabindex="1"
                    autocomplete="email"
                    v-model="form.email"
                    placeholder="email@example.com"
                />
                <InputError :message="form.errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">{{ trans('auth.login.password') }}</Label>
                    <TextLink v-if="canResetPassword" :href="route('password.request')" class="text-sm" :tabindex="6">
                        {{ trans('auth.login.forgot') }}
                    </TextLink>
                </div>
                <div class="relative">
                    <Input
                        id="password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        tabindex="2"
                        autocomplete="current-password"
                        v-model="form.password"
                        class="pr-10"
                        :placeholder="trans('auth.login.password')"
                    />
                    <button
                        type="button"
                        tabindex="3"
                        class="text-muted-foreground hover:text-foreground absolute inset-y-0 right-0 flex items-center px-3"
                        :aria-label="showPassword ? trans('auth.login.hide_password') : trans('auth.login.show_password')"
                        :aria-pressed="showPassword"
                        @click="showPassword = !showPassword"
                    >
                        <PhEyeSlash v-if="showPassword" class="h-5 w-5" />
                        <PhEye v-else class="h-5 w-5" />
                    </button>
                </div>
                <InputError :message="form.errors.password" />
            </div>

            <!-- radix-vue names the checkbox from the label's innerText once, at mount, before the
                 translations load, so it would cache the raw key (#989). The explicit aria-label wins. -->
            <Label for="remember" class="flex items-center gap-2">
                <Checkbox id="remember" v-model:checked="form.remember" tabindex="4" :aria-label="trans('auth.login.remember')" />
                {{ trans('auth.login.remember') }}
            </Label>

            <Button type="submit" class="w-full" tabindex="5" :loading="form.processing">
                <PhArrowRight class="h-4 w-4" />
                {{ trans('auth.login.submit') }}
            </Button>
        </form>

        <!-- The way to /apply (#949), only while the Applicant code is open; the code goes in there. -->
        <p v-if="applicationOpen" class="mt-8 text-sm">
            {{ trans('apply.sign_in_prompt') }}
            <TextLink :href="route('apply')"
                >{{ trans('apply.sign_in_link') }} <PhArrowRight class="inline h-3.5 w-3.5" aria-hidden="true"
            /></TextLink>
        </p>

        <p class="text-muted-foreground text-sm" :class="applicationOpen ? 'mt-4' : 'mt-8'">
            {{ trans('auth.login.help_before', { phone: helpPhone }) }}
            <!-- mailto is an external scheme, so a plain anchor — not the Inertia <Link> TextLink wraps. -->
            <a
                :href="`mailto:${officeEmail}`"
                class="text-rom-slate decoration-rom-slate/40 hover:text-rom-slate-700 underline underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current!"
                >{{ trans('auth.login.help_email') }}</a>.
        </p>
    </AuthHeroLayout>
</template>
