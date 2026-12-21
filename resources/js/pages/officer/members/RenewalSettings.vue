<script setup lang="ts">
// Renewal settings (#937, ADR-0038 §9): the one row member administration sets once a year to run
// the Renewal. The show flag and year, then the Active and Sustaining series (send date, the
// optional opening message (#1233), two reminder texts; Sustaining also an attachment), then the external addresses, one per line. The save
// goes as a POST with `_method=PUT`, so an attachment can ride along. A long form (#1105, spec
// #1100): section index from `lg` and the full Save bar through useSaveBar.
import FormSaveBar from '@/components/FormSaveBar.vue';
import FormSection from '@/components/FormSection.vue';
import FormSectionIndex from '@/components/FormSectionIndex.vue';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useSaveBar } from '@/composables/useSaveBar';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateOnly } from '@/lib/dates';
import { showsSectionIndex } from '@/lib/formSectionIndex';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    settings: {
        show_renewal: boolean;
        renewal_year: number | null;
        active_send_date: string | null;
        sustaining_send_date: string | null;
        active_opening_message: string | null;
        sustaining_opening_message: string | null;
        active_message_1: string | null;
        active_message_2: string | null;
        sustaining_message_1: string | null;
        sustaining_message_2: string | null;
        external_addresses: string[];
        attachment: string | null;
    };
    counts: { renewed: number; paid: number } | null;
    lastUpdated: { name: string; date: string } | null;
}>();

const page = usePage<SharedData>();

const title = computed(() => trans('renewal_settings.title'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('records.members'), href: route('officer.members') },
    { title: title.value, href: route('officer.members.renewal') },
]);

const savedValues = () => ({
    _method: 'put',
    show_renewal: props.settings.show_renewal,
    renewal_year: props.settings.renewal_year === null ? '' : String(props.settings.renewal_year),
    active_send_date: props.settings.active_send_date ?? '',
    sustaining_send_date: props.settings.sustaining_send_date ?? '',
    active_opening_message: props.settings.active_opening_message ?? '',
    sustaining_opening_message: props.settings.sustaining_opening_message ?? '',
    active_message_1: props.settings.active_message_1 ?? '',
    active_message_2: props.settings.active_message_2 ?? '',
    sustaining_message_1: props.settings.sustaining_message_1 ?? '',
    sustaining_message_2: props.settings.sustaining_message_2 ?? '',
    external_addresses: [...props.settings.external_addresses] as readonly string[],
    sustaining_attachment: null as File | null,
});
const form = useForm(savedValues());

// The addresses box is free text; the form holds its trimmed, non-blank lines, so a stray blank
// line is no change and the count matches what Save sends.
const addresses = ref(props.settings.external_addresses.join('\n'));
watch(addresses, (text) => {
    form.external_addresses = text
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== '');
});

const SECTIONS = [
    { id: 'renewal', fields: ['show_renewal', 'renewal_year'] },
    { id: 'active', fields: ['active_send_date', 'active_opening_message', 'active_message_1', 'active_message_2'] },
    {
        id: 'sustaining',
        fields: ['sustaining_send_date', 'sustaining_opening_message', 'sustaining_message_1', 'sustaining_message_2', 'sustaining_attachment'],
    },
    { id: 'external', fields: ['external_addresses'] },
] as const;

// The Save bar (#1105): the unsaved count, Discard, the error count and each section's error dot.
const saveBar = useSaveBar(form, { baseline: savedValues, sections: () => SECTIONS });
const { unsavedCount, errorCount, fieldError, sectionHasError } = saveBar;

const indexedSections = computed(() =>
    SECTIONS.map((section) => ({ id: section.id, title: trans(`renewal_settings.section.${section.id}`), hasError: sectionHasError(section.id) })),
);

// Bumped after a save or Discard, so the file input remounts empty.
const fileKey = ref(0);

// The box and the file input sit outside the form's data; put both back with it.
const resetExtras = () => {
    addresses.value = form.external_addresses.join('\n');
    fileKey.value++;
};

const discard = () => {
    saveBar.discard();
    resetExtras();
};

