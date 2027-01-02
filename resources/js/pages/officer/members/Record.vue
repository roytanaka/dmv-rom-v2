<script setup lang="ts">
// The Member record (#917, ADR-0038 §3): the Records office's page for one Member. One form, one
// PATCH, one Save, built on the DMV Settings cards. Category, status date and last sign-in are
// shown, never edited: Category moves through a Category history entry, added and removed in its
// own section with its own POST (#920). Notes are a log: the page shows it and takes a new line,
// which the server dates and signs. Languages and board positions sit in their own rows and save
// on their own (#918), so they keep their own forms.
import BoardPositionsEditor from '@/components/BoardPositionsEditor.vue';
import FormSaveBar from '@/components/FormSaveBar.vue';
import FormSection from '@/components/FormSection.vue';
import FormSectionIndex from '@/components/FormSectionIndex.vue';
import { useSaveBar } from '@/composables/useSaveBar';
import InputError from '@/components/InputError.vue';
import MemberHoursMatrix from '@/components/MemberHoursMatrix.vue';
import MemberLanguagesEditor, { type MemberLanguage } from '@/components/MemberLanguagesEditor.vue';
import StandingBadge from '@/components/StandingBadge.vue';
import TextLink from '@/components/TextLink.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect, type NativeSelectValue } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateOnly } from '@/lib/dates';
import { showsSectionIndex } from '@/lib/formSectionIndex';
import { type BreadcrumbItem, type MemberHours, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { PhCheckCircle, PhCircle, PhX } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const LINES = {
    identity: ['first_name', 'last_name', 'email'],
    contact: ['phone', 'alternate_phone', 'business_phone'],
    address: ['address_street', 'address_city', 'address_province', 'address_postal_code', 'address_country'],
    emergency: ['emergency_contact', 'emergency_contact_number'],
} as const;
const AWARD_YEARS = ['entry_year', 'last_award_year', 'next_award_year'] as const;
const RENEWAL_YEARS = ['code_of_conduct_year', 'renewal_year'] as const;
const BACKGROUND_TEXTS = ['volunteer_experience', 'past_experience', 'education'] as const;

// Every section in page order, each with the fields whose errors put a dot on its index entry.
// Standing, Member hours and Groups are read only; Category history, Languages and Board positions
// save as you go, outside the main form.
const SECTIONS: readonly { id: string; titleKey: string; fields: readonly string[] }[] = [
    { id: 'standing', titleKey: 'records.section.standing', fields: [] },
    { id: 'category-history', titleKey: 'records.history.title', fields: [] },
    { id: 'member-hours', titleKey: 'records.hours.title', fields: [] },
    ...Object.entries(LINES).map(([id, fields]) => ({ id, titleKey: `records.section.${id}`, fields })),
    { id: 'rom', titleKey: 'records.section.rom', fields: ['membership_number', 'membership_expiry', 'membership_lifetime', 'newsletter_opt_in'] },
    { id: 'dues', titleKey: 'records.section.dues', fields: ['amount_paid', 'paid_through_year', 'fee_category'] },
    { id: 'awards', titleKey: 'records.section.awards', fields: [...AWARD_YEARS, 'service_awards', 'other_awards'] },
    { id: 'renewal', titleKey: 'records.section.renewal', fields: [...RENEWAL_YEARS, 'renewal_status'] },
    { id: 'background', titleKey: 'records.section.background', fields: ['mentor_name', ...BACKGROUND_TEXTS] },
    { id: 'languages', titleKey: 'records.section.languages', fields: [] },
    { id: 'notes', titleKey: 'records.section.notes', fields: ['new_note'] },
    { id: 'groups', titleKey: 'records.section.groups', fields: [] },
    { id: 'board', titleKey: 'records.section.board', fields: [] },
];

interface RecordMember {
    id: number;
    first_name: string;
    last_name: string;
    email: string | null;
    phone: string | null;
    alternate_phone: string | null;
    business_phone: string | null;
    standing: string;
    groups: { name: string; slug: string; roles: string[] }[];
    address: { street: string | null; city: string | null; province: string | null; postal_code: string | null; country: string | null };
    membership_number: string | null;
    membership_expiry: string | null;
    membership_lifetime: boolean | null;
    amount_paid: string | null;
    paid_through_year: number | null;
    fee_category: string | null;
    entry_year: number | null;
    service_awards: string[] | null;
    last_award_year: number | null;
    next_award_year: number | null;
    other_awards: string | null;
    emergency_contact: string | null;
    emergency_contact_number: string | null;
    newsletter_opt_in: boolean | null;
    status_date: string | null;
    code_of_conduct_year: number | null;
    renewal_year: number | null;
    renewal_status: string | null;
    mentor_name: string | null;
    volunteer_experience: string | null;
    past_experience: string | null;
    education: string | null;
    notes: string | null;
    last_sign_in_at: string | null;
    departure_reason: string | null;
    languages: MemberLanguage[];
    board_positions: { id: number; position: string; years: string | null }[];
}

const props = defineProps<{
    member: RecordMember;
    feeCategories: { code: string; name: string; amount: string }[];
    serviceAwards: { code: string; years: number }[];
    boardPositionSuggestions: string[];
    signInsCount: number;
    // The renewal form's placements, read here as plain data (#1283). `text` is a value that held
    // no placements to list: older plain text, or markup with its tags removed.
    renewalPlacements: {
        placements: { items: { name: string; position: string; confirmed: boolean }[]; text: string | null };
        other: { items: { name: string; position: string }[]; texts: string[]; text: string | null };
    };
    lastUpdated: { name: string; date: string } | null;
    categoryHistory: { id: number; category: string; date: string; departure_reason: string | null }[];
    memberHours: MemberHours;
    categories: string[];
    departureReasons: string[];
}>();

const page = usePage<SharedData>();

const fullName = computed(() => `${props.member.first_name} ${props.member.last_name}`);

// `computed` so the labels survive a full-page locale switch (the messages load async).
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('records.members'), href: route('officer.members') },
    { title: fullName.value, href: '#' },
]);

