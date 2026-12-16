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
// fields in `savedValues`; a save-as-you-go list section (Shift kinds, #1077) has its own component
// and visits that preserve state, so the unsaved switches survive. The cards below the form are still saved on their own (until #1075,
// #1076 move them in).
import GroupBookingTypesCard, { type SettingsBookings } from '@/components/GroupBookingTypesCard.vue';
import GroupTourRulesCard, { type SettingsTourRules } from '@/components/GroupTourRulesCard.vue';
import GroupToursCard, { type SettingsTour } from '@/components/GroupToursCard.vue';
import FormSaveBar from '@/components/FormSaveBar.vue';
import FormSection from '@/components/FormSection.vue';
import FormSectionIndex from '@/components/FormSectionIndex.vue';
import InputError from '@/components/InputError.vue';
import OnOffSetting from '@/components/OnOffSetting.vue';
import ShiftKindsSection, { type SettingsShiftKind } from '@/components/ShiftKindsSection.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    // A save-as-you-go list section (#1077): shown behind its own hint, no switch fields.
    list?: () => boolean;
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
    // Shift kinds (#1077): a list that saves as you go, so it carries no switch fields.
    { id: 'shift-kinds', titleKey: 'group.scheduling_panel.shift_kinds.heading', settings: [], list: () => showShiftKinds.value },
];

const sectionFields = (section: Section): Field[] => section.settings.filter((setting) => setting.shown()).flatMap((setting) => [...setting.fields]);
const formSections = computed(() => SECTIONS.filter((section) => sectionFields(section).length > 0 || section.list?.() === true));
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

// --- Self-serve settings (#582, ADR-0026 §1 and §2) — the schedule-admin's self-serve on/off
// switch and the unit length in minutes, gated by `canManageSelfServe`. One PATCH to the dedicated
// endpoint; the server re-checks the gate. The form seeds from the Group's current settings.
const selfServeForm = useForm<{ self_serve_shifts: boolean; self_serve_unit_minutes: number }>({
    self_serve_shifts: props.selfServe?.enabled ?? false,
    self_serve_unit_minutes: props.selfServe?.unitMinutes ?? 0,
});

const saveSelfServe = () => selfServeForm.patch(route('groups.self-serve.update', { group: props.groupSlug }), { preserveScroll: true });

// --- Choose who can sign up (#1012, ADR-0021 §4) — the schedule-admin's switch that lets the
// Group's Shift forms offer chosen Groups. One PATCH; the server re-checks the gate.
const audiencesForm = useForm<{ chosen_audiences: boolean }>({ chosen_audiences: props.audiences?.enabled ?? false });

const saveAudiences = () => audiencesForm.patch(route('groups.audience-settings.update', { group: props.groupSlug }), { preserveScroll: true });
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

                <!-- Shift kinds (#567, #1077): a list that saves as you go; the Save bar ignores it. -->
                <ShiftKindsSection v-if="showShiftKinds && shiftKinds" :shift-kinds="shiftKinds" :group-slug="groupSlug" />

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

            <!-- Sub-groups (#888, ADR-0036 §11): the feature lives in DMV Settings; this card only
                 points there, for the Group's Chair or Secretary. -->
            <Card v-if="subGroupsHref">
                <CardHeader>
                    <CardTitle>{{ trans('group.settings_sub_groups.heading') }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <TextLink :href="subGroupsHref">{{ trans('group.settings_sub_groups.link') }}</TextLink>
                </CardContent>
            </Card>

            <!-- Self-serve settings (#582, ADR-0026 §1 and §2) — the schedule-admin's self-serve
                 on/off switch and the unit length in minutes. Shown only to a Scheduler / Chair
                 (`canManageSelfServe`) of a scheduling Group; the server re-checks on save. -->
            <Card v-if="showSelfServe">
                <CardHeader>
                    <CardTitle>{{ trans('group.scheduling_panel.self_serve.heading') }}</CardTitle>
                </CardHeader>
                <CardContent class="flex flex-col gap-4">
                    <p class="text-muted-foreground text-sm">{{ trans('group.scheduling_panel.self_serve.description') }}</p>
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :checked="selfServeForm.self_serve_shifts"
                            @update:checked="(on: boolean) => (selfServeForm.self_serve_shifts = on)"
                        />
                        {{ trans('group.scheduling_panel.self_serve.enabled_label') }}
                    </label>
                    <div class="flex flex-col gap-1.5">
                        <Label for="self-serve-unit-minutes">{{ trans('group.scheduling_panel.self_serve.unit_minutes_label') }}</Label>
                        <Input
                            id="self-serve-unit-minutes"
                            v-model.number="selfServeForm.self_serve_unit_minutes"
                            type="number"
                            min="15"
                            max="240"
                            class="w-24"
                        />
                        <InputError :message="selfServeForm.errors.self_serve_unit_minutes" />
                    </div>
                    <div class="flex justify-end">
                        <Button type="button" size="sm" :disabled="selfServeForm.processing" @click="saveSelfServe">
                            {{ trans('group.scheduling_panel.save') }}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <!-- Choose who can sign up (#1012, ADR-0021 §4) — the switch for the chosen-Groups
                 audience. A Private Group's card says other Groups cannot see its Schedules. -->
            <Card v-if="showAudiences">
                <CardHeader>
                    <CardTitle>{{ trans('group.scheduling_panel.chosen_audiences.heading') }}</CardTitle>
                </CardHeader>
                <CardContent class="flex flex-col gap-4">
                    <p class="text-muted-foreground text-sm">{{ trans('group.scheduling_panel.chosen_audiences.description') }}</p>
                    <p v-if="audiences?.private" class="text-sm">{{ trans('group.scheduling_panel.chosen_audiences.private_note') }}</p>
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :checked="audiencesForm.chosen_audiences"
                            @update:checked="(on: boolean) => (audiencesForm.chosen_audiences = on)"
                        />
                        {{ trans('group.scheduling_panel.chosen_audiences.enabled_label') }}
                    </label>
                    <div class="flex justify-end">
                        <Button type="button" size="sm" :disabled="audiencesForm.processing" @click="saveAudiences">
                            {{ trans('group.scheduling_panel.save') }}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <!-- Tours (#788, ADR-0033 §1, §4) — the Group's Tour list and kind mapping, for a Vetting
                 officer or Chair of a vetting Group. -->
            <GroupToursCard v-if="showTours && tours" :tours="tours.tours" :shift-kinds="tours.shiftKinds" :group-slug="groupSlug" />

            <!-- Tour rules (#793, ADR-0033 §7) — the trainee Tour, the starter Tours and the LOA rule,
                 for the Chair of a vetting Group. -->
            <GroupTourRulesCard v-if="showTourRules && tourRules" :rules="tourRules" :group-slug="groupSlug" />

            <!-- Group tours (#794, ADR-0032 §6) — the booking types and group-tour settings, for a
                 Booker or Chair of a Group that runs bookings. -->
            <GroupBookingTypesCard v-if="showBookings && bookings" :bookings="bookings" :group-slug="groupSlug" />
        </div>
    </div>

    <!-- The tab appears with authority, not with data (ADR-0027 §1): a viewer whose rights
         reach no card here still sees the tab, and this line instead of a blank page. -->
    <p v-else class="text-muted-foreground py-12 text-center text-base">{{ trans('group.settings_empty') }}</p>
</template>
