<script setup lang="ts">
// Group Settings tab (#604, ADR-0027) — one page of the Group's settings: values an officer sets
// once and the app reads on every later action. Records (Shifts, Meetings, roster lines) stay
// inline on the section where they are read (§2). The tab renders only to a viewer holding a
// configuration right; each section renders only behind its own `can` hint, and a scheduling
// section only while the Group runs scheduling. The server re-checks every save.
//
// One form (#1074, spec #1071): FormSection cards, a FormSectionIndex from `lg` (three sections
// or more), and one FormSaveBar. Each on/off setting is an OnOffSetting whose details show only
// while it is on. One Save sends every switch section the viewer may edit to the combined
// endpoint, which saves all or nothing. A section joins the form with an entry in SECTIONS and its
// fields in `savedValues`; a save-as-you-go list (Shift kinds, #1077; Booking types inside Group
// tours, #1076) uses visits that preserve state, so the unsaved switches survive. Sub-groups is
// the last section, a link to DMV Settings (#1078). The Tours and Tour rules cards still sit below
// the form until they move to their own tab (ADR-0039).
import GroupBookingTypesList, { type SettingsBookings } from '@/components/GroupBookingTypesList.vue';
import GroupTourRulesCard, { type SettingsTourRules } from '@/components/GroupTourRulesCard.vue';
import GroupToursCard, { type SettingsTour } from '@/components/GroupToursCard.vue';
import FormSaveBar from '@/components/FormSaveBar.vue';
import FormSection from '@/components/FormSection.vue';
import FormSectionIndex from '@/components/FormSectionIndex.vue';
import InputError from '@/components/InputError.vue';
import OnOffSetting from '@/components/OnOffSetting.vue';
import ShiftKindsSection, { type SettingsShiftKind } from '@/components/ShiftKindsSection.vue';
import TextLink from '@/components/TextLink.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { formatDateOnly } from '@/lib/dates';
import { showsSectionIndex } from '@/lib/formSectionIndex';
import { countUnsavedChanges } from '@/lib/unsavedChanges';
import { type SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    // Whether the Group runs scheduling — the scheduling cards render only while it does.
    runsScheduling: boolean;
    // The Group's Reminder settings (#486), resolved only with `canManageReminders`.
    reminders: { enabled: boolean; leadDays: number } | null;
    canManageReminders: boolean;
    // The Group's empty-desk settings (#487), its watch-tick rows drawn from the Group's shift
    // kinds. Resolved only with `canManageEmptyDesk`.
    emptyDesk: { enabled: boolean; daysAhead: number; shiftKinds: { id: number; name: string; watched: boolean }[] } | null;
    canManageEmptyDesk: boolean;
    // The Group's self-serve settings (#582), resolved only with `canManageSelfServe`.
    selfServe: { enabled: boolean; unitMinutes: number } | null;
    canManageSelfServe: boolean;
    // The "Choose who can sign up" setting (#1012), resolved only with `canManageAudiences`.
    audiences: { enabled: boolean; private: boolean } | null;
    canManageAudiences: boolean;
    // The Group's shift kinds (#567) — the full list in picker order, retired kinds included.
    // Resolved only with `canManageShiftKinds`.
    // Each kind also names its mapped Tours, read-only (#788).
    shiftKinds: SettingsShiftKind[] | null;
    canManageShiftKinds: boolean;
    // The Group's Tour list and the kinds to map onto (#788, ADR-0033 §1). Resolved only with
    // `canManageTours`, on a Group that runs vetting.
    tours: { tours: SettingsTour[]; shiftKinds: { id: number; name: string; active: boolean }[] } | null;
    canManageTours: boolean;
    // The Group's status rules (#793, ADR-0033 §7). Resolved only with `canManageTourRules`, on a
    // Group that runs vetting.
    tourRules: SettingsTourRules | null;
    canManageTourRules: boolean;
    // The Group's booking types and group-tour settings (#794, ADR-0032 §6). Resolved only with
    // `canManageBookings`, on a Group that runs bookings.
    bookings: SettingsBookings | null;
    canManageBookings: boolean;
    // DMV Settings at this Group's row (#888, ADR-0036 §11), for its Chair or Secretary; null otherwise.
    subGroupsHref: string | null;
    // Who last saved the Group, and when (#1074): the Save bar's last-changed line.
    lastChanged: { name: string; date: string } | null;
    groupSlug: string;
}>();

