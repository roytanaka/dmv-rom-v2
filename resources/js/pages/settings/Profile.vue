<script setup lang="ts">
// Account settings › Profile (#1080): one form in section cards (FormSection), a section
// index (FormSectionIndex) and one Save bar (FormSaveBar). One save sends every field.
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import FormSaveBar from '@/components/FormSaveBar.vue';
import FormSection from '@/components/FormSection.vue';
import FormSectionIndex from '@/components/FormSectionIndex.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLocalizedHref } from '@/composables/useLocalizedHref';
import { useSaveBar } from '@/composables/useSaveBar';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { showsSectionIndex } from '@/lib/formSectionIndex';
import { type BreadcrumbItem, type SharedData, type User } from '@/types';

interface Props {
    status?: string;
    className?: string;
    // Per-resource UI hint from MemberPolicy (ADR-0017). Drives whether the save
    // control renders enabled; the server enforces the action regardless.
    can: { update: boolean };
    // Whether the Member shows their photo to peers (#922, ADR-0038 §3).
    photoPublic: boolean;
    // The Records fields a Member sees about themself (ADR-0038 §3). Only the ROM expiry is theirs to edit.
    membership: {
        paid_through_year: number | null;
        membership_expiry: string | null;
        membership_lifetime: boolean;
        last_award_year: number | null;
        renewal_year: number | null;
        payment_pending: boolean;
    };
}

const props = defineProps<Props>();

const localizeHref = useLocalizedHref();

// `computed`, not a plain const: after a full-page locale switch the messages load
// async, so a `trans()` snapshot taken at setup captures the raw key before the
// locale is ready. A computed re-derives the label reactively once it resolves.
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    {
        title: trans('settings.profile.title'),
        href: localizeHref('/settings/profile'),
    },
]);

const page = usePage<SharedData>();
// Read fresh from the shared prop: after a save the server re-shares auth.user, and the Save bar's
// baseline, the email gate and the avatar follow it.
const user = computed(() => page.props.auth.user as User);

const savedValues = () => ({
    first_name: user.value.first_name,
    last_name: user.value.last_name,
    email: user.value.email,
    // Contact record (#232) — all optional. Province defaults to Ontario and country
    // to Canada (the ROM's home province) so the common case needs no input.
    phone: user.value.phone ?? '',
    alternate_phone: user.value.alternate_phone ?? '',
    business_phone: user.value.business_phone ?? '',
    address_street: user.value.address_street ?? '',
    address_city: user.value.address_city ?? '',
    address_province: user.value.address_province ?? 'ON',
    address_postal_code: user.value.address_postal_code ?? '',
    address_country: user.value.address_country ?? 'Canada',
    membership_expiry: props.membership.membership_expiry ?? '',
    membership_lifetime: props.membership.membership_lifetime,
    // Optional photo upload (#233). A File here makes useForm submit multipart with
    // method spoofing; null leaves photo_path untouched server-side.
    photo: null as File | null,
    photo_public: props.photoPublic,
    current_password: '',
});
const form = useForm(savedValues());

// PRD #228: mirror the server's email-change gate so the field only appears when needed.
const emailIsChanging = computed(() => form.email !== user.value.email);

const initials = computed(() => `${user.value.first_name.charAt(0)}${user.value.last_name.charAt(0)}`.toUpperCase());

const savedPhotoUrl = computed(() => user.value.photo_url ?? null);

const photoInput = ref<HTMLInputElement | null>(null);
const selectedPreview = ref<string | null>(null);

// Show the just-picked file first, then the saved photo, else fall through to initials.
const previewSrc = computed(() => selectedPreview.value ?? savedPhotoUrl.value ?? undefined);

const onPhotoChange = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    form.photo = file;

    if (selectedPreview.value) {
        URL.revokeObjectURL(selectedPreview.value);
    }
    selectedPreview.value = file ? URL.createObjectURL(file) : null;
};

const clearSelectedPreview = () => {
    if (selectedPreview.value) {
        URL.revokeObjectURL(selectedPreview.value);
        selectedPreview.value = null;
    }
    if (photoInput.value) {
        photoInput.value.value = '';
    }
};

// Dedicated DELETE so clearing the photo is independent of the main profile save.
// Any in-progress local selection is also discarded.
const removePhoto = () => {
    router.delete(route('settings.profile.photo.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('photo');
            clearSelectedPreview();
        },
    });
};

const toggleLifetime = (checked: boolean) => {
    form.membership_lifetime = checked;
    if (checked) {
        form.membership_expiry = '';
    }
};