// The record as the server holds it, in the form's shape: the form's start and the Save bar's baseline.
const savedValues = () => ({
    first_name: props.member.first_name,
    last_name: props.member.last_name,
    email: props.member.email ?? '',
    phone: props.member.phone ?? '',
    alternate_phone: props.member.alternate_phone ?? '',
    business_phone: props.member.business_phone ?? '',
    address_street: props.member.address.street ?? '',
    address_city: props.member.address.city ?? '',
    address_province: props.member.address.province ?? '',
    address_postal_code: props.member.address.postal_code ?? '',
    address_country: props.member.address.country ?? '',
    membership_number: props.member.membership_number ?? '',
    membership_expiry: props.member.membership_expiry ?? '',
    membership_lifetime: props.member.membership_lifetime ?? false,
    amount_paid: props.member.amount_paid ?? '',
    paid_through_year: props.member.paid_through_year ?? ('' as number | ''),
    fee_category: props.member.fee_category ?? '',
    entry_year: props.member.entry_year ?? ('' as number | ''),
    service_awards: props.member.service_awards ?? [],
    last_award_year: props.member.last_award_year ?? ('' as number | ''),
    next_award_year: props.member.next_award_year ?? ('' as number | ''),
    other_awards: props.member.other_awards ?? '',
    emergency_contact: props.member.emergency_contact ?? '',
    emergency_contact_number: props.member.emergency_contact_number ?? '',
    newsletter_opt_in: props.member.newsletter_opt_in ?? false,
    code_of_conduct_year: props.member.code_of_conduct_year ?? ('' as number | ''),
    renewal_year: props.member.renewal_year ?? ('' as number | ''),
    renewal_status: props.member.renewal_status ?? '',
    mentor_name: props.member.mentor_name ?? '',
    volunteer_experience: props.member.volunteer_experience ?? '',
    past_experience: props.member.past_experience ?? '',
    education: props.member.education ?? '',
    new_note: '',
});

const form = useForm(savedValues());

// An instant, read in the org timezone like every other instant in the app.
const lastSignIn = computed(() =>
    props.member.last_sign_in_at
        ? new Intl.DateTimeFormat(page.props.locale, { dateStyle: 'medium', timeStyle: 'short', timeZone: page.props.timezone }).format(
              new Date(props.member.last_sign_in_at),
          )
        : null,
);

const toggleLifetime = (checked: boolean) => {
    form.membership_lifetime = checked;
    if (checked) {
        form.membership_expiry = '';
    }
};