const page = usePage<SharedData>();

const showReminders = computed(() => props.canManageReminders && props.runsScheduling && props.reminders !== null);
const showEmptyDesk = computed(() => props.canManageEmptyDesk && props.runsScheduling && props.emptyDesk !== null);
const showSelfServe = computed(() => props.canManageSelfServe && props.runsScheduling && props.selfServe !== null);
const showAudiences = computed(() => props.canManageAudiences && props.runsScheduling && props.audiences !== null);
const showShiftKinds = computed(() => props.canManageShiftKinds && props.runsScheduling && props.shiftKinds !== null);
const showTours = computed(() => props.canManageTours && props.tours !== null);
const showTourRules = computed(() => props.canManageTourRules && props.tourRules !== null);
const showBookings = computed(() => props.canManageBookings && props.bookings !== null);
const showAnyCard = computed(
    () =>
        props.subGroupsHref !== null ||
        showReminders.value ||
        showEmptyDesk.value ||
        showSelfServe.value ||
        showAudiences.value ||
        showShiftKinds.value ||
        showTours.value ||
        showTourRules.value ||
        showBookings.value,
);

// --- The one form (#1074) ---------------------------------------------------------------------
// Every switch field, seeded from the Group's saved settings. Only the fields of the sections
// shown are sent: the server refuses a section the viewer may not edit.
const savedValues = () => ({
    // Emails to members: Shift reminders (#486) and the Empty-desk alert (#487), ADR-0024 §7.
    reminders_enabled: props.reminders?.enabled ?? false,
    reminder_lead_days: props.reminders?.leadDays ?? 0,
    empty_desk_alert_enabled: props.emptyDesk?.enabled ?? false,
    empty_desk_days_ahead: props.emptyDesk?.daysAhead ?? 0,
    watched_shift_kinds: props.emptyDesk?.shiftKinds.filter((kind) => kind.watched).map((kind) => kind.id) ?? [],
    // Sign-ups: Self-serve shifts (#582, ADR-0026 §1, §2) and Choose who can sign up (#1012,
    // ADR-0021 §4), #1075.
    self_serve_shifts: props.selfServe?.enabled ?? false,
    self_serve_unit_minutes: props.selfServe?.unitMinutes ?? 0,
    chosen_audiences: props.audiences?.enabled ?? false,
    // Group tours (#1076, ADR-0032 §1, §4, §9): the booked-tour shift kind, the Schedule name and
    // the copy address. A blank address clears it.
    group_tour_shift_kind_id: props.bookings?.shiftKindId ?? null,
    group_tour_label: props.bookings?.label ?? '',
    booking_copy_email: props.bookings?.copyEmail ?? '',
});
type SettingsFields = ReturnType<typeof savedValues>;
type Field = keyof SettingsFields;

const form = useForm(savedValues());
// The values as last saved, for the unsaved-change count and Discard.
const saved = ref<SettingsFields>(savedValues());

// Each form section: its id (the index anchor), its title key, and its settings, each shown
// behind its own `can` hint and carrying its own fields.
interface SettingGroup {
    shown: () => boolean;
    fields: readonly Field[];
}
interface Section {
    id: string;
    titleKey: string;
    settings: readonly SettingGroup[];
    // A section with no switch fields (a save-as-you-go list, #1077, or the Sub-groups link,
    // #1078): shown behind its own hint.
    withoutFields?: () => boolean;
}
const SECTIONS: readonly Section[] = [
    {
        id: 'emails-to-members',
        titleKey: 'group.settings_form.emails',
        settings: [
            { shown: () => showReminders.value, fields: ['reminders_enabled', 'reminder_lead_days'] },
            { shown: () => showEmptyDesk.value, fields: ['empty_desk_alert_enabled', 'empty_desk_days_ahead', 'watched_shift_kinds'] },
        ],
    },
    {
        id: 'sign-ups',
        titleKey: 'group.settings_form.sign_ups',
        settings: [
            { shown: () => showSelfServe.value, fields: ['self_serve_shifts', 'self_serve_unit_minutes'] },
            { shown: () => showAudiences.value, fields: ['chosen_audiences'] },
        ],
    },
    // Shift kinds (#1077): a list that saves as you go, so it carries no switch fields.
    { id: 'shift-kinds', titleKey: 'group.scheduling_panel.shift_kinds.heading', settings: [], withoutFields: () => showShiftKinds.value },
    {
        id: 'group-tours',
        titleKey: 'group.booking_types.heading',
        settings: [{ shown: () => showBookings.value, fields: ['group_tour_shift_kind_id', 'group_tour_label', 'booking_copy_email'] }],
    },
    // Sub-groups (#888, #1078): a link to DMV Settings, for the Group's Chair or Secretary.
    { id: 'sub-groups', titleKey: 'group.settings_sub_groups.heading', settings: [], withoutFields: () => props.subGroupsHref !== null },
];