const submit = () => {
    // Submit as POST + _method spoof, not a real PATCH: PHP only parses
    // multipart/form-data (the encoding a File forces) on POST, so a genuine PATCH
    // would arrive with an empty $_FILES and the photo would silently never save.
    // Laravel reads _method to route it to the PATCH handler all the same.
    form.transform((data) => ({ ...data, _method: 'patch' })).post(route('settings.profile.update'), {
        preserveScroll: true,
        preserveState: true,
        // The baseline is what the server now holds, so Discard puts back the saved values; the
        // photo and the password empty now, ahead of it.
        onSuccess: () => {
            form.reset('current_password', 'photo');
            clearSelectedPreview();
            saveBar.saved();
        },
        onError: () => form.reset('current_password'),
    });
};

// The section cards, with the fields whose errors mark each in the index.
type Field = keyof ReturnType<typeof form.data>;
const SECTIONS: readonly { id: string; heading: string; fields: readonly Field[] }[] = [
    { id: 'profile', heading: 'heading', fields: ['photo', 'photo_public', 'first_name', 'last_name', 'email', 'current_password'] },
    { id: 'contact', heading: 'contact_heading', fields: ['phone', 'alternate_phone', 'business_phone'] },
    {
        id: 'address',
        heading: 'address_heading',
        fields: ['address_street', 'address_city', 'address_province', 'address_postal_code', 'address_country'],
    },
    { id: 'membership', heading: 'membership_heading', fields: ['membership_expiry', 'membership_lifetime'] },
];
const errors = computed(() => form.errors as Partial<Record<Field, string>>);

// The Save bar (#1101): the error count, Discard and each section's error dot.
const saveBar = useSaveBar(form, { baseline: savedValues, sections: () => SECTIONS });
const { errorCount } = saveBar;

function discard(): void {
    saveBar.discard();
    clearSelectedPreview();
}