const awardLabel = (code: string) => {
    const award = props.serviceAwards.find((candidate) => candidate.code === code);

    return award ? trans('records.award_years', { years: String(award.years) }) : code;
};

const awardsToOffer = computed(() => props.serviceAwards.filter((award) => !form.service_awards.includes(award.code)));

// As the Legacy app's picker: choosing an award appends it and the picker returns to blank.
const awardToAdd = ref('');
watch(awardToAdd, (code) => {
    if (code !== '') {
        form.service_awards = [...form.service_awards, code];
        awardToAdd.value = '';
    }
});

const removeAward = (code: string) => {
    form.service_awards = form.service_awards.filter((held) => held !== code);
};

// As the Legacy app's helper, a last award year the admin types plans the next one, live. The server
// applies the same rule, so the next year is sent only once the admin has typed over it. Only
// typing plans it: Discard and a save put both years back as stored, whatever their gap.
const nextAwardOverridden = ref(false);
const onAwardYearInput = (field: (typeof AWARD_YEARS)[number], event: Event) => {
    if (field === 'next_award_year') {
        nextAwardOverridden.value = true;
    }
    const year = (event.target as HTMLInputElement).value;
    if (field === 'last_award_year' && year !== '' && !nextAwardOverridden.value) {
        form.next_award_year = Number(year) + 5;
    }
};
form.transform(({ next_award_year, ...fields }) => (nextAwardOverridden.value ? { ...fields, next_award_year } : fields));

// The yearly update, as the Legacy app's helper: a blank year stays blank.
const addPaidYear = () => {
    if (form.paid_through_year !== '') {
        form.paid_through_year = Number(form.paid_through_year) + 1;
    }
};

// A new Category history entry (#920): its own form and POST, so the record's Save is untouched.
// Like Languages and Board positions, every history visit keeps page state, so unsaved edits
// elsewhere on the record survive (#1102); the Standing card reads the fresh props.
const stayOnPage = { preserveScroll: true, preserveState: true };
const entry = useForm({ category: '', date: '', departure_reason: '' });
const needsReason = computed(() => entry.category === 'resigned' || entry.category === 'withdrawn');

const addEntry = () => {
    entry
        .transform((data) => ({ ...data, departure_reason: needsReason.value ? data.departure_reason : null }))
        .post(route('members.category-changes.store', { member: props.member.id }), {
            ...stayOnPage,
            onSuccess: () => entry.reset(),
        });
};

const removeEntry = (id: number) => {
    router.delete(route('members.category-changes.destroy', { member: props.member.id, categoryChange: id }), stayOnPage);
};

// Activation may set the next award year on the server. Take it, and move its baseline with it, so
// a later Save keeps it and it never counts as an unsaved change.
watch(
    () => props.member.next_award_year,
    (year) => {
        form.next_award_year = year ?? '';
        saveBar.adopt({ next_award_year: form.next_award_year });
    },
);

// Member hours (#1151): another fiscal year reloads only the hours, so unsaved edits stay put.
const pickFiscalYear = (year: NativeSelectValue) => {
    router.reload({ data: { fy: year }, only: ['memberHours'] });
};

// Category is read only, so its Change link leads to the add form (#1188). It replaces the browser's
// own jump, which would take the focus away from the field again.
const goToCategoryForm = () => {
    document.getElementById('category-history')?.scrollIntoView();
    document.getElementById('history_category')?.focus({ preventScroll: true });
};

// The Reinstate marker is history only; every other entry is a Category.
const historyLabel = (category: string) => (category === 'reinstate' ? trans('records.history.reinstate') : trans(`member.standing.${category}`));

// The Save bar (#1103, spec #1100): the unsaved count over the main form's fields (a typed note is
// one), Discard, the error count and each section's error dot. The save-as-you-go lists are not
// fields of the form, so they never count.
const saveBar = useSaveBar(form, { baseline: savedValues, sections: () => SECTIONS });
const { errorCount, unsavedCount } = saveBar;

// Back to the saved values, the next award year planned again from the last.
const discard = () => {
    saveBar.discard();
    nextAwardOverridden.value = false;
};

const indexedSections = computed(() =>
    SECTIONS.map((section) => ({ id: section.id, title: trans(section.titleKey), hasError: saveBar.sectionHasError(section.id) })),
);