const sectionFields = (section: Section): Field[] => section.settings.filter((setting) => setting.shown()).flatMap((setting) => [...setting.fields]);
const formSections = computed(() => SECTIONS.filter((section) => sectionFields(section).length > 0 || section.withoutFields?.() === true));
const formFields = computed(() => formSections.value.flatMap(sectionFields));
const pick = (values: SettingsFields): Partial<SettingsFields> =>
    Object.fromEntries(formFields.value.map((field) => [field, values[field]])) as Partial<SettingsFields>;

// An error keyed `watched_shift_kinds.0` belongs to `watched_shift_kinds`.
const errorKeys = computed(() => Object.keys(form.errors));
const fieldHasError = (field: Field): boolean => errorKeys.value.some((key) => key === field || key.startsWith(`${field}.`));
const fieldError = (field: Field): string | undefined => {
    const key = errorKeys.value.find((candidate) => candidate === field || candidate.startsWith(`${field}.`));

    return key === undefined ? undefined : (form.errors as Record<string, string>)[key];
};
const errorCount = computed(() => errorKeys.value.length);
const unsavedCount = computed(() => countUnsavedChanges(pick(saved.value), pick(form.data())));

const indexedSections = computed(() =>
    formSections.value.map((section) => ({
        id: section.id,
        title: trans(section.titleKey),
        hasError: sectionFields(section).some(fieldHasError),
    })),
);

const save = () =>
    form
        .transform((data) => pick(data))
        .patch(route('groups.settings.update', { group: props.groupSlug }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                saved.value = { ...form.data() };
                form.defaults();
            },
        });

const discard = () => {
    form.defaults({ ...saved.value });
    form.reset();
    form.clearErrors();
};

const lastChangedLine = computed(() =>
    props.lastChanged
        ? trans('group.settings_form.last_changed', {
              name: props.lastChanged.name,
              date: formatDateOnly(props.lastChanged.date, page.props.locale),
          })
        : null,
);

const toggleWatchedKind = (id: number, on: boolean) => {
    form.watched_shift_kinds = on ? [...form.watched_shift_kinds, id] : form.watched_shift_kinds.filter((kindId) => kindId !== id);
};

// Choose who can sign up has no details; a Private Group's note joins its description so it shows
// whether the setting is on or off.
const audiencesDescription = computed(() =>
    [
        trans('group.scheduling_panel.chosen_audiences.description'),
        props.audiences?.private ? trans('group.scheduling_panel.chosen_audiences.private_note') : null,
    ]
        .filter(Boolean)
        .join(' '),
);
</script>