const indexedSections = computed(() =>
    SECTIONS.map((section) => ({
        id: section.id,
        title: trans(`settings.profile.${section.heading}`),
        hasError: saveBar.sectionHasError(section.id),
    })),
);
const sectionTitle = (id: string): string => indexedSections.value.find((section) => section.id === id)?.title ?? '';
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head :title="trans('settings.profile.title')" />

        <SettingsLayout wide>
            <div :class="{ 'lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-8': showsSectionIndex(indexedSections.length) }">
                <FormSectionIndex :sections="indexedSections" :label="trans('forms.sections')" :error-label="trans('forms.has_problem')" />

                <form class="flex max-w-3xl min-w-0 flex-col gap-6" @submit.prevent="submit">
                    <FormSection id="profile" :title="sectionTitle('profile')">
                        <div class="flex items-center gap-4">
                            <Avatar size="lg">
                                <AvatarImage v-if="previewSrc" :src="previewSrc" :alt="`${user.first_name} ${user.last_name}`" />
                                <AvatarFallback>{{ initials }}</AvatarFallback>
                            </Avatar>
                            <div class="grid min-w-0 gap-2">
                                <Label for="photo">{{ trans('settings.profile.photo') }}</Label>
                                <input
                                    id="photo"
                                    ref="photoInput"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="file:bg-secondary file:text-foreground hover:file:bg-secondary/80 block w-full text-sm text-neutral-700 file:mr-4 file:rounded-md file:border-0 file:px-4 file:py-2 file:text-sm file:font-medium"
                                    @change="onPhotoChange"
                                />
                                <p class="text-sm text-neutral-600">{{ trans('settings.profile.photo_hint') }}</p>
                                <Button
                                    v-if="savedPhotoUrl"
                                    type="button"
                                    variant="link"
                                    class="h-auto justify-self-start p-0 text-sm"
                                    @click="removePhoto"
                                >
                                    {{ trans('settings.profile.photo_remove') }}
                                </Button>
                                <InputError :message="errors.photo" />
                                <div class="flex items-center gap-2">
                                    <Checkbox
                                        id="photo_public"
                                        :checked="form.photo_public"
                                        @update:checked="(checked: boolean) => (form.photo_public = checked)"
                                    />
                                    <Label for="photo_public">{{ trans('settings.profile.photo_public') }}</Label>
                                </div>
                                <InputError :message="errors.photo_public" />
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label for="first_name">{{ trans('settings.profile.first_name') }}</Label>
                            <Input id="first_name" v-model="form.first_name" required autocomplete="given-name" />
                            <InputError :message="errors.first_name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="last_name">{{ trans('settings.profile.last_name') }}</Label>
                            <Input id="last_name" v-model="form.last_name" required autocomplete="family-name" />
                            <InputError :message="errors.last_name" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="email">{{ trans('settings.profile.email') }}</Label>
                            <Input id="email" v-model="form.email" type="email" required autocomplete="username" />
                            <InputError :message="errors.email" />
                        </div>

                        <!-- PRD #228: changing the email asks for the current password. -->
                        <div v-if="emailIsChanging" class="grid gap-2">
                            <Label for="current_password">{{ trans('settings.profile.current_password') }}</Label>
                            <PasswordInput id="current_password" v-model="form.current_password" autocomplete="current-password" />
                            <p class="text-sm text-neutral-600">{{ trans('settings.profile.current_password_hint') }}</p>
                            <InputError :message="errors.current_password" />
                        </div>
                    </FormSection>

                    <FormSection id="contact" :title="sectionTitle('contact')">
                        <p class="text-muted-foreground text-sm">{{ trans('settings.profile.contact_description') }}</p>

                        <div class="grid gap-2">
                            <Label for="phone">{{ trans('settings.profile.phone') }}</Label>
                            <Input id="phone" v-model="form.phone" autocomplete="tel" />
                            <InputError :message="errors.phone" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="alternate_phone">{{ trans('settings.profile.alternate_phone') }}</Label>
                            <Input id="alternate_phone" v-model="form.alternate_phone" autocomplete="tel" />
                            <InputError :message="errors.alternate_phone" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="business_phone">{{ trans('settings.profile.business_phone') }}</Label>
                            <Input id="business_phone" v-model="form.business_phone" autocomplete="tel" />
                            <InputError :message="errors.business_phone" />
                        </div>
                    </FormSection>

                    <FormSection id="address" :title="sectionTitle('address')">
                        <div class="grid gap-2">
                            <Label for="address_street">{{ trans('settings.profile.address_street') }}</Label>
                            <Input id="address_street" v-model="form.address_street" autocomplete="street-address" />
                            <InputError :message="errors.address_street" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_city">{{ trans('settings.profile.address_city') }}</Label>
                            <Input id="address_city" v-model="form.address_city" autocomplete="address-level2" />
                            <InputError :message="errors.address_city" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_province">{{ trans('settings.profile.address_province') }}</Label>
                            <Input id="address_province" v-model="form.address_province" autocomplete="address-level1" />
                            <InputError :message="errors.address_province" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_postal_code">{{ trans('settings.profile.address_postal_code') }}</Label>
                            <Input id="address_postal_code" v-model="form.address_postal_code" autocomplete="postal-code" />
                            <InputError :message="errors.address_postal_code" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="address_country">{{ trans('settings.profile.address_country') }}</Label>
                            <Input id="address_country" v-model="form.address_country" autocomplete="country-name" />
                            <InputError :message="errors.address_country" />
                        </div>
                    </FormSection>

                    <FormSection id="membership" :title="sectionTitle('membership')">
                        <dl class="grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1 text-sm">
                            <dt class="text-muted-foreground">{{ trans('settings.profile.paid_through_year') }}</dt>
                            <dd>{{ membership.paid_through_year ?? '—' }}</dd>
                            <dt class="text-muted-foreground">{{ trans('settings.profile.renewal_year') }}</dt>
                            <dd>
                                {{ membership.renewal_year ?? '—' }}
                                <span v-if="membership.payment_pending" class="text-muted-foreground">
                                    ({{ trans('settings.profile.payment_pending') }})
                                </span>
                            </dd>
                            <dt class="text-muted-foreground">{{ trans('settings.profile.last_award_year') }}</dt>
                            <dd>{{ membership.last_award_year ?? '—' }}</dd>
                        </dl>

                        <div class="grid gap-2">
                            <Label for="membership_expiry">{{ trans('settings.profile.membership_expiry') }}</Label>
                            <Input id="membership_expiry" v-model="form.membership_expiry" type="date" :disabled="form.membership_lifetime" />
                            <InputError :message="errors.membership_expiry" />
                        </div>

                        <div class="flex items-center gap-2">
                            <Checkbox id="membership_lifetime" :checked="form.membership_lifetime" @update:checked="toggleLifetime" />
                            <Label for="membership_lifetime">{{ trans('settings.profile.membership_lifetime') }}</Label>
                        </div>
                        <InputError :message="errors.membership_lifetime" />
                    </FormSection>

                    <FormSaveBar
                        :save-label="trans('forms.save_changes')"
                        :discard-label="trans('forms.discard')"
                        :processing="form.processing"
                        :read-only="!can.update"
                        @discard="discard"
                    >
                        <template #status>
                            <p v-if="errorCount > 0" class="text-destructive text-sm font-medium" role="status">
                                {{ transChoice('forms.problems', errorCount, { count: String(errorCount) }) }}
                            </p>
                            <p v-else-if="form.recentlySuccessful" class="text-muted-foreground text-sm" role="status">
                                {{ trans('forms.saved') }}
                            </p>
                        </template>
                    </FormSaveBar>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