const onPick = (event: Event) => {
    form.sustaining_attachment = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const submit = () => {
    form.post(route('renewal-settings.update'), {
        preserveScroll: true,
        preserveState: true,
        // The baseline is what the server now holds; the box and the file input follow it.
        onSuccess: () => saveBar.saved().then(resetExtras),
    });
};
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <h1 class="text-rom-ink text-2xl font-semibold">{{ title }}</h1>

            <ul v-if="counts" class="flex flex-col gap-1 text-base">
                <li>{{ trans('renewal_settings.counts.renewed', { count: String(counts.renewed), year: String(settings.renewal_year) }) }}</li>
                <li>{{ trans('renewal_settings.counts.paid', { count: String(counts.paid), year: String(settings.renewal_year) }) }}</li>
            </ul>

            <div :class="{ 'lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-8': showsSectionIndex(indexedSections.length) }">
                <FormSectionIndex :sections="indexedSections" :label="trans('forms.sections')" :error-label="trans('forms.has_problem')" />

                <form class="flex max-w-3xl min-w-0 flex-col gap-6" @submit.prevent="submit">
                    <FormSection id="renewal" :title="trans('renewal_settings.section.renewal')">
                        <div class="flex items-center gap-2">
                            <Checkbox id="show_renewal" v-model:checked="form.show_renewal" />
                            <Label for="show_renewal">{{ trans('renewal_settings.field.show_renewal') }}</Label>
                        </div>
                        <InputError :message="form.errors.show_renewal" />
                        <div class="flex max-w-40 flex-col gap-1.5">
                            <Label for="renewal_year">{{ trans('renewal_settings.field.renewal_year') }}</Label>
                            <Input id="renewal_year" v-model="form.renewal_year" type="number" min="2000" max="2100" required />
                            <InputError :message="form.errors.renewal_year" />
                        </div>
                    </FormSection>

                    <FormSection id="active" :title="trans('renewal_settings.section.active')">
                        <div class="flex max-w-52 flex-col gap-1.5">
                            <Label for="active_send_date">{{ trans('renewal_settings.field.send_date') }}</Label>
                            <Input
                                id="active_send_date"
                                v-model="form.active_send_date"
                                type="date"
                                required
                                aria-describedby="active_send_date_hint"
                            />
                            <p id="active_send_date_hint" class="text-muted-foreground text-sm">
                                {{ trans('renewal_settings.field.send_date_hint') }}
                            </p>
                            <InputError :message="form.errors.active_send_date" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="active_opening_message">{{ trans('renewal_settings.field.opening_message') }}</Label>
                            <p id="active_opening_message_hint" class="text-muted-foreground text-sm">
                                {{ trans('renewal_settings.field.opening_message_hint') }}
                            </p>
                            <Textarea
                                id="active_opening_message"
                                v-model="form.active_opening_message"
                                rows="5"
                                aria-describedby="active_opening_message_hint"
                            />
                            <InputError :message="form.errors.active_opening_message" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="active_message_1">{{ trans('renewal_settings.field.message_1') }}</Label>
                            <Textarea id="active_message_1" v-model="form.active_message_1" rows="5" required />
                            <InputError :message="form.errors.active_message_1" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="active_message_2">{{ trans('renewal_settings.field.message_2') }}</Label>
                            <Textarea id="active_message_2" v-model="form.active_message_2" rows="5" required />
                            <InputError :message="form.errors.active_message_2" />
                        </div>
                    </FormSection>

                    <FormSection id="sustaining" :title="trans('renewal_settings.section.sustaining')">
                        <div class="flex max-w-52 flex-col gap-1.5">
                            <Label for="sustaining_send_date">{{ trans('renewal_settings.field.send_date') }}</Label>
                            <Input
                                id="sustaining_send_date"
                                v-model="form.sustaining_send_date"
                                type="date"
                                required
                                aria-describedby="sustaining_send_date_hint"
                            />
                            <p id="sustaining_send_date_hint" class="text-muted-foreground text-sm">
                                {{ trans('renewal_settings.field.send_date_hint') }}
                            </p>
                            <InputError :message="form.errors.sustaining_send_date" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="sustaining_opening_message">{{ trans('renewal_settings.field.opening_message') }}</Label>
                            <p id="sustaining_opening_message_hint" class="text-muted-foreground text-sm">
                                {{ trans('renewal_settings.field.opening_message_hint') }}
                            </p>
                            <Textarea
                                id="sustaining_opening_message"
                                v-model="form.sustaining_opening_message"
                                rows="5"
                                aria-describedby="sustaining_opening_message_hint"
                            />
                            <InputError :message="form.errors.sustaining_opening_message" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="sustaining_message_1">{{ trans('renewal_settings.field.message_1') }}</Label>
                            <Textarea id="sustaining_message_1" v-model="form.sustaining_message_1" rows="5" required />
                            <InputError :message="form.errors.sustaining_message_1" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="sustaining_message_2">{{ trans('renewal_settings.field.message_2') }}</Label>
                            <Textarea id="sustaining_message_2" v-model="form.sustaining_message_2" rows="5" required />
                            <InputError :message="form.errors.sustaining_message_2" />
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <Label for="sustaining_attachment">{{ trans('renewal_settings.field.attachment') }}</Label>
                            <p v-if="settings.attachment" class="text-sm">
                                <a
                                    :href="route('officer.members.renewal.attachment')"
                                    class="text-rom-slate decoration-rom-slate/40 hover:text-rom-slate-700 underline underline-offset-4"
                                    >{{ settings.attachment }}</a
                                >
                            </p>
                            <Input id="sustaining_attachment" :key="fileKey" type="file" @change="onPick" />
                            <InputError :message="form.errors.sustaining_attachment" />
                        </div>
                    </FormSection>

                    <FormSection id="external" :title="trans('renewal_settings.section.external')">
                        <div class="flex flex-col gap-1.5">
                            <Label for="external_addresses">{{ trans('renewal_settings.field.external_addresses') }}</Label>
                            <Textarea id="external_addresses" v-model="addresses" rows="3" autocomplete="off" />
                            <InputError :message="fieldError('external_addresses')" />
                        </div>
                    </FormSection>

                    <FormSaveBar
                        :save-label="trans('forms.save_changes')"
                        :discard-label="trans('forms.discard')"
                        :processing="form.processing"
                        :last-changed="
                            lastUpdated
                                ? trans('forms.last_changed', { name: lastUpdated.name, date: formatDateOnly(lastUpdated.date, page.props.locale) })
                                : null
                        "
                        @discard="discard"
                    >
                        <template #status>
                            <p v-if="errorCount > 0" class="text-destructive text-sm font-medium" role="status">
                                {{ transChoice('forms.problems', errorCount, { count: String(errorCount) }) }}
                            </p>
                            <p v-else-if="unsavedCount > 0" class="text-sm font-semibold" role="status">
                                {{ transChoice('forms.unsaved', unsavedCount, { count: String(unsavedCount) }) }}
                            </p>
                            <p v-else-if="form.recentlySuccessful" class="text-muted-foreground text-sm" role="status">
                                {{ trans('forms.saved') }}
                            </p>
                        </template>
                    </FormSaveBar>
                </form>
            </div>
        </div>
    </AppLayout>
</template>