const lastChangedLine = computed(() =>
    props.lastUpdated
        ? trans('forms.last_changed', { name: props.lastUpdated.name, date: formatDateOnly(props.lastUpdated.date, page.props.locale) })
        : null,
);

const save = () => {
    form.patch(route('members.record.update', { member: props.member.id }), {
        preserveScroll: true,
        preserveState: true,
        // The baseline is what the server now holds; the note box empties with it.
        onSuccess: () => {
            nextAwardOverridden.value = false;
            saveBar.saved();
        },
    });
};
</script>

<template>
    <Head :title="fullName" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <header class="flex flex-col gap-1">
                <p class="text-muted-foreground text-sm">{{ trans('records.title') }}</p>
                <h1 class="text-rom-ink text-2xl font-semibold">{{ fullName }}</h1>
            </header>

            <div :class="{ 'lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-8': showsSectionIndex(indexedSections.length) }">
                <FormSectionIndex :sections="indexedSections" :label="trans('forms.sections')" :error-label="trans('forms.has_problem')" />

                <div class="flex max-w-3xl min-w-0 flex-col gap-6">
                    <FormSection id="standing" :title="trans('records.section.standing')">
                        <dl class="grid grid-cols-[max-content_1fr] items-center gap-x-4 gap-y-2 text-sm">
                            <dt class="text-muted-foreground">{{ trans('records.field.category') }}</dt>
                            <dd class="flex flex-wrap items-center gap-3">
                                <StandingBadge :standing="member.standing" />
                                <TextLink href="#category-history" @click.prevent="goToCategoryForm">{{ trans('records.history.change') }}</TextLink>
                            </dd>
                            <template v-if="member.status_date">
                                <dt class="text-muted-foreground">{{ trans('records.field.status_date') }}</dt>
                                <dd>{{ formatDateOnly(member.status_date, page.props.locale) }}</dd>
                            </template>
                            <template v-if="member.last_sign_in_at">
                                <dt class="text-muted-foreground">{{ trans('records.field.last_sign_in_at') }}</dt>
                                <dd>{{ lastSignIn }}</dd>
                            </template>
                            <dt class="text-muted-foreground">{{ trans('records.field.sign_ins_count') }}</dt>
                            <dd>{{ signInsCount }}</dd>
                            <template v-if="member.departure_reason">
                                <dt class="text-muted-foreground">{{ trans('records.history.departure_reason') }}</dt>
                                <dd>{{ trans(`member.departure_reason.${member.departure_reason}`) }}</dd>
                            </template>
                        </dl>
                    </FormSection>

                    <FormSection id="category-history" :title="trans('records.history.title')">
                        <p class="text-muted-foreground text-sm">{{ trans('forms.saves_as_you_go') }}</p>
                        <form class="grid gap-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end" @submit.prevent="addEntry">
                            <div class="grid gap-2">
                                <Label for="history_category">{{ trans('records.history.category') }}</Label>
                                <NativeSelect id="history_category" v-model="entry.category">
                                    <option value="" disabled>{{ trans('records.history.choose') }}</option>
                                    <option v-for="category in categories" :key="category" :value="category">
                                        {{ trans(`member.standing.${category}`) }}
                                    </option>
                                </NativeSelect>
                                <InputError :message="entry.errors.category" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="history_date">{{ trans('records.history.date') }}</Label>
                                <Input id="history_date" v-model="entry.date" type="date" />
                                <InputError :message="entry.errors.date" />
                            </div>
                            <div class="grid gap-2">
                                <template v-if="needsReason">
                                    <Label for="history_reason">{{ trans('records.history.departure_reason') }}</Label>
                                    <NativeSelect id="history_reason" v-model="entry.departure_reason">
                                        <option value="" disabled>{{ trans('records.history.choose') }}</option>
                                        <option v-for="reason in departureReasons" :key="reason" :value="reason">
                                            {{ trans(`member.departure_reason.${reason}`) }}
                                        </option>
                                    </NativeSelect>
                                    <InputError :message="entry.errors.departure_reason" />
                                </template>
                            </div>
                            <Button type="submit" variant="outline" :disabled="entry.processing">{{ trans('records.history.add') }}</Button>
                        </form>

                        <Table v-if="categoryHistory.length">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{{ trans('records.history.category') }}</TableHead>
                                    <TableHead>{{ trans('records.history.date') }}</TableHead>
                                    <TableHead class="hidden sm:table-cell">{{ trans('records.history.departure_reason') }}</TableHead>
                                    <TableHead class="w-12"
                                        ><span class="sr-only">{{ trans('records.history.remove') }}</span></TableHead
                                    >
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="change in categoryHistory" :key="change.id">
                                    <TableCell>{{ historyLabel(change.category) }}</TableCell>
                                    <TableCell>{{ formatDateOnly(change.date, page.props.locale) }}</TableCell>
                                    <TableCell class="hidden sm:table-cell">
                                        {{ change.departure_reason ? trans(`member.departure_reason.${change.departure_reason}`) : '' }}
                                    </TableCell>
                                    <TableCell class="text-right">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="trans('records.history.remove')"
                                            @click="removeEntry(change.id)"
                                        >
                                            <PhX aria-hidden="true" />
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                        <p v-else class="text-muted-foreground text-sm">{{ trans('records.history.empty') }}</p>
                    </FormSection>

                    <FormSection id="member-hours" :title="trans('records.hours.title')">
                        <div class="grid max-w-xs gap-2">
                            <Label for="member_hours_year">{{ trans('records.hours.fiscal_year') }}</Label>
                            <NativeSelect id="member_hours_year" :model-value="String(memberHours.fiscalYear)" @update:model-value="pickFiscalYear">
                                <option v-for="year in memberHours.fiscalYears" :key="year" :value="String(year)">
                                    {{ trans('records.hours.year', { year: String(year) }) }}
                                </option>
                            </NativeSelect>
                        </div>
                        <MemberHoursMatrix :months="memberHours.months" :groups="memberHours.groups">
                            <template #empty>
                                <p class="text-muted-foreground text-sm">{{ trans('records.hours.empty') }}</p>
                            </template>
                        </MemberHoursMatrix>
                    </FormSection>

                    <form class="flex flex-col gap-6" @submit.prevent="save">
                        <FormSection
                            v-for="(fields, section) in LINES"
                            :id="section"
                            :key="section"
                            :title="trans(`records.section.${section}`)"
                            layout="grid gap-4 sm:grid-cols-2"
                        >
                            <div v-for="field in fields" :key="field" class="grid gap-2">
                                <Label :for="field">{{ trans(`records.field.${field}`) }}</Label>
                                <Input :id="field" v-model="form[field]" :type="field === 'email' ? 'email' : 'text'" />
                                <InputError :message="form.errors[field]" />
                            </div>
                        </FormSection>

                        <FormSection id="rom" :title="trans('records.section.rom')" layout="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="membership_number">{{ trans('records.field.membership_number') }}</Label>
                                <Input id="membership_number" v-model="form.membership_number" />
                                <InputError :message="form.errors.membership_number" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="membership_expiry">{{ trans('records.field.membership_expiry') }}</Label>
                                <Input id="membership_expiry" v-model="form.membership_expiry" type="date" :disabled="form.membership_lifetime" />
                                <InputError :message="form.errors.membership_expiry" />
                            </div>
                            <div class="flex items-center gap-2">
                                <Checkbox id="membership_lifetime" :checked="form.membership_lifetime" @update:checked="toggleLifetime" />
                                <Label for="membership_lifetime">{{ trans('records.field.membership_lifetime') }}</Label>
                            </div>
                            <div class="flex items-center gap-2">
                                <Checkbox
                                    id="newsletter_opt_in"
                                    :checked="form.newsletter_opt_in"
                                    @update:checked="(checked: boolean) => (form.newsletter_opt_in = checked)"
                                />
                                <Label for="newsletter_opt_in">{{ trans('records.field.newsletter_opt_in') }}</Label>
                            </div>
                        </FormSection>

                        <FormSection id="dues" :title="trans('records.section.dues')" layout="grid gap-4 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="amount_paid">{{ trans('records.field.amount_paid') }}</Label>
                                <Input id="amount_paid" v-model="form.amount_paid" type="number" step="0.01" min="0" />
                                <InputError :message="form.errors.amount_paid" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="paid_through_year">{{ trans('records.field.paid_through_year') }}</Label>
                                <div class="flex gap-2">
                                    <Input id="paid_through_year" v-model="form.paid_through_year" type="number" />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        :aria-label="trans('records.paid_through_add_year')"
                                        :disabled="form.paid_through_year === ''"
                                        @click="addPaidYear"
                                    >
                                        +1
                                    </Button>
                                </div>
                                <InputError :message="form.errors.paid_through_year" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="fee_category">{{ trans('records.field.fee_category') }}</Label>
                                <NativeSelect id="fee_category" v-model="form.fee_category">
                                    <option value="">{{ trans('records.none') }}</option>
                                    <option v-for="fee in feeCategories" :key="fee.code" :value="fee.code">{{ fee.name }}</option>
                                </NativeSelect>
                                <InputError :message="form.errors.fee_category" />
                            </div>
                        </FormSection>

                        <FormSection id="awards" :title="trans('records.section.awards')" layout="grid gap-4 sm:grid-cols-3">
                            <div v-for="field in AWARD_YEARS" :key="field" class="grid gap-2">
                                <Label :for="field">{{ trans(`records.field.${field}`) }}</Label>
                                <Input :id="field" v-model="form[field]" type="number" @input="onAwardYearInput(field, $event)" />
                                <InputError :message="form.errors[field]" />
                            </div>
                            <div class="grid gap-2 sm:col-span-3">
                                <p class="text-sm font-medium">{{ trans('records.field.service_awards') }}</p>
                                <ul v-if="form.service_awards.length" class="flex flex-wrap gap-2">
                                    <li v-for="code in form.service_awards" :key="code">
                                        <Badge variant="secondary" class="gap-1">
                                            {{ awardLabel(code) }}
                                            <button
                                                type="button"
                                                :aria-label="trans('records.remove_award', { award: awardLabel(code) })"
                                                @click="removeAward(code)"
                                            >
                                                <PhX class="size-3" aria-hidden="true" />
                                            </button>
                                        </Badge>
                                    </li>
                                </ul>
                                <p v-else class="text-muted-foreground text-sm">{{ trans('records.no_awards') }}</p>
                                <InputError :message="form.errors.service_awards" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="new_award">{{ trans('records.add_award') }}</Label>
                                <NativeSelect id="new_award" v-model="awardToAdd">
                                    <option value="">{{ trans('records.none') }}</option>
                                    <option v-for="award in awardsToOffer" :key="award.code" :value="award.code">{{ awardLabel(award.code) }}</option>
                                </NativeSelect>
                            </div>
                            <div class="grid gap-2 sm:col-span-3">
                                <Label for="other_awards">{{ trans('records.field.other_awards') }}</Label>
                                <Input id="other_awards" v-model="form.other_awards" />
                                <InputError :message="form.errors.other_awards" />
                            </div>
                        </FormSection>

                        <FormSection id="renewal" :title="trans('records.section.renewal')" layout="grid gap-4 sm:grid-cols-3">
                            <div v-for="field in RENEWAL_YEARS" :key="field" class="grid gap-2">
                                <Label :for="field">{{ trans(`records.field.${field}`) }}</Label>
                                <Input :id="field" v-model="form[field]" type="number" />
                                <InputError :message="form.errors[field]" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="renewal_status">{{ trans('records.field.renewal_status') }}</Label>
                                <Input id="renewal_status" v-model="form.renewal_status" />
                                <InputError :message="form.errors.renewal_status" />
                            </div>
                            <p class="text-muted-foreground text-sm sm:col-span-3">{{ trans('records.placements.read_only') }}</p>
                            <div class="grid gap-2 sm:col-span-3" data-test="renewal-placements">
                                <h3 class="text-sm font-medium">{{ trans('records.field.renewal_placements') }}</h3>
                                <Table v-if="renewalPlacements.placements.items.length">
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>{{ trans('records.placements.placement') }}</TableHead>
                                            <TableHead>{{ trans('records.placements.position') }}</TableHead>
                                            <TableHead>{{ trans('records.placements.confirmed') }}</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        <TableRow v-for="(item, index) in renewalPlacements.placements.items" :key="index">
                                            <TableCell>{{ item.name }}</TableCell>
                                            <TableCell>{{ item.position }}</TableCell>
                                            <TableCell>
                                                <span class="inline-flex items-center gap-1.5">
                                                    <PhCheckCircle v-if="item.confirmed" class="text-success size-4 shrink-0" aria-hidden="true" />
                                                    <PhCircle v-else class="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                                                    {{ trans(item.confirmed ? 'records.placements.confirmed' : 'records.placements.not_confirmed') }}
                                                </span>
                                            </TableCell>
                                        </TableRow>
                                    </TableBody>
                                </Table>
                                <p v-else-if="renewalPlacements.placements.text" class="text-sm whitespace-pre-line">
                                    {{ renewalPlacements.placements.text }}
                                </p>
                                <p v-else class="text-muted-foreground text-sm">{{ trans('records.placements.none') }}</p>
                            </div>
                            <div class="grid gap-2 sm:col-span-3" data-test="renewal-other">
                                <h3 class="text-sm font-medium">{{ trans('records.field.renewal_other') }}</h3>
                                <ul v-if="renewalPlacements.other.items.length || renewalPlacements.other.texts.length" class="grid gap-1 text-sm">
                                    <li v-for="(item, index) in renewalPlacements.other.items" :key="`item-${index}`">
                                        {{ item.name }} <span class="text-muted-foreground">· {{ item.position }}</span>
                                    </li>
                                    <li v-for="(text, index) in renewalPlacements.other.texts" :key="`text-${index}`">{{ text }}</li>
                                </ul>
                                <p v-else-if="renewalPlacements.other.text" class="text-sm whitespace-pre-line">{{ renewalPlacements.other.text }}</p>
                                <p v-else class="text-muted-foreground text-sm">{{ trans('records.placements.other_none') }}</p>
                            </div>
                        </FormSection>

                        <FormSection id="background" :title="trans('records.section.background')">
                            <div class="grid gap-2">
                                <Label for="mentor_name">{{ trans('records.field.mentor_name') }}</Label>
                                <Input id="mentor_name" v-model="form.mentor_name" />
                                <InputError :message="form.errors.mentor_name" />
                            </div>
                            <div v-for="field in BACKGROUND_TEXTS" :key="field" class="grid gap-2">
                                <Label :for="field">{{ trans(`records.field.${field}`) }}</Label>
                                <Textarea :id="field" v-model="form[field]" rows="3" />
                                <InputError :message="form.errors[field]" />
                            </div>
                        </FormSection>

                        <FormSection id="languages" :title="trans('records.section.languages')">
                            <p class="text-muted-foreground text-sm">{{ trans('forms.saves_as_you_go') }}</p>
                            <MemberLanguagesEditor :member-id="member.id" :languages="member.languages" />
                        </FormSection>

                        <FormSection id="notes" :title="trans('records.section.notes')">
                            <div class="grid gap-2">
                                <Label for="new_note">{{ trans('records.field.new_note') }}</Label>
                                <Textarea id="new_note" v-model="form.new_note" rows="2" />
                                <InputError :message="form.errors.new_note" />
                            </div>
                            <p v-if="member.notes" class="text-sm whitespace-pre-wrap">{{ member.notes }}</p>
                            <p v-else class="text-muted-foreground text-sm">{{ trans('records.no_notes') }}</p>
                        </FormSection>

                        <FormSection id="groups" :title="trans('records.section.groups')">
                            <ul v-if="member.groups.length" class="flex flex-col gap-3 text-sm">
                                <li v-for="group in member.groups" :key="group.slug" class="flex flex-col gap-1.5">
                                    <TextLink :href="route('groups.show', { group: group.slug })" class="font-medium">{{ group.name }}</TextLink>
                                    <div v-if="group.roles.length" class="flex flex-wrap gap-1.5">
                                        <Badge v-for="role in group.roles" :key="role" variant="secondary">{{ role }}</Badge>
                                    </div>
                                </li>
                            </ul>
                            <p v-else class="text-muted-foreground text-sm">{{ trans('member.no_groups') }}</p>
                        </FormSection>

                        <FormSection id="board" :title="trans('records.section.board')">
                            <p class="text-muted-foreground text-sm">{{ trans('forms.saves_as_you_go') }}</p>
                            <BoardPositionsEditor
                                :member-id="member.id"
                                :positions="member.board_positions"
                                :suggestions="boardPositionSuggestions"
                            />
                        </FormSection>

                        <FormSaveBar
                            :save-label="trans('forms.save_changes')"
                            :discard-label="trans('forms.discard')"
                            :processing="form.processing"
                            :last-changed="lastChangedLine"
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
        </div>
    </AppLayout>
</template>