<template>
    <div
        v-if="showAnyCard"
        :class="{ 'lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-8': showsSectionIndex(indexedSections.length) }"
    >
        <FormSectionIndex
            :sections="indexedSections"
            :label="trans('group.settings_form.sections')"
            :error-label="trans('group.settings_form.has_problem')"
        />

        <div class="flex max-w-3xl min-w-0 flex-col gap-6">
            <!-- The one form (#1074): every switch section the viewer may edit, one Save. -->
            <form v-if="formSections.length > 0" class="flex flex-col gap-6" @submit.prevent="save">
                <!-- Emails to members: Shift reminders (#486) and the Empty-desk alert (#487), ADR-0024 §7. -->
                <FormSection
                    v-if="formSections.some((section) => section.id === 'emails-to-members')"
                    id="emails-to-members"
                    :title="trans('group.settings_form.emails')"
                    layout="flex flex-col gap-6"
                >
                    <OnOffSetting
                        v-if="showReminders"
                        id="reminders-enabled"
                        v-model="form.reminders_enabled"
                        :title="trans('group.scheduling_panel.reminders.heading')"
                        :description="trans('group.scheduling_panel.reminders.description')"
                        :error="fieldError('reminders_enabled')"
                        :details-have-error="fieldHasError('reminder_lead_days')"
                    >
                        <div class="grid gap-2">
                            <Label for="reminder-lead-days" class="text-base">{{ trans('group.scheduling_panel.reminders.lead_days_label') }}</Label>
                            <Input
                                id="reminder-lead-days"
                                v-model.number="form.reminder_lead_days"
                                type="number"
                                min="1"
                                max="90"
                                class="h-11 w-24"
                            />
                            <InputError :message="fieldError('reminder_lead_days')" />
                        </div>
                    </OnOffSetting>

                    <OnOffSetting
                        v-if="showEmptyDesk && emptyDesk"
                        id="empty-desk-enabled"
                        v-model="form.empty_desk_alert_enabled"
                        :title="trans('group.scheduling_panel.empty_desk.heading')"
                        :description="trans('group.scheduling_panel.empty_desk.description')"
                        :error="fieldError('empty_desk_alert_enabled')"
                        :details-have-error="fieldHasError('empty_desk_days_ahead') || fieldHasError('watched_shift_kinds')"
                    >
                        <div class="grid gap-2">
                            <Label for="empty-desk-days-ahead" class="text-base">{{
                                trans('group.scheduling_panel.empty_desk.days_ahead_label')
                            }}</Label>
                            <Input
                                id="empty-desk-days-ahead"
                                v-model.number="form.empty_desk_days_ahead"
                                type="number"
                                min="1"
                                max="90"
                                class="h-11 w-24"
                            />
                            <InputError :message="fieldError('empty_desk_days_ahead')" />
                        </div>
                        <fieldset class="flex flex-col gap-1">
                            <legend class="mb-1.5 text-base font-medium">{{ trans('group.scheduling_panel.empty_desk.watched_label') }}</legend>
                            <p v-if="emptyDesk.shiftKinds.length === 0" class="text-muted-foreground text-base">
                                {{ trans('group.scheduling_panel.empty_desk.no_kinds') }}
                            </p>
                            <label v-for="kind in emptyDesk.shiftKinds" :key="kind.id" class="flex min-h-11 items-center gap-3 text-base">
                                <Checkbox
                                    class="size-6"
                                    :checked="form.watched_shift_kinds.includes(kind.id)"
                                    @update:checked="(on: boolean) => toggleWatchedKind(kind.id, on)"
                                />
                                {{ kind.name }}
                            </label>
                            <InputError :message="fieldError('watched_shift_kinds')" />
                        </fieldset>
                    </OnOffSetting>
                </FormSection>

                <!-- Sign-ups (#1075): Self-serve shifts (#582, ADR-0026 §1, §2) and Choose who can
                     sign up (#1012, ADR-0021 §4). -->
                <FormSection
                    v-if="formSections.some((section) => section.id === 'sign-ups')"
                    id="sign-ups"
                    :title="trans('group.settings_form.sign_ups')"
                    layout="flex flex-col gap-6"
                >
                    <OnOffSetting
                        v-if="showSelfServe"
                        id="self-serve-shifts"
                        v-model="form.self_serve_shifts"
                        :title="trans('group.scheduling_panel.self_serve.heading')"
                        :description="trans('group.scheduling_panel.self_serve.description')"
                        :error="fieldError('self_serve_shifts')"
                        :details-have-error="fieldHasError('self_serve_unit_minutes')"
                    >
                        <div class="grid gap-2">
                            <Label for="self-serve-unit-minutes" class="text-base">{{
                                trans('group.scheduling_panel.self_serve.unit_minutes_label')
                            }}</Label>
                            <Input
                                id="self-serve-unit-minutes"
                                v-model.number="form.self_serve_unit_minutes"
                                type="number"
                                min="15"
                                max="240"
                                class="h-11 w-24"
                            />
                            <InputError :message="fieldError('self_serve_unit_minutes')" />
                        </div>
                    </OnOffSetting>

                    <OnOffSetting
                        v-if="showAudiences"
                        id="chosen-audiences"
                        v-model="form.chosen_audiences"
                        :title="trans('group.scheduling_panel.chosen_audiences.heading')"
                        :description="audiencesDescription"
                        :error="fieldError('chosen_audiences')"
                    />
                </FormSection>

                <!-- Shift kinds (#567, #1077): a list that saves as you go; the Save bar ignores it. -->
                <ShiftKindsSection v-if="showShiftKinds && shiftKinds" :shift-kinds="shiftKinds" :group-slug="groupSlug" />

                <!-- Group tours (#1076, ADR-0032 §1, §4, §6, §9): the booked-tour fields join the one
                     Save; the Booking types list below them saves as you go. For a Booker or Chair
                     of a Group that runs bookings. -->
                <FormSection
                    v-if="showBookings && bookings"
                    id="group-tours"
                    :title="trans('group.booking_types.heading')"
                    layout="flex flex-col gap-6"
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid content-start gap-2">
                            <Label for="group-tour-kind" class="text-base">{{ trans('group.booking_types.shift_kind_label') }}</Label>
                            <NativeSelect id="group-tour-kind" v-model="form.group_tour_shift_kind_id" class="h-11 text-base">
                                <option :value="null">{{ trans('group.booking_types.none') }}</option>
                                <option v-for="kind in bookings.shiftKinds" :key="kind.id" :value="kind.id">{{ kind.name }}</option>
                            </NativeSelect>
                            <InputError :message="fieldError('group_tour_shift_kind_id')" />
                        </div>
                        <div class="grid content-start gap-2">
                            <Label for="group-tour-label" class="text-base">{{ trans('group.booking_types.label_label') }}</Label>
                            <Input id="group-tour-label" v-model="form.group_tour_label" class="h-11 text-base" />
                            <InputError :message="fieldError('group_tour_label')" />
                        </div>
                        <div class="grid content-start gap-2 sm:col-span-2">
                            <Label for="group-tour-copy-email" class="text-base">{{ trans('group.booking_mails.copy_email_label') }}</Label>
                            <Input id="group-tour-copy-email" v-model="form.booking_copy_email" type="email" class="h-11 text-base" />
                            <InputError :message="fieldError('booking_copy_email')" />
                        </div>
                    </div>

                    <GroupBookingTypesList :types="bookings.types" :group-slug="groupSlug" />
                </FormSection>

                <!-- Sub-groups (#888, ADR-0036 §11), the last section: the feature lives in DMV
                     Settings; this section only points there, for the Group's Chair or Secretary. -->
                <FormSection v-if="subGroupsHref" id="sub-groups" :title="trans('group.settings_sub_groups.heading')">
                    <TextLink :href="subGroupsHref" class="text-base">{{ trans('group.settings_sub_groups.link') }}</TextLink>
                </FormSection>

                <FormSaveBar
                    v-if="formFields.length > 0"
                    :save-label="trans('group.settings_form.save_changes')"
                    :discard-label="trans('group.settings_form.discard')"
                    :processing="form.processing"
                    :last-changed="lastChangedLine"
                    @discard="discard"
                >
                    <template #status>
                        <p v-if="errorCount > 0" class="text-destructive text-sm font-medium" role="status">
                            {{ transChoice('group.settings_form.problems', errorCount, { count: String(errorCount) }) }}
                        </p>
                        <p v-else-if="unsavedCount > 0" class="text-sm font-semibold" role="status">
                            {{ transChoice('group.settings_form.unsaved', unsavedCount, { count: String(unsavedCount) }) }}
                        </p>
                        <p v-else-if="form.recentlySuccessful" class="text-muted-foreground text-sm" role="status">
                            {{ trans('group.settings_form.saved') }}
                        </p>
                    </template>
                </FormSaveBar>
            </form>

            <!-- Tours (#788, ADR-0033 §1, §4) — the Group's Tour list and kind mapping, for a Vetting
                 officer or Chair of a vetting Group. -->
            <GroupToursCard v-if="showTours && tours" :tours="tours.tours" :shift-kinds="tours.shiftKinds" :group-slug="groupSlug" />

            <!-- Tour rules (#793, ADR-0033 §7) — the trainee Tour, the starter Tours and the LOA rule,
                 for the Chair of a vetting Group. -->
            <GroupTourRulesCard v-if="showTourRules && tourRules" :rules="tourRules" :group-slug="groupSlug" />
        </div>
    </div>

    <!-- The tab appears with authority, not with data (ADR-0027 §1): a viewer whose rights
         reach no card here still sees the tab, and this line instead of a blank page. -->
    <p v-else class="text-muted-foreground py-12 text-center text-base">{{ trans('group.settings_empty') }}</p>
</template>
