<script lang="ts">
import { router as inertiaRouter } from '@inertiajs/vue3';
import { ref as vueRef } from 'vue';

// My sign-ups open state (#830, Feedback item 97). Every visit remounts this component, so the
// state lives at module scope: a Member who closes the panel keeps it closed while they move
// between Schedules or sign up. It opens again when they leave the Group's Scheduling tab.
const mineOpen = vueRef(true);
let mineOpenGroup: string | null = null;

if (typeof window !== 'undefined') {
    inertiaRouter.on('navigate', (event) => {
        const { component, props } = event.detail.page;
        const group = (props.group as { slug?: string } | undefined)?.slug ?? null;
        if (component !== 'groups/Show' || props.section !== 'scheduling' || group !== mineOpenGroup) {
            mineOpen.value = true;
            mineOpenGroup = group;
        }
    });
}
</script>

<script setup lang="ts">
// Group Scheduling tab (#353, #354, PRD #352, ADR-0021 §1) — the Schedule read surface
// with the Scheduler's inline authoring on top. The section is org-open (deliberately
// not Meetings' members-only gate) and renders whenever the Group runs scheduling.
//
// Two states, resolved server-side: `open` is the Schedule a permalink addressed, and
// `schedules` is the list every other visit gets — current & upcoming only (ADR-0037 §4) —
// with an honest empty state when there are none. The Group's Chair, Statistician and
// Scheduler get a "Past schedules" link (`canViewPast`) to the past list (`?past=1`), which
// the server sends as `showing_past` with the Past Schedules, newest first. The section always lists first, like
// every other section tab. Drafts appear only for the Group's schedule admins; the
// server has already filtered the list to the viewer's audience.
//
// Authoring (a Scheduler / Chair / super-tier) is gated entirely by the server's `can`
// hints: a "New schedule" control, and per-Schedule edit / publish-or-unpublish /
// delete. Publishing and un-publishing are `state` transitions on the edit path — one
// PATCH carrying the new `state`. Every mutation is enforced by the SchedulePolicy
// regardless of what renders. Names and descriptions are as-authored content
// (ADR-0004); everything else is translated chrome.
import AudienceGroupsPicker from '@/components/AudienceGroupsPicker.vue';
import BookingDialog from '@/components/BookingDialog.vue';
import DateTimeField from '@/components/DateTimeField.vue';
import ForeignShiftBand from '@/components/ForeignShiftBand.vue';
import InputError from '@/components/InputError.vue';
import ObjectPicker from '@/components/ObjectPicker.vue';
import { useHeldObjects } from '@/objects/useHeldObjects';
import ScheduleCalendar from '@/components/ScheduleCalendar.vue';
import ShiftCard from '@/components/ShiftCard.vue';
import TextLink from '@/components/TextLink.vue';
import TimeField from '@/components/TimeField.vue';
import ViewToggle from '@/components/ViewToggle.vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { useLocalizedHref } from '@/composables/useLocalizedHref';
import EmailMenu from '@/emailing/EmailMenu.vue';
import { type EmailReason, type Recipient } from '@/emailing/composer';
import { buildAgenda, splitAtDay } from '@/scheduling/agenda';
import { ALL_DAYS, allDaysState, toggleAllDays } from '@/scheduling/allDays';
import { SCHEDULE_VIEW_KEY, useRememberedView } from '@/scheduling/viewPreference';
import { type RecordCallbacks, type RecordPayload } from '@/scheduling/recordDraft';
import { deriveEndsAt } from '@/scheduling/selfServeShift';
import { seededChosenGroups, shiftAudienceOptions } from '@/scheduling/shiftAudience';
import { defaultShiftDate, endsAfterStart, splitShiftInstants, toShiftInstants, type ShiftDayTimes } from '@/scheduling/shiftTimes';
import {
    type ObjectPickerOption,
    type ScheduleDetail,
    type ScheduleListItem,
    type Scheduling,
    type SharedData,
    type ShiftAgendaItem,
    type ShiftKind,
    type ShiftSignUp,
    type VisitorProvenance,
} from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import {
    PhArrowLeft,
    PhBinoculars,
    PhCaretRight,
    PhClockCounterClockwise,
    PhEye,
    PhEyeSlash,
    PhPencilSimple,
    PhPlus,
    PhStack,
    PhTrash,
    PhUserPlus,
    PhX,
} from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    scheduling: Scheduling;
    // Loaded on demand by the dialogs below through a partial reload; null until then.
    bookingClients: string[] | null;
    substitutes: { id: number; name: string }[] | null;
    canCreate: boolean;
    // Shows the "Past schedules" link (ADR-0037 §4). UI hint; the server re-checks `?past=1`.
    canViewPast: boolean;
    collectsVisitorCount: boolean;
    collectsExtraInteractions: boolean;
    collectsVisitorProvenance: boolean;
    // The Group's self-serve unit length (#585) — the "Write my shift" dialog derives a Shift's
    // end from it. The setting itself is edited on the Settings tab (ADR-0027 §2).
    selfServeUnitMinutes: number;
    groupSlug: string;
    groupName: string;
    // The Email control's empty state for this Group (#513) — passed to the opened Schedule's
    // Email menu so a viewer who can pick no Audience sees a greyed button with the reason.
    emailReason: EmailReason | null;
}>();

const page = usePage<SharedData>();

if (mineOpenGroup !== props.groupSlug) {
    mineOpen.value = true;
    mineOpenGroup = props.groupSlug;
}

// Schedule ranges are dates, not instants — a month, not an o'clock — so they format
// on the plain calendar date the server sends (`YYYY-MM-DD`), read in the active
// locale. Parsed as local midnight to avoid a UTC-shift landing on the day before.
const formatDate = (date: string) => new Intl.DateTimeFormat(page.props.locale, { dateStyle: 'long' }).format(new Date(`${date}T00:00:00`));

// A bulk report row's wall-clock time (`HH:MM`, museum time) in the active locale's short
// style, so the report reads "12:00 PM" like the rest of the page. Read as a UTC instant and
// formatted back in UTC, so no zone shift touches the minutes.
const formatWallTime = (time: string) =>
    new Intl.DateTimeFormat(page.props.locale, { timeStyle: 'short', timeZone: 'UTC' }).format(new Date(`1970-01-01T${time}:00Z`));

// A skipped row's date, plus its time when it has one, as one string so the space between
// them survives template whitespace handling.
const reportWhen = (date: string, time?: string) => (time ? `${formatDate(date)} ${formatWallTime(time)}` : formatDate(date));

const dateRange = (starts: string, ends: string) => trans('group.scheduling_panel.date_range', { start: formatDate(starts), end: formatDate(ends) });

// --- Agenda (#355) — the opened Schedule's Shifts, grouped by day -------------

// Shift times are instants read on the org wall clock the server shares, so 10am is
// 10am at the museum wherever the reader sits (prior art: GroupMeetings). Day grouping
// runs on that same wall clock in a pure module the Calendar will share.
const timeZone = page.props.timezone;

// The opened Schedule's own Shifts and the foreign open Shifts other Groups advertise,
// partitioned into ascending days by the shared pure module (#361). Each day heads a block;
// own Shifts stay in `shifts`, foreign ones in attributed `bands`, never interleaved. Both
// views read this same grouping.
const agenda = computed(() => (props.scheduling.open ? buildAgenda(props.scheduling.open.shifts, props.scheduling.open.foreign, timeZone) : []));

// The Agenda opens at the server's `opens_on` (#697): today on a current Schedule that began
// earlier, so a reader starts at what is still ahead. Earlier days sit behind a link that
// shows them in place; opening another Schedule folds them again.
const agendaSplit = computed(() => splitAtDay(agenda.value, props.scheduling.open?.opens_on ?? ''));
const showEarlier = ref(false);
const agendaDays = computed(() => (showEarlier.value ? agenda.value : agendaSplit.value.later));

watch(
    () => props.scheduling.open?.id,
    () => (showEarlier.value = false),
);

// The own Shifts as plain day groups — the Calendar's month grid lays these out; its foreign
// chips read the foreign day groups. Both are derived from the one merged agenda so the two
// views can never disagree on which day a Shift lands.
const ownAgenda = computed(() => agenda.value.map((day) => ({ date: day.date, shifts: day.shifts })));
const foreignAgenda = computed(() => agenda.value.map((day) => ({ date: day.date, shifts: day.bands.flatMap((band) => band.shifts) })));

// The view toggle and Calendar are about the Schedule's own month; the empty state speaks to
// its own emptiness. Foreign discovery is offered on top, only when there is something to find.
const hasForeign = computed(() => (props.scheduling.open?.foreign.length ?? 0) > 0);

// The master open/close-all beside the view controls (#361). Foreign discovery is always
// *present* — the bands show collapsed to one line — but starts closed: expanding all bands in
// Agenda, and turning on the Calendar's foreign chips. Per-band toggles still work after.
const foreignExpanded = ref(false);

// The day heading is a plain calendar date (already the org-wall-clock day), formatted
// like the range: parsed as local midnight so no zone shift lands it on the day before.
const formatDay = (date: string) =>
    new Intl.DateTimeFormat(page.props.locale, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date(`${date}T00:00:00`));

// --- View preference (#360, ADR-0021 §7) — the reader chooses, not the Scheduler ------

// Agenda or Calendar. The viewer picks; the choice is remembered client-side only, and the
// first paint is always the Agenda (see `useRememberedView`).
const view = useRememberedView(SCHEDULE_VIEW_KEY);

// --- My sign-ups (#449, #865, ADR-0023 §5) — the viewer's own seats -----------

// "My Sign-ups on this Group": the viewer's upcoming Shifts, plus any past Shift inside the
// 28-day window still owed a number; a Group that collects no count lists upcoming Shifts only
// (#865). Server-resolved (`scheduling.mine`), already the viewer's own seats and no one else's,
// ordered by start, and crossing Schedules — the one surface that reaches a three-week-old Shift
// on last month's Schedule, a different page. The panel is **absent, not empty**, when there is
// nothing to show: an empty list renders no panel at all. Each entry is a ShiftCard, so filing a
// number here rides the same PATCH seam as the Agenda; a past Shift shows the sign-out form (its
// window has no upper bound), an upcoming one just lists with its drop control.
const mine = computed(() => props.scheduling.mine);
const mineSubtitle = computed(() =>
    trans(props.collectsVisitorCount ? 'group.scheduling_panel.mine.subtitle' : 'group.scheduling_panel.mine.subtitle_upcoming'),
);

// --- Objects (#586, ADR-0026 §3) — the handling collection reserved on a seat ------

// The Group's listed Objects (Available and Unavailable, A to Z, #1058) for the write / take /
// place pickers, and whether any exist. The picker renders only where the list is non-empty; a
// Group with no Objects (Reception, Docents) shows no field, and the server does not require one
// there — nor when every Object is Unavailable.
const listedObjects = computed(() => props.scheduling.objects);
const hasObjects = computed(() => listedObjects.value.length > 0);

// A seat's reserved Object ids, for pre-filling the owner's edit — the only seat on a self-serve
// Shift is theirs, so its Objects are the ones the edit round-trips.
const seatObjects = (shift: ShiftAgendaItem): ObjectPickerOption[] => shift.signups[0]?.objects ?? [];

// The Objects the owner's seat carries while they edit it, so the picker can still show one since
// made Archived (no longer an option) as a removable chip. Empty while writing a new Shift.
const writeKept = ref<ObjectPickerOption[]>([]);

// The link back to the list from a Schedule opened by permalink — the bare section
// URL, which always lists. Localised so a French reader stays on `/fr/…/horaire` (ADR-0008).
const localizeHref = useLocalizedHref();
const listHref = computed(() => localizeHref(route('groups.show', { group: props.groupSlug, section: 'scheduling' }, false)));

// The officer-only past list (ADR-0037 §4) — the same section with `?past=1`, a server
// round-trip like the Roster's show-past toggle. The past view links back to `listHref`.
const pastHref = computed(() => `${listHref.value}?past=1`);

// The opened Schedule's Email control (#490, ADR-0024 §6.3): its menu leads with "Sign-ups
// on <Schedule>", then the owning Group's Audiences, all resolved server-side. The hand-pick
// pool is the Group's placeable roster the server already sent for officer assignment (empty
// for a plain reader, who cannot hand-pick here anyway), each row shaped to a Recipient.
const emailRoster = computed<Recipient[]>(() =>
    props.scheduling.roster.map((candidate) => ({
        id: candidate.id,
        first_name: candidate.first_name,
        last_name: candidate.last_name,
        photo: candidate.photo,
        standing: candidate.standing,
    })),
);

// --- Group tours (#795, ADR-0032 §1) — a Booker adds a Booking -----------------------

// The Booking form's pickers, sent only to a viewer who may add a group tour; null hides the
// control. It shows on the list (the month's first group tour creates its Schedule) and on an
// opened group-tour Schedule.
const bookingOptions = computed(() => props.scheduling.booking_options);
const bookingOpen = ref(false);

// Changing and deleting a group tour (#796) — a Booker, Statistician, Chair or super-tier. The
// change form is the add form filled from the Booking; its pickers come from
// `booking_change_options`, which a Statistician gets too.
const bookingChangeOptions = computed(() => props.scheduling.booking_change_options);
const bookingEditing = ref<ShiftAgendaItem | null>(null);
const bookingEditOpen = ref(false);

const openBookingEdit = (shift: ShiftAgendaItem) => {
    bookingEditing.value = shift;
    bookingEditOpen.value = true;
};

// Deleting removes the Shift's Sign-ups too, so the confirmation dialog names the Members it
// removes. `bookingDeleting` is the group tour awaiting confirmation. The dialog's open state is
// separate: AlertDialogAction closes the dialog before its click handler runs, so the target must
// outlive the close.
const bookingDeleting = ref<ShiftAgendaItem | null>(null);
const bookingDeleteOpen = ref(false);
const bookingDeleteBody = computed(() => {
    const names = (bookingDeleting.value?.signups ?? []).map((signUp) => `${signUp.first_name} ${signUp.last_name}`).join(', ');
    return names ? trans('group.bookings.delete_signups_body', { names }) : trans('group.bookings.delete_body');
});

const destroyBooking = (shift: ShiftAgendaItem) => {
    bookingDeleting.value = shift;
    bookingDeleteOpen.value = true;
};

const confirmDestroyBooking = () => {
    const booking = bookingDeleting.value?.booking;
    if (!booking) return;

    router.delete(route('bookings.destroy', { booking: booking.id }), {
        preserveScroll: true,
        onFinish: () => {
            bookingDeleteOpen.value = false;
        },
    });
};

// --- Authoring (#354) — gated by the server's per-Schedule `can` hints --------

// The open editor: 'create', or the id of the Schedule being edited, or null when
// closed. Drives the single create/edit dialog.
const mode = ref<'create' | number | null>(null);

const form = useForm<{ name: string; starts_on: string; ends_on: string; description: string }>({
    name: '',
    starts_on: '',
    ends_on: '',
    description: '',
});

// Shape the payload the server expects: an emptied description collapses to null so a
// blank field is absent, not stored as an empty string.
form.transform((data) => ({
    name: data.name,
    starts_on: data.starts_on,
    ends_on: data.ends_on,
    description: data.description || null,
}));

const dialogOpen = computed({
    get: () => mode.value !== null,
    set: (open: boolean) => {
        if (!open) close();
    },
});

const dialogTitle = computed(() => trans(mode.value === 'create' ? 'group.scheduling_panel.create_title' : 'group.scheduling_panel.edit_title'));

const openCreate = () => {
    form.reset();
    form.clearErrors();
    mode.value = 'create';
};

const openEdit = (schedule: ScheduleDetail | ScheduleListItem) => {
    form.name = schedule.name;
    form.starts_on = schedule.starts_on;
    form.ends_on = schedule.ends_on;
    // A list item carries no description; the detail does. Only the detail edit
    // pre-fills it, and an edit from the list still sends the fields it shows.
    form.description = 'description' in schedule ? (schedule.description ?? '') : '';
    form.clearErrors();
    mode.value = schedule.id;
};

const close = () => {
    mode.value = null;
    form.reset();
};

const submit = () => {
    const onSuccess = () => close();
    if (mode.value === 'create') {
        form.post(route('schedules.store', { group: props.groupSlug }), { preserveScroll: true, onSuccess });
    } else if (mode.value !== null) {
        form.patch(route('schedules.update', { schedule: mode.value }), { preserveScroll: true, onSuccess });
    }
};

// Publish / un-publish — a `state` transition on the same edit route, sent bare.
const setState = (schedule: ScheduleDetail | ScheduleListItem, state: 'draft' | 'published') => {
    router.patch(route('schedules.update', { schedule: schedule.id }), { state }, { preserveScroll: true });
};

const destroy = (schedule: ScheduleDetail | ScheduleListItem) => {
    if (window.confirm(trans('group.scheduling_panel.confirm_delete'))) {
        router.delete(route('schedules.destroy', { schedule: schedule.id }), { preserveScroll: true });
    }
};

// --- Taking and dropping a Shift (#357) — the two floors, audience, and one seat ---

// Take a free seat: the server re-checks both floors, the `audience`, capacity, and the
// one-seat rule (StoreSignUpRequest → SignUpPolicy). `can.signUp` gates the button, so it
// only shows where a Sign-up would take. On a Group with Objects the taker first picks the
// Objects they carry (#586, ADR-0026 §3), and where they may give several of the kind's Tours
// they pick the Tour they give (#790, ADR-0033 §2), so the take opens a dialog; otherwise the
// POST carries no body and seats them in one click (the server fills in their one Tour, #803).
const takingShift = ref<ShiftAgendaItem | null>(null);
const takeForm = useForm<{ objects: number[]; tour_id: number | null }>({ objects: [], tour_id: null });
const takePicksTour = computed(() => takingShift.value?.tour_choice === 'pick');

const takeDialogOpen = computed({
    get: () => takingShift.value !== null,
    set: (open: boolean) => {
        if (!open) closeTake();
    },
});

const closeTake = () => {
    takingShift.value = null;
    takeForm.reset();
    takeForm.clearErrors();
};

const take = (shift: ShiftAgendaItem) => {
    if (!hasObjects.value && shift.tour_choice !== 'pick') {
        router.post(route('sign-ups.store', { shift: shift.id }), {}, { preserveScroll: true });

        return;
    }

    takeForm.reset();
    takeForm.clearErrors();
    takingShift.value = shift;
};

// The Objects held over the Shift being taken, shown "Taken at" in the picker (#1061, ADR-0039 §7).
const takeHeld = useHeldObjects(
    () => props.groupSlug,
    () => (hasObjects.value && takingShift.value !== null ? { shift: takingShift.value.id } : null),
);

const submitTake = () => {
    if (takingShift.value === null) return;

    takeForm.post(route('sign-ups.store', { shift: takingShift.value.id }), {
        preserveScroll: true,
        onSuccess: () => closeTake(),
    });
};

// Drop the seat the viewer holds — one click from where they signed up. Cancel has no
// deadline (ADR-0021). `signup_id` is the viewer's own seat; nothing renders without it.
const drop = (shift: ShiftAgendaItem) => {
    if (shift.signup_id !== null) {
        router.delete(route('sign-ups.destroy', { signUp: shift.signup_id }), { preserveScroll: true });
    }
};

// --- Recording the numbers (#445, #450, ADR-0023 §5) — one seam, three surfaces ---

// File the numbers on the named Sign-up: the viewer's own seat from the Post-shift report in the
// Agenda or My sign-ups (#445, #652), or any seat an Officer corrects with Change (#450, #653). `signUpId` is
// that seat — the card resolves it — and the write always names it in the route, never the body.
// The server re-checks the policy (the seat-holder inside the window, or a schedule admin with no
// deadline) and the whole rule (required count, optional extra, both whole and non-negative, GDR's
// five origins summing to the count) on PATCH. The extra-interaction field rides only where the
// Group collects the split — a count-only Group refuses it server-side, so it is never sent there —
// and carries null when its box is blank, distinct from a recorded zero (#447, ADR-0023 §2). GDR's
// five origins ride only where the Group collects provenance (#448, ADR-0023 §3); everywhere else
// the server refuses them, so they are never sent. The comment rides only from the viewer's own
// seat (#655); a correction leaves it out, and the server refuses one there. A refusal goes back
// to the card that submitted (#649) through its own callbacks, never the page's shared error bag:
// the same Shift can render twice (My sign-ups and the Agenda), and only the submitted copy shows
// the errors.
const record = (payload: { signUpId: number } & RecordPayload, callbacks: RecordCallbacks) => {
    const body: { visitor_count: number; extra_interaction_count?: number | null; comment?: string | null } & Partial<VisitorProvenance> = {
        visitor_count: payload.count,
    };

    if (payload.comment !== undefined) {
        body.comment = payload.comment;
    }

    if (props.collectsExtraInteractions) {
        body.extra_interaction_count = payload.extra;
    }

    if (props.collectsVisitorProvenance && payload.provenance !== null) {
        Object.assign(body, payload.provenance);
    }

    router.patch(route('sign-ups.record', { signUp: payload.signUpId }), body, { preserveScroll: true, ...callbacks });
};

// --- Officer assignment and removal (#359) — the Scheduler seats and clears a named Member ---

// The Shift being assigned to, driving the picker dialog; null when closed. The picker's
// roster is the Group's placeable Members (server-filtered to both floors); the server
// re-checks the schedule-admin gate, both floors, and capacity on POST regardless.
const assigningShift = ref<ShiftAgendaItem | null>(null);
const assignFilter = ref('');

// The placement's Objects (#586, ADR-0026 §3) — the Scheduler picks them before naming who sits,
// so an assignment is as complete as a self-serve shift. A useForm so the server's object clash
// and required errors bind and show in the dialog; `member_id` is set as the Scheduler clicks.
// The Tour (#791, ADR-0033 §6) is any of the kind's active Tours or blank, with no qualification
// check: a Scheduler may place anyone.
const assignForm = useForm<{ member_id: number | null; objects: number[]; tour_id: number | null }>({ member_id: null, objects: [], tour_id: null });

const assignOpen = computed({
    get: () => assigningShift.value !== null,
    set: (open: boolean) => {
        if (!open) closeAssign();
    },
});

const closeAssign = () => {
    assigningShift.value = null;
    assignForm.reset();
    assignForm.clearErrors();
};

// The roster narrows to a name match as the Scheduler types — a Reception desk has a
// handful of regulars, but a Friends Committee's roster is longer.
const filteredRoster = computed(() => {
    const needle = assignFilter.value.trim().toLowerCase();
    const roster = props.scheduling.roster;

    if (!needle) return roster;

    return roster.filter((candidate) => `${candidate.first_name} ${candidate.last_name}`.toLowerCase().includes(needle));
});

// The Objects held over the Shift being placed on, shown "Taken at" in the picker (#1061).
const assignHeld = useHeldObjects(
    () => props.groupSlug,
    () => (hasObjects.value && assigningShift.value !== null ? { shift: assigningShift.value.id } : null),
);

const openAssign = (shift: ShiftAgendaItem) => {
    assignFilter.value = '';
    assignForm.reset();
    assignForm.clearErrors();
    // A one-Tour kind pre-selects its Tour, as a take fills it; several start blank.
    assignForm.tour_id = shift.tours_offered.length === 1 ? shift.tours_offered[0].id : null;
    assigningShift.value = shift;
};

// Place the chosen Member on the open Shift, with the Objects picked above (#586). The server
// authorises (schedule-admin gate) and validates (both floors, capacity, one seat, and the object
// clash) on POST. On a Group with no Objects the picker is absent and `objects` rides empty.
const assign = (candidateId: number) => {
    if (assigningShift.value === null) return;

    assignForm.member_id = candidateId;
    assignForm.post(route('assignments.store', { shift: assigningShift.value.id }), {
        preserveScroll: true,
        onSuccess: () => closeAssign(),
    });
};

// Remove a seat the Scheduler administers — officer removal, so a placed regular who stops
// coming is not stranded. Reuses the drop seam, whose ownership-gated email keeps this
// silent. A confirm guards it: unlike a self-drop, this clears someone else.
const removeSeat = (signUpId: number) => {
    if (window.confirm(trans('group.scheduling_panel.agenda.assign.confirm_remove'))) {
        router.delete(route('sign-ups.destroy', { signUp: signUpId }), { preserveScroll: true });
    }
};

// --- Substituting on a Booking (#798, ADR-0032 §8) ---

// A seat on a Booking cannot be dropped; its holder hands it to a Member who could take it. The
// picker's list is the page's optional `substitutes` prop, loaded by a partial reload for this seat
// when the dialog opens; the PATCH re-checks the holder, the start and the substitute.
const substituting = ref<ShiftAgendaItem | null>(null);
const substitutesLoading = ref(false);
const substitutes = computed(() => (substitutesLoading.value ? null : props.substitutes));
const substituteForm = useForm<{ member_id: number | null }>({ member_id: null });

const substituteOpen = computed({
    get: () => substituting.value !== null,
    set: (open: boolean) => {
        if (!open) closeSubstitute();
    },
});

const closeSubstitute = () => {
    substituting.value = null;
    substituteForm.reset();
    substituteForm.clearErrors();
};

const openSubstitute = (shift: ShiftAgendaItem) => {
    if (shift.signup_id === null) return;

    substituteForm.reset();
    substituteForm.clearErrors();
    substituting.value = shift;
    substitutesLoading.value = true;

    // `preserveUrl` keeps the seat's id out of the address bar.
    router.reload({
        only: ['substitutes'],
        data: { substitute_for: shift.signup_id },
        preserveUrl: true,
        onFinish: () => {
            substitutesLoading.value = false;
        },
    });
};

const submitSubstitute = () => {
    const signUpId = substituting.value?.signup_id;
    if (!signUpId) return;

    substituteForm.patch(route('sign-ups.substitute', { signUp: signUpId }), {
        preserveScroll: true,
        onSuccess: () => closeSubstitute(),
    });
};

// --- Changing a seat's Tour (#791, ADR-0033 §6) ---

// The seat whose Tour is being changed, with its Shift; null when the dialog is closed. A schedule
// admin picks from every active Tour of the kind or none (`tours_offered`, sent only to them); the
// seat-holder picks from the Tours they may give (`tours`). The server re-checks both on PATCH.
const changingTour = ref<{ shift: ShiftAgendaItem; signUp: ShiftSignUp } | null>(null);
const changeTourForm = useForm<{ tour_id: number | null }>({ tour_id: null });
const changeTourAsOfficer = computed(() => (changingTour.value?.shift.tours_offered.length ?? 0) > 0);
const changeTourOptions = computed(() =>
    changingTour.value === null ? [] : changeTourAsOfficer.value ? changingTour.value.shift.tours_offered : changingTour.value.shift.tours,
);

const changeTourOpen = computed({
    get: () => changingTour.value !== null,
    set: (open: boolean) => {
        if (!open) closeChangeTour();
    },
});

const closeChangeTour = () => {
    changingTour.value = null;
    changeTourForm.reset();
    changeTourForm.clearErrors();
};

const openChangeTour = (shift: ShiftAgendaItem, signUp: ShiftSignUp) => {
    changeTourForm.clearErrors();
    changeTourForm.tour_id = signUp.tour_id;
    changingTour.value = { shift, signUp };
};

// The seat's Sign-up id: a schedule admin has it on every seat; the seat-holder's is the Shift's own.
const submitChangeTour = () => {
    const target = changingTour.value;
    const signUpId = target?.signUp.signup_id ?? target?.shift.signup_id;
    if (!signUpId) return;

    changeTourForm.patch(route('sign-ups.tour.update', { signUp: signUpId }), {
        preserveScroll: true,
        onSuccess: () => closeChangeTour(),
    });
};

// --- Shift authoring (#356 front end, PRD #352, ADR-0021 §2) — add / edit / delete ---

// The Scheduler's inline authoring on an opened Schedule, mirroring Schedule authoring above
// and gated the same way: the "New shift" control and each Shift's edit / delete answer to the
// server's `can` hints (the schedule-admin gate; `can.delete` folds in the zero-Sign-ups rule).
// Every mutation is re-checked by the Shift Form Requests regardless of what renders.

// The audience cases a Shift can carry (ShiftAudience) — the discovery filter the picker offers,
// labelled from the lang file. `group` is the default; `open` invites the whole org; `chosen`
// (#1012) offers it to picked Groups, only while the Group has "Choose who can sign up" on
// (`audience_choices`). An edited Shift already Chosen keeps the option shown after the setting
// goes off, so the server's "pick Group or Open" error lands on a visible choice.
const audienceChoices = computed(() => props.scheduling.audience_choices);
const shiftAudienceKept = ref(false);
const shiftAudiences = computed(() => shiftAudienceOptions(audienceChoices.value !== null, shiftAudienceKept.value));
const audienceGroupsError = (form: { errors: Record<string, string | undefined> }): string | undefined => form.errors.audience_group_ids;

// Switching to Chosen groups with nothing picked starts from the owning Group (#1012).
const seedChosen = (form: { audience: string; audience_group_ids: number[] }) => {
    form.audience_group_ids = seededChosenGroups(form.audience, form.audience_group_ids, audienceChoices.value?.owner_id ?? null);
};

// A Shift's times are instants on the org wall clock, like a Meeting's. A DateTimeField value
// has no zone of its own, so pre-fill renders the UTC instant on the org wall clock and the
// server reads what it sends back as org-local (App\Support\OrgTime) — saving an unedited Shift
// is a no-op. (Prior art: GroupMeetings' held_at.)
const toDateTimeLocal = (iso: string) => {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(iso));
    const part = (type: Intl.DateTimeFormatPartTypes) => parts.find((p) => p.type === type)?.value ?? '';
    return `${part('year')}-${part('month')}-${part('day')}T${part('hour')}:${part('minute')}`;
};

// The open Shift editor: 'create', the id of the Shift being edited, or null when closed.
const shiftMode = ref<'create' | number | null>(null);

// A Shift starts and ends on one day (#1003), so the dialog asks for a date and two grid times
// and sends them as the `starts_at` / `ends_at` pair the Shift endpoints take.
const shiftForm = useForm<ShiftDayTimes & { capacity: number; shift_kind_id: number | null; audience: string; audience_group_ids: number[] }>({
    date: '',
    starts_time: '',
    ends_time: '',
    capacity: 1,
    shift_kind_id: null,
    audience: 'group',
    audience_group_ids: [],
}).transform(({ date, starts_time, ends_time, ...rest }) => ({ ...rest, ...toShiftInstants({ date, starts_time, ends_time }) }));

// The server names its errors by the fields it receives (`starts_at`, `ends_at`), not the
// dialog's: a `starts_at` error shows under Date; an `ends_at` one (end before start, or outside
// the Schedule's range) under End time.
const shiftErrorFor = (field: 'starts_at' | 'ends_at'): string | undefined => (shiftForm.errors as Record<string, string | undefined>)[field];

// The edited Shift's own kind when the picker does not offer it — the Group's group-tour kind
// on an ordinary Schedule (#1003), or a retired kind — so the picker shows it rather than a
// blank. The server lets a Shift keep its own kind on edit.
const shiftKindKept = ref<ShiftKind | null>(null);
const shiftKindOptions = computed(() =>
    shiftKindKept.value ? [...props.scheduling.shift_kinds, shiftKindKept.value] : props.scheduling.shift_kinds,
);

// The end-before-start error, shown on End time before submit; the server refuses the same.
const shiftEndError = computed(() =>
    endsAfterStart(shiftForm.starts_time, shiftForm.ends_time) ? undefined : trans('group.scheduling_panel.shift_ends_before_start'),
);

const shiftDialogOpen = computed({
    get: () => shiftMode.value !== null,
    set: (open: boolean) => {
        if (!open) closeShift();
    },
});

const shiftDialogTitle = computed(() =>
    trans(shiftMode.value === 'create' ? 'group.scheduling_panel.create_shift_title' : 'group.scheduling_panel.edit_shift_title'),
);

const openShiftCreate = () => {
    shiftForm.reset();
    shiftForm.clearErrors();
    shiftKindKept.value = null;
    shiftAudienceKept.value = false;
    const open = props.scheduling.open;
    if (open) shiftForm.date = defaultShiftDate(open.today, open.starts_on, open.ends_on);
    shiftMode.value = 'create';
};

const openShiftEdit = (shift: ShiftAgendaItem) => {
    // A group tour's Shift is changed through its Booking (#796).
    if (shift.booking?.edit) {
        openBookingEdit(shift);
        return;
    }
    Object.assign(shiftForm, splitShiftInstants(toDateTimeLocal(shift.starts_at), toDateTimeLocal(shift.ends_at)));
    shiftForm.capacity = shift.capacity;
    shiftForm.shift_kind_id = shift.shift_kind_id;
    shiftKindKept.value =
        shift.shift_kind_id !== null && shift.kind !== null && !props.scheduling.shift_kinds.some((kind) => kind.id === shift.shift_kind_id)
            ? { id: shift.shift_kind_id, name: shift.kind }
            : null;
    shiftForm.audience = shift.audience;
    // Only Groups still pickable: a Group archived since the save has no tick box, and the
    // server refuses it, so keeping it would trap every edit of the Shift.
    const pickable = new Set(audienceChoices.value?.groups.map((group) => group.id) ?? []);
    shiftForm.audience_group_ids = shift.audience_groups.map((group) => group.id).filter((id) => pickable.has(id));
    shiftAudienceKept.value = shift.audience === 'chosen';
    shiftForm.clearErrors();
    shiftMode.value = shift.id;
};

watch(
    () => shiftForm.audience,
    () => seedChosen(shiftForm),
);

const closeShift = () => {
    shiftMode.value = null;
    shiftForm.reset();
};

const submitShift = () => {
    if (shiftEndError.value) return;
    const onSuccess = () => closeShift();
    if (shiftMode.value === 'create') {
        if (props.scheduling.open === null) return;
        shiftForm.post(route('shifts.store', { schedule: props.scheduling.open.id }), { preserveScroll: true, onSuccess });
    } else if (shiftMode.value !== null) {
        shiftForm.patch(route('shifts.update', { shift: shiftMode.value }), { preserveScroll: true, onSuccess });
    }
};

// Delete confirms before firing, matching the Schedule delete's shape. The button only
// renders where `can.delete` holds — a schedule admin, and the Shift at zero Sign-ups.
const destroyShift = (shift: ShiftAgendaItem) => {
    if (shift.booking?.can_delete) {
        destroyBooking(shift);
        return;
    }
    if (window.confirm(trans('group.scheduling_panel.confirm_delete_shift'))) {
        router.delete(route('shifts.destroy', { shift: shift.id }), { preserveScroll: true });
    }
};

// --- Write my shift (#585, PRD #576, ADR-0026 §1, §2) — a self-serve Member's own authoring ---

// What a Member writes — distinct from the Scheduler's authoring above: a Gallery Interpreter
// picks a station, a start and a count of units, and their Shift and Sign-up are written in one
// step. Gated by the server's `can.createSelfServe` (the button) and `can.manageSelfServe` (the
// owner's edit/delete); every write is re-checked by the self-serve Form Requests regardless of
// what renders.

// The unit picker's options: 1 to the fixed ceiling of 8 (Shift::SELF_SERVE_MAX_UNITS).
const SELF_SERVE_MAX_UNITS = 8;
const unitOptions = Array.from({ length: SELF_SERVE_MAX_UNITS }, (_, index) => index + 1);

// Self-serve starts step in 15-minute grid slots (ADR-0026 §2) — coarser than the Scheduler
// form's five minutes, and the same grid the server enforces (`OnMinuteGrid(15)`).
const SELF_SERVE_STEP_MINUTES = 15;

// The open editor: 'create', the id of the Shift being edited, or null when closed.
const selfServeMode = ref<'create' | number | null>(null);

const writeShiftForm = useForm<{
    shift_kind_id: number | null;
    starts_at: string;
    units: number;
    objects: number[];
    acknowledge_station_clash: boolean;
}>({
    shift_kind_id: null,
    starts_at: '',
    units: 1,
    objects: [],
    // Waves the station clash warning through (#588, ADR-0026 §5). False on the first submit;
    // the confirm dialog sets it true and resubmits.
    acknowledge_station_clash: false,
});

// The station clash confirm (#588, ADR-0026 §5) — open when the last submit came back with the
// station's distinct warning on `shift_kind_id`. The Member confirms to go ahead or cancels back
// to the form. Compared against the translated warning, the one `shift_kind_id` error that offers
// a way through rather than a correction.
const stationClashPending = ref(false);
const isStationClash = (message: string | undefined) => message === trans('group.scheduling_panel.self_serve.station_clash');

const selfServeDialogOpen = computed({
    get: () => selfServeMode.value !== null,
    set: (open: boolean) => {
        if (!open) closeSelfServe();
    },
});

const selfServeDialogTitle = computed(() =>
    trans(selfServeMode.value === 'create' ? 'group.scheduling_panel.self_serve.create_title' : 'group.scheduling_panel.self_serve.edit_title'),
);

// The derived end, shown live beside the units picker. The DateTimeField start carries no zone,
// so it is read as a UTC instant purely for the minute arithmetic and formatted back in UTC — the
// wall-clock end then matches the wall-clock start the Member typed. Empty until a start is set.
const selfServeEnd = computed(() => {
    if (writeShiftForm.starts_at === '') return '';

    const start = new Date(`${writeShiftForm.starts_at}:00Z`);
    if (Number.isNaN(start.getTime())) return '';

    const end = deriveEndsAt(start, writeShiftForm.units, props.selfServeUnitMinutes);

    return trans('group.scheduling_panel.self_serve.ends_at_preview', {
        time: new Intl.DateTimeFormat(page.props.locale, { timeStyle: 'short', timeZone: 'UTC' }).format(end),
    });
});

// The default start: now rounded up to the next quarter hour, so the picker opens on a valid grid
// slot the Member can save straight away (the desk case). Rounded on the instant, rendered on the
// org wall clock like every other Shift time.
const nextQuarterHourLocal = () => {
    const step = 15 * 60 * 1000;
    const rounded = new Date(Math.ceil(Date.now() / step) * step);
    return toDateTimeLocal(rounded.toISOString());
};

const openSelfServeCreate = () => {
    writeShiftForm.reset();
    writeShiftForm.clearErrors();
    writeShiftForm.starts_at = nextQuarterHourLocal();
    writeKept.value = [];
    selfServeMode.value = 'create';
};

const openSelfServeEdit = (shift: ShiftAgendaItem) => {
    writeShiftForm.shift_kind_id = shift.shift_kind_id;
    writeShiftForm.starts_at = toDateTimeLocal(shift.starts_at);
    // The count is not stored, so recover it from the span and the Group's unit length.
    const span = (new Date(shift.ends_at).getTime() - new Date(shift.starts_at).getTime()) / (props.selfServeUnitMinutes * 60 * 1000);
    writeShiftForm.units = Math.max(1, Math.round(span));
    // The Objects are replaced whole (#586), so the edit round-trips the seat's current ones.
    writeKept.value = seatObjects(shift);
    writeShiftForm.objects = writeKept.value.map((object) => object.id);
    writeShiftForm.clearErrors();
    selfServeMode.value = shift.id;
};

// The Objects held at the written start and length, shown "Taken at" in the picker (#1061,
// ADR-0039 §7). An edit names its Shift, so the owner's own seat is not held against them.
const writeHeld = useHeldObjects(
    () => props.groupSlug,
    () => {
        if (!hasObjects.value || selfServeMode.value === null || writeShiftForm.starts_at === '') return null;

        return {
            starts_at: writeShiftForm.starts_at,
            units: writeShiftForm.units,
            ...(writeShiftForm.shift_kind_id !== null ? { shift_kind_id: writeShiftForm.shift_kind_id } : {}),
            ...(typeof selfServeMode.value === 'number' ? { editing: selfServeMode.value } : {}),
        };
    },
);

const closeSelfServe = () => {
    selfServeMode.value = null;
    stationClashPending.value = false;
    writeShiftForm.reset();
};

const submitSelfServe = () => {
    const onSuccess = () => closeSelfServe();
    // A station clash comes back as the distinct warning on `shift_kind_id`; open the confirm
    // instead of leaving it as a plain field error, so Continue can wave it through.
    const onError = (errors: Record<string, string>) => {
        if (isStationClash(errors.shift_kind_id)) stationClashPending.value = true;
    };
    if (selfServeMode.value === 'create') {
        if (props.scheduling.open === null) return;
        writeShiftForm.post(route('self-serve-shifts.store', { schedule: props.scheduling.open.id }), { preserveScroll: true, onSuccess, onError });
    } else if (selfServeMode.value !== null) {
        writeShiftForm.patch(route('self-serve-shifts.update', { shift: selfServeMode.value }), { preserveScroll: true, onSuccess, onError });
    }
};

// Continue past the warning: acknowledge and resubmit — the server skips the check this time.
const confirmStationClash = () => {
    stationClashPending.value = false;
    writeShiftForm.acknowledge_station_clash = true;
    submitSelfServe();
};

// Cancel: drop back to the form with the warning cleared, the acknowledgement reset so the next
// submit is checked afresh.
const cancelStationClash = () => {
    stationClashPending.value = false;
    writeShiftForm.acknowledge_station_clash = false;
    writeShiftForm.clearErrors('shift_kind_id');
};

const destroySelfServe = (shift: ShiftAgendaItem) => {
    if (window.confirm(trans('group.scheduling_panel.self_serve.confirm_delete'))) {
        router.delete(route('self-serve-shifts.destroy', { shift: shift.id }), { preserveScroll: true });
    }
};

// --- Bulk-create / bulk-delete Shifts (#362 front end, PRD #352, ADR-0021 §2) ---

// The labour-saver that makes a month one form run: one Shift on every chosen weekday
// across a date range, and its symmetric undo on the same filter. It adds no interval and
// no stored pattern — the weekdays and range live only in this form (ADR-0021 §2). Gated by
// the same schedule-admin verdict as single-Shift authoring (`can.update`).

// The seven weekdays, labelled in the active locale. Index is the Carbon day number
// (0 = Sunday … 6 = Saturday) the server fans out on; a fixed reference week formatted in
// UTC keeps each label on its own day regardless of the viewer's device zone. The stamped
// wall-clock times are read org-local server-side, matching the Agenda's day grouping.
const WEEKDAYS = computed(() =>
    ALL_DAYS.map((index) => ({
        value: index,
        label: new Intl.DateTimeFormat(page.props.locale, { weekday: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2023, 0, 1 + index))),
    })),
);

const bulkOpen = ref(false);

// One run takes one or more start / end pairs (#734): a Group that runs the same Shift
// three times a day enters each time once, and every pair lands on every chosen weekday.
// `key` is client-only: TimeField holds a half-picked time in its own state, so a row keeps
// a stable key when a row above it is removed. It is stripped before the run is sent.
type BulkTime = { key: number; starts_time: string; ends_time: string };
let nextBulkTimeKey = 1;

const bulkForm = useForm<{
    times: BulkTime[];
    capacity: number;
    shift_kind_id: number | null;
    new_shift_kind_id: number | null;
    days_of_week: number[];
    from_date: string;
    to_date: string;
    audience: string;
    audience_group_ids: number[];
}>({
    times: [{ key: 0, starts_time: '', ends_time: '' }],
    capacity: 1,
    shift_kind_id: null,
    new_shift_kind_id: null,
    days_of_week: [],
    from_date: '',
    to_date: '',
    audience: 'group',
    audience_group_ids: [],
}).transform((data) => ({ ...data, times: data.times.map(({ starts_time, ends_time }) => ({ starts_time, ends_time })) }));

// Change kind (#1097) is its own mode of the dialog: picking it swaps the create-only fields and
// the Create / Delete buttons for the new-kind picker, so the dialog only ever offers one action.
// Closing or cancelling the dialog leaves the mode.
const changingKind = ref(false);

const openBulk = () => {
    bulkForm.reset();
    bulkForm.clearErrors();
    changingKind.value = false;
    // Seed the range from the opened Schedule so a full-month run is a few clicks, not typing.
    if (props.scheduling.open) {
        bulkForm.from_date = props.scheduling.open.starts_on;
        bulkForm.to_date = props.scheduling.open.ends_on;
    }
    bulkOpen.value = true;
};

const bulkDialogOpen = computed({
    get: () => bulkOpen.value,
    set: (open: boolean) => {
        if (!open) closeBulk();
    },
});

watch(
    () => bulkForm.audience,
    () => seedChosen(bulkForm),
);

const closeBulk = () => {
    bulkOpen.value = false;
    changingKind.value = false;
    bulkForm.reset();
};

const addBulkTime = () => bulkForm.times.push({ key: nextBulkTimeKey++, starts_time: '', ends_time: '' });
const removeBulkTime = (index: number) => bulkForm.times.splice(index, 1);

// The server names a bad pair by its index (`times.1.ends_time`), so each row reads its own error.
const bulkTimeError = (index: number, field: 'starts_time' | 'ends_time'): string | undefined =>
    (bulkForm.errors as Record<string, string | undefined>)[`times.${index}.${field}`];

// The run report rides back in the shared `flash` prop (HandleInertiaRequests). It is
// output, not an error — so it renders on the page, dismissable, until the next run or a
// manual dismiss. A fresh run clears the dismissal so its own report shows.
const reportDismissed = ref(false);
const shiftsReport = computed(() => (reportDismissed.value ? null : (page.props.flash?.shiftsBulk ?? null)));

// Every action posts the same filter; only the verb differs. On success the dialog closes,
// the dismissal resets so the fresh report shows, and the run's own errors surface per field.
const runBulk = (action: 'create' | 'delete' | 'change') => {
    const onSuccess = () => {
        reportDismissed.value = false;
        closeBulk();
    };
    if (props.scheduling.open === null) return;
    const schedule = props.scheduling.open.id;

    if (action === 'create') {
        bulkForm.post(route('shifts.bulk-store', { schedule }), { preserveScroll: true, onSuccess });
    } else if (action === 'change') {
        // Rewrites many rows at once, so it confirms first. The filter's kind names the Shifts'
        // current kind.
        if (window.confirm(trans('group.scheduling_panel.bulk.confirm_change'))) {
            bulkForm.patch(route('shifts.bulk-update', { schedule }), { preserveScroll: true, onSuccess });
        }
    } else if (window.confirm(trans('group.scheduling_panel.bulk.confirm_delete'))) {
        // Bulk-delete removes many rows at once, so it confirms first. It carries the same
        // filter the create form holds (delete via useForm sends the form's fields).
        bulkForm.delete(route('shifts.bulk-destroy', { schedule }), { preserveScroll: true, onSuccess });
    }
};

// --- Bulk-place / bulk-remove a Member's Sign-ups (#363 front end, PRD #352, ADR-0021 §5) ---

// The Member-in-Schedule labour-saver that retires Reception's fortnight: one regular placed
// across every Shift a filter names — weekly or biweekly — in a single run, and unwound the
// same way. Deliberately distinct from bulk-creating Shifts (#362): a different actor's
// different moment, so it is its own entry point and form. The interval and its anchor live
// only in this form; no pattern is stored (ADR-0021 §5). Gated by the same schedule-admin
// verdict (`can.update`) that reveals the placeable roster; the server re-checks the gate,
// both sign-up floors, capacity and the one-seat rule on write regardless.

// The two intervals the form offers — every week, or alternating weeks phased from an anchor.
const INTERVALS = ['weekly', 'biweekly'] as const;

const bulkAssignOpen = ref(false);

const bulkAssignForm = useForm<{
    member_id: number | null;
    starts_time: string;
    ends_time: string;
    days_of_week: number[];
    from_date: string;
    to_date: string;
    interval: 'weekly' | 'biweekly';
    anchor_date: string;
}>({
    member_id: null,
    starts_time: '',
    ends_time: '',
    days_of_week: [],
    from_date: '',
    to_date: '',
    interval: 'weekly',
    anchor_date: '',
});

const openBulkAssign = () => {
    bulkAssignForm.reset();
    bulkAssignForm.clearErrors();
    // Seed the range and the biweekly anchor from the opened Schedule so a full run is a few
    // clicks, not typing; the anchor defaults to the range start and only matters biweekly.
    if (props.scheduling.open) {
        bulkAssignForm.from_date = props.scheduling.open.starts_on;
        bulkAssignForm.to_date = props.scheduling.open.ends_on;
        bulkAssignForm.anchor_date = props.scheduling.open.starts_on;
    }
    bulkAssignOpen.value = true;
};

const bulkAssignDialogOpen = computed({
    get: () => bulkAssignOpen.value,
    set: (open: boolean) => {
        if (!open) closeBulkAssign();
    },
});

const closeBulkAssign = () => {
    bulkAssignOpen.value = false;
    bulkAssignForm.reset();
};

// The run report rides back in the shared `flash` prop, like the bulk-Shift report — output,
// not an error, so it renders on the page, dismissable, until the next run or a manual
// dismiss. Kept apart from the Shift report: distinct counts (seats filled / cleared) and its
// own flash key, so a placement run and a Shift run never overwrite each other's report.
const assignReportDismissed = ref(false);
const assignmentsReport = computed(() => (assignReportDismissed.value ? null : (page.props.flash?.assignmentsBulk ?? null)));

// Both actions post the same filter; only the verb differs. Remove confirms first — it clears
// someone else's seats, plural. On success the dialog closes, the dismissal resets so the
// fresh report shows, and the run's own errors surface per field.
const runBulkAssign = (action: 'place' | 'remove') => {
    const onSuccess = () => {
        assignReportDismissed.value = false;
        closeBulkAssign();
    };
    if (props.scheduling.open === null) return;
    const schedule = props.scheduling.open.id;

    if (action === 'place') {
        bulkAssignForm.post(route('assignments.bulk-store', { schedule }), { preserveScroll: true, onSuccess });
    } else if (window.confirm(trans('group.scheduling_panel.bulk_assign.confirm_remove'))) {
        // Bulk-remove clears many seats at once — someone else's — so it confirms first. It
        // carries the same filter the place form holds (delete via useForm sends its fields).
        bulkAssignForm.delete(route('assignments.bulk-destroy', { schedule }), { preserveScroll: true, onSuccess });
    }
};
</script>

<template>
    <div class="flex flex-col gap-4">
        <!-- My sign-ups (#449, ADR-0023 §5) — the outstanding-shifts panel: the viewer's own
             upcoming Shifts and any past Shift still owed a number, crossing Schedules. Absent
             (not empty) when there is nothing to show, so it renders only when the list is
             non-empty. Each Shift is the shared ShiftCard, so a number is filed straight from
             here through the same seam as the Agenda. -->
        <!-- The panel collapses (#830) so a phone reaches the Schedule without scrolling past it.
             It stays closed across Schedules, and the heading is the toggle. No inner scroll box:
             the page keeps its one scroll. -->
        <Collapsible
            v-if="mine.length"
            v-model:open="mineOpen"
            as="section"
            class="group/mine flex flex-col gap-2"
            :aria-label="trans('group.scheduling_panel.mine.aria_label')"
        >
            <h3 class="text-muted-foreground text-sm font-medium tracking-wide uppercase">
                <CollapsibleTrigger
                    class="hover:text-foreground focus-visible:ring-ring flex items-center gap-1.5 text-left uppercase transition-colors focus-visible:ring-2 focus-visible:outline-none pointer-coarse:min-h-11"
                    :aria-label="trans('group.scheduling_panel.mine.toggle')"
                >
                    <PhCaretRight class="size-4 shrink-0 transition-transform group-data-[state=open]/mine:rotate-90" aria-hidden="true" />
                    {{ trans('group.scheduling_panel.mine.heading') }}
                </CollapsibleTrigger>
            </h3>
            <CollapsibleContent class="-mx-1 -mb-1 flex flex-col gap-2 px-1 pb-1">
                <p class="text-muted-foreground text-sm">{{ mineSubtitle }}</p>
                <ShiftCard
                    v-for="shift in mine"
                    :key="shift.id"
                    :shift="shift"
                    show-date
                    :collects-visitor-count="collectsVisitorCount"
                    :collects-extra-interactions="collectsExtraInteractions"
                    :collects-visitor-provenance="collectsVisitorProvenance"
                    @take="take"
                    @drop="drop"
                    @substitute="openSubstitute"
                    @assign="openAssign"
                    @remove="removeSeat"
                    @change-tour="openChangeTour"
                    @edit="openShiftEdit"
                    @delete="destroyShift"
                    @record="record"
                />
            </CollapsibleContent>
        </Collapsible>

        <div v-if="(canCreate || bookingOptions || canViewPast) && !scheduling.open" class="flex flex-wrap items-center justify-end gap-2">
            <!-- Past schedules (ADR-0037 §4) — to the past list, and from it back to the current one. -->
            <TextLink v-if="scheduling.showing_past" :href="listHref" class="mr-auto inline-flex items-center gap-1.5 text-sm">
                <PhArrowLeft class="size-4 shrink-0" />
                {{ trans('group.scheduling_panel.current_link') }}
            </TextLink>
            <TextLink v-else-if="canViewPast" :href="pastHref" class="mr-auto inline-flex items-center gap-1.5 text-sm">
                <PhClockCounterClockwise class="size-4 shrink-0" />
                {{ trans('group.scheduling_panel.past_link') }}
            </TextLink>
            <Button
                v-if="bookingOptions"
                type="button"
                :variant="canCreate ? 'outline' : 'default'"
                size="sm"
                class="gap-1.5"
                @click="bookingOpen = true"
            >
                <PhPlus class="size-4" />
                {{ trans('group.bookings.add') }}
            </Button>
            <Button v-if="canCreate" type="button" size="sm" class="gap-1.5" @click="openCreate">
                <PhPlus class="size-4" />
                {{ trans('group.scheduling_panel.new') }}
            </Button>
        </div>

        <!-- One Schedule, addressed by permalink: its header card, then the Agenda's
             day-grouped Shifts. -->
        <template v-if="scheduling.open">
            <TextLink :href="listHref" class="inline-flex items-center gap-1.5 text-sm">
                <PhArrowLeft class="size-4 shrink-0" />
                {{ trans('group.scheduling_panel.back_to_list') }}
            </TextLink>

            <Card>
                <CardHeader>
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="flex flex-col gap-1">
                            <CardTitle class="text-rom-ink flex flex-wrap items-center gap-2 text-lg">
                                {{ scheduling.open.name }}
                                <Badge v-if="scheduling.open.state === 'draft'" variant="secondary">
                                    {{ trans('group.scheduling_panel.draft_badge') }}
                                </Badge>
                            </CardTitle>
                            <p class="text-muted-foreground text-sm">{{ dateRange(scheduling.open.starts_on, scheduling.open.ends_on) }}</p>
                        </div>
                        <!-- Capped at the header's width so the controls wrap on a phone (#648)
                             instead of pushing Delete off-screen. -->
                        <div class="flex max-w-full shrink-0 flex-wrap items-center gap-1">
                            <!-- Email control (#490, ADR-0024 §6.3) — led by "Sign-ups on this
                                 Schedule", then the Group's Audiences. Present for every reader
                                 who can open the Schedule; the picker rule narrows the menu. -->
                            <EmailMenu
                                context="schedule"
                                :context-subject="String(scheduling.open.id)"
                                :group-name="groupName"
                                :roster="emailRoster"
                                :reason="emailReason"
                            />
                            <Button
                                v-if="scheduling.open.can.update"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="gap-1.5"
                                @click="openEdit(scheduling.open)"
                            >
                                <PhPencilSimple class="size-4" />
                                {{ trans('group.scheduling_panel.edit') }}
                            </Button>
                            <Button
                                v-if="scheduling.open.state === 'draft' && scheduling.open.can.publish"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="gap-1.5"
                                @click="setState(scheduling.open, 'published')"
                            >
                                <PhEye class="size-4" />
                                {{ trans('group.scheduling_panel.publish') }}
                            </Button>
                            <Button
                                v-if="scheduling.open.state === 'published' && scheduling.open.can.unpublish"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="gap-1.5"
                                @click="setState(scheduling.open, 'draft')"
                            >
                                <PhEyeSlash class="size-4" />
                                {{ trans('group.scheduling_panel.unpublish') }}
                            </Button>
                            <Button
                                v-if="scheduling.open.can.delete"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="gap-1.5"
                                @click="destroy(scheduling.open)"
                            >
                                <PhTrash class="size-4" />
                                {{ trans('group.scheduling_panel.delete') }}
                            </Button>
                        </div>
                    </div>
                </CardHeader>
                <CardContent v-if="scheduling.open.description">
                    <p class="text-rom-ink text-base whitespace-pre-line">{{ scheduling.open.description }}</p>
                </CardContent>
            </Card>

            <!-- Shift authoring (#356 / #362 front end) — the "New shift" and "Bulk shifts"
                 controls on an opened Schedule, gated by the same schedule-admin verdict as
                 Schedule editing (`can.update`). Shown even on an empty Schedule so the first
                 Shift, single or in bulk, can be added. -->
            <!-- Add group tour (#795) — on a month's group-tour Schedule, whose Shifts come only from
                 Bookings, so the Shift authoring controls below give way to it. -->
            <div v-if="scheduling.open.is_group_tour && bookingOptions" class="flex flex-wrap justify-end gap-2">
                <Button type="button" size="sm" class="gap-1.5" @click="bookingOpen = true">
                    <PhPlus class="size-4" />
                    {{ trans('group.bookings.add') }}
                </Button>
            </div>
            <div v-if="scheduling.open.can.update && !scheduling.open.is_group_tour" class="flex flex-wrap justify-end gap-2">
                <Button type="button" variant="outline" size="sm" class="gap-1.5" @click="openBulkAssign">
                    <PhUserPlus class="size-4" />
                    {{ trans('group.scheduling_panel.bulk_assign.open') }}
                </Button>
                <Button type="button" variant="outline" size="sm" class="gap-1.5" @click="openBulk">
                    <PhStack class="size-4" />
                    {{ trans('group.scheduling_panel.bulk.open') }}
                </Button>
                <Button type="button" size="sm" class="gap-1.5" @click="openShiftCreate">
                    <PhPlus class="size-4" />
                    {{ trans('group.scheduling_panel.new_shift') }}
                </Button>
            </div>

            <!-- Write my shift (#585, ADR-0026 §1) — the Member's own authoring, shown when the
                 server says this viewer may write a self-serve Shift here (`can.createSelfServe`):
                 a member of a self-serve group who clears both sign-up floors, on a published
                 schedule. Docents and Visitor Guides, and any non-member, never see it. -->
            <div v-if="scheduling.open.can.createSelfServe" class="flex flex-wrap justify-end gap-2">
                <Button type="button" size="sm" class="gap-1.5" @click="openSelfServeCreate">
                    <PhPlus class="size-4" />
                    {{ trans('group.scheduling_panel.self_serve.write') }}
                </Button>
            </div>

            <!-- Bulk run report (#362 front end) — a run is N single writes plus this report:
                 how many were written or removed, and every skipped row with its reason, as
                 output rather than an error. Rides back in the shared `flash` prop; dismissable. -->
            <div v-if="shiftsReport" class="bg-muted/40 flex flex-col gap-2 rounded-md border p-4" role="status" aria-live="polite">
                <div class="flex items-start justify-between gap-2">
                    <p class="text-rom-ink text-sm font-medium">
                        <template v-if="shiftsReport.created !== undefined">
                            {{ transChoice('group.scheduling_panel.bulk.report.created', shiftsReport.created) }}
                        </template>
                        <template v-else-if="shiftsReport.deleted !== undefined">
                            {{ transChoice('group.scheduling_panel.bulk.report.deleted', shiftsReport.deleted) }}
                        </template>
                        <template v-else-if="shiftsReport.changed !== undefined">
                            {{ transChoice('group.scheduling_panel.bulk.report.changed', shiftsReport.changed) }}
                        </template>
                    </p>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-6 shrink-0"
                        :aria-label="trans('group.scheduling_panel.bulk.report.dismiss')"
                        @click="reportDismissed = true"
                    >
                        <PhX class="size-4" />
                    </Button>
                </div>
                <div v-if="shiftsReport.skipped.length" class="flex flex-col gap-1">
                    <p class="text-muted-foreground text-xs font-medium tracking-wide uppercase">
                        {{ transChoice('group.scheduling_panel.bulk.report.skipped_heading', shiftsReport.skipped.length) }}
                    </p>
                    <ul class="text-muted-foreground flex flex-col gap-0.5 text-sm">
                        <li v-for="(row, index) in shiftsReport.skipped" :key="index">
                            <span v-if="row.date" class="text-rom-ink font-medium">{{ reportWhen(row.date, row.time) }} — </span>
                            {{ trans(row.reason) }}
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Bulk-assignment run report (#363 front end) — a placement run is N single writes
                 plus this report: how many seats were filled or cleared, and every skipped row
                 with its reason, as output rather than an error. Rides back in the shared `flash`
                 prop; dismissable. Kept distinct from the Shift report above. -->
            <div v-if="assignmentsReport" class="bg-muted/40 flex flex-col gap-2 rounded-md border p-4" role="status" aria-live="polite">
                <div class="flex items-start justify-between gap-2">
                    <p class="text-rom-ink text-sm font-medium">
                        <template v-if="assignmentsReport.created !== undefined">
                            {{ transChoice('group.scheduling_panel.bulk_assign.report.placed', assignmentsReport.created) }}
                        </template>
                        <template v-else-if="assignmentsReport.removed !== undefined">
                            {{ transChoice('group.scheduling_panel.bulk_assign.report.removed', assignmentsReport.removed) }}
                        </template>
                    </p>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-6 shrink-0"
                        :aria-label="trans('group.scheduling_panel.bulk_assign.report.dismiss')"
                        @click="assignReportDismissed = true"
                    >
                        <PhX class="size-4" />
                    </Button>
                </div>
                <div v-if="assignmentsReport.skipped.length" class="flex flex-col gap-1">
                    <p class="text-muted-foreground text-xs font-medium tracking-wide uppercase">
                        {{ transChoice('group.scheduling_panel.bulk_assign.report.skipped_heading', assignmentsReport.skipped.length) }}
                    </p>
                    <ul class="text-muted-foreground flex flex-col gap-0.5 text-sm">
                        <li v-for="(row, index) in assignmentsReport.skipped" :key="index">
                            {{ trans(row.reason) }}
                        </li>
                    </ul>
                </div>
            </div>

            <!-- View toggle (#360) — the reader chooses Agenda or Calendar; the Scheduler
                 has no equivalent control in the authoring form. Presentation only: it hits
                 no route and only shows once there are Shifts to lay out either way. -->
            <div v-if="agenda.length" class="flex flex-wrap items-center justify-between gap-2">
                <!-- Master open/close-all for foreign open Shifts (#361) — expands every band in
                     Agenda, turns the Calendar's foreign chips on. Shown only when there is
                     something to find, so the control never promises an empty discovery. -->
                <Button
                    v-if="hasForeign"
                    type="button"
                    size="sm"
                    :variant="foreignExpanded ? 'default' : 'outline'"
                    class="gap-1.5"
                    :aria-pressed="foreignExpanded"
                    @click="foreignExpanded = !foreignExpanded"
                >
                    <PhBinoculars class="size-4" />
                    {{ trans(foreignExpanded ? 'group.scheduling_panel.foreign.hide_all' : 'group.scheduling_panel.foreign.show_all') }}
                </Button>
                <span v-else></span>

                <ViewToggle v-model="view" />
            </div>

            <!-- Agenda (#355) — the Schedule's Shifts, grouped by day on the org wall clock.
                 Reads the same at 3 days or 30. Each Shift is the shared ShiftCard, so the
                 Calendar's day sheet shows the same facts and affordances. -->
            <section
                v-if="agenda.length && view === 'agenda'"
                class="flex flex-col gap-4"
                :aria-label="trans('group.scheduling_panel.agenda.aria_label')"
            >
                <Button
                    v-if="!showEarlier && agendaSplit.earlier.length"
                    type="button"
                    variant="link"
                    class="self-start px-0"
                    @click="showEarlier = true"
                >
                    {{ trans('group.scheduling_panel.agenda.show_earlier') }}
                </Button>
                <div v-for="day in agendaDays" :key="day.date" class="flex flex-col gap-2">
                    <h3 class="text-muted-foreground text-sm font-medium tracking-wide uppercase">{{ formatDay(day.date) }}</h3>
                    <ShiftCard
                        v-for="shift in day.shifts"
                        :key="shift.id"
                        :shift="shift"
                        :collects-visitor-count="collectsVisitorCount"
                        :collects-extra-interactions="collectsExtraInteractions"
                        :collects-visitor-provenance="collectsVisitorProvenance"
                        :email-group-name="groupName"
                        :can-email-signups="scheduling.open?.can.emailSignups ?? false"
                        allow-self-serve-controls
                        @take="take"
                        @drop="drop"
                        @substitute="openSubstitute"
                        @assign="openAssign"
                        @remove="removeSeat"
                        @change-tour="openChangeTour"
                        @edit="openShiftEdit"
                        @delete="destroyShift"
                        @edit-self-serve="openSelfServeEdit"
                        @delete-self-serve="destroySelfServe"
                        @record="record"
                    />
                    <!-- Foreign open Shifts other Groups advertise (#361) — always present but
                         collapsed to one line, banded and attributed by owning Group, kept apart
                         from this Group's own Shifts above. -->
                    <ForeignShiftBand
                        v-for="band in day.bands"
                        :key="`${day.date}-${band.group}`"
                        :band="band"
                        :expanded="foreignExpanded"
                        @take="take"
                        @drop="drop"
                        @change-tour="openChangeTour"
                    />
                </div>
            </section>

            <!-- Calendar (#360) — the same Shifts laid out as a month grid; a day opens a
                 sheet of the same ShiftCards. -->
            <ScheduleCalendar
                v-else-if="agenda.length && view === 'calendar'"
                :agenda="ownAgenda"
                :foreign="foreignAgenda"
                :foreign-expanded="foreignExpanded"
                :starts-on="scheduling.open.starts_on"
                :ends-on="scheduling.open.ends_on"
                :opens-on="scheduling.open.opens_on"
                :today="scheduling.open.today"
                :group-name="groupName"
                :can-email-signups="scheduling.open.can.emailSignups"
                @take="take"
                @drop="drop"
                @substitute="openSubstitute"
                @assign="openAssign"
                @remove="removeSeat"
                @change-tour="openChangeTour"
                @edit="openShiftEdit"
                @delete="destroyShift"
                @edit-self-serve="openSelfServeEdit"
                @delete-self-serve="destroySelfServe"
            />

            <!-- Honest empty state — the Schedule is published but holds no Shifts yet. -->
            <p v-else class="text-muted-foreground py-8 text-center text-sm">{{ trans('group.scheduling_panel.agenda.empty') }}</p>
        </template>

        <!-- The list — current & upcoming, or the officer's Past Schedules (ADR-0037 §4). -->
        <template v-else-if="scheduling.schedules.length">
            <section class="flex flex-col gap-3">
                <Card v-for="schedule in scheduling.schedules" :key="schedule.id">
                    <CardHeader>
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="flex flex-col gap-1">
                                <CardTitle class="flex flex-wrap items-center gap-2 text-lg">
                                    <TextLink :href="schedule.url" class="text-rom-ink font-semibold">{{ schedule.name }}</TextLink>
                                    <Badge v-if="schedule.state === 'draft'" variant="secondary">
                                        {{ trans('group.scheduling_panel.draft_badge') }}
                                    </Badge>
                                </CardTitle>
                                <p class="text-muted-foreground text-sm">{{ dateRange(schedule.starts_on, schedule.ends_on) }}</p>
                            </div>
                            <div v-if="schedule.can.update || schedule.can.delete" class="flex max-w-full shrink-0 flex-wrap gap-1">
                                <Button
                                    v-if="schedule.can.update"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="gap-1.5"
                                    @click="openEdit(schedule)"
                                >
                                    <PhPencilSimple class="size-4" />
                                    {{ trans('group.scheduling_panel.edit') }}
                                </Button>
                                <Button
                                    v-if="schedule.state === 'draft' && schedule.can.publish"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="gap-1.5"
                                    @click="setState(schedule, 'published')"
                                >
                                    <PhEye class="size-4" />
                                    {{ trans('group.scheduling_panel.publish') }}
                                </Button>
                                <Button
                                    v-if="schedule.state === 'published' && schedule.can.unpublish"
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="gap-1.5"
                                    @click="setState(schedule, 'draft')"
                                >
                                    <PhEyeSlash class="size-4" />
                                    {{ trans('group.scheduling_panel.unpublish') }}
                                </Button>
                                <Button v-if="schedule.can.delete" type="button" variant="ghost" size="sm" class="gap-1.5" @click="destroy(schedule)">
                                    <PhTrash class="size-4" />
                                    {{ trans('group.scheduling_panel.delete') }}
                                </Button>
                            </div>
                        </div>
                    </CardHeader>
                </Card>
            </section>
        </template>

        <!-- Honest empty state — the Group runs scheduling but has no Schedules yet. -->
        <p v-else class="text-muted-foreground py-12 text-center text-base">
            {{ trans(scheduling.showing_past ? 'group.scheduling_panel.past_empty' : 'group.scheduling_panel.empty') }}
        </p>

        <!-- Add a group tour (#795) — the Booking form, for a viewer the server sent its pickers. -->
        <BookingDialog v-if="bookingOptions" v-model:open="bookingOpen" :group-slug="groupSlug" :options="bookingOptions" :clients="bookingClients" />
        <!-- Change a group tour (#796) — the same form, filled from the Booking. -->
        <BookingDialog
            v-if="bookingChangeOptions"
            v-model:open="bookingEditOpen"
            :group-slug="groupSlug"
            :options="bookingChangeOptions"
            :clients="bookingClients"
            :booking="bookingEditing?.booking ?? null"
        />
        <!-- Delete a group tour (#796) — confirms, naming the Members whose sign-ups go with it. -->
        <AlertDialog v-model:open="bookingDeleteOpen">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{{ trans('group.bookings.confirm_delete') }}</AlertDialogTitle>
                    <AlertDialogDescription>{{ bookingDeleteBody }}</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{{ trans('group.bookings.cancel') }}</AlertDialogCancel>
                    <AlertDialogAction
                        class="bg-destructive text-destructive-foreground hover:bg-destructive/80"
                        @click.prevent="confirmDestroyBooking"
                    >
                        {{ trans('group.bookings.delete') }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <!-- Authoring create/edit dialog (#354) — one form, reused; opened by the
             "New schedule" control or a per-Schedule edit. -->
        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ dialogTitle }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="schedule-name">{{ trans('group.scheduling_panel.field.name') }}</Label>
                        <Input id="schedule-name" v-model="form.name" required />
                    </div>
                    <div class="grid gap-2">
                        <Label for="schedule-starts-on">{{ trans('group.scheduling_panel.field.starts_on') }}</Label>
                        <Input id="schedule-starts-on" v-model="form.starts_on" type="date" required />
                    </div>
                    <div class="grid gap-2">
                        <Label for="schedule-ends-on">{{ trans('group.scheduling_panel.field.ends_on') }}</Label>
                        <Input id="schedule-ends-on" v-model="form.ends_on" type="date" required />
                    </div>
                    <div class="grid gap-2">
                        <Label for="schedule-description">{{ trans('group.scheduling_panel.field.description') }}</Label>
                        <Textarea id="schedule-description" v-model="form.description" :rows="4" />
                    </div>

                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="form.processing">{{ trans('group.scheduling_panel.save') }}</Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="form.processing" @click="close">
                            {{ trans('group.scheduling_panel.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Shift authoring create/edit dialog (#356 front end) — one form, reused; opened by
             the "New shift" control or a per-Shift edit. One date inside the Schedule plus start
             and end grid times (#1003), sent as org-wall-clock instants; capacity defaults to 1;
             kind is optional (from the Group's shift_kinds) and audience defaults to `group`. Server rejections — a Shift outside the Schedule's
             range, a capacity below the current Sign-up count — surface per field. -->
        <Dialog v-model:open="shiftDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ shiftDialogTitle }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitShift">
                    <div class="grid gap-2">
                        <Label for="shift-date">{{ trans('group.scheduling_panel.shift_field.date') }}</Label>
                        <Input
                            id="shift-date"
                            v-model="shiftForm.date"
                            type="date"
                            :min="scheduling.open?.starts_on"
                            :max="scheduling.open?.ends_on"
                            required
                        />
                        <InputError :message="shiftErrorFor('starts_at')" />
                    </div>
                    <div class="grid items-start gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="shift-starts-time">{{ trans('group.scheduling_panel.shift_field.starts_time') }}</Label>
                            <TimeField id="shift-starts-time" v-model="shiftForm.starts_time" required />
                        </div>
                        <div class="grid gap-2">
                            <Label for="shift-ends-time">{{ trans('group.scheduling_panel.shift_field.ends_time') }}</Label>
                            <TimeField id="shift-ends-time" v-model="shiftForm.ends_time" required />
                            <InputError :message="shiftEndError ?? shiftErrorFor('ends_at')" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="shift-capacity">{{ trans('group.scheduling_panel.shift_field.capacity') }}</Label>
                        <Input id="shift-capacity" v-model.number="shiftForm.capacity" type="number" min="1" required />
                        <InputError :message="shiftForm.errors.capacity" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="shift-kind">{{ trans('group.scheduling_panel.shift_field.kind') }}</Label>
                        <NativeSelect id="shift-kind" v-model="shiftForm.shift_kind_id">
                            <option :value="null">{{ trans('group.scheduling_panel.shift_field.kind_none') }}</option>
                            <option v-for="kind in shiftKindOptions" :key="kind.id" :value="kind.id">{{ kind.name }}</option>
                        </NativeSelect>
                        <InputError :message="shiftForm.errors.shift_kind_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="shift-audience">{{ trans('group.scheduling_panel.shift_field.audience') }}</Label>
                        <NativeSelect id="shift-audience" v-model="shiftForm.audience">
                            <option v-for="value in shiftAudiences" :key="value" :value="value">
                                {{ trans(`group.scheduling_panel.audience.${value}`) }}
                            </option>
                        </NativeSelect>
                        <InputError :message="shiftForm.errors.audience" />
                    </div>
                    <AudienceGroupsPicker
                        v-if="shiftForm.audience === 'chosen' && audienceChoices"
                        v-model="shiftForm.audience_group_ids"
                        :choices="audienceChoices"
                        id-prefix="shift"
                        :error="audienceGroupsError(shiftForm)"
                    />

                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="shiftForm.processing">{{ trans('group.scheduling_panel.save') }}</Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="shiftForm.processing" @click="closeShift">
                            {{ trans('group.scheduling_panel.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Write my shift dialog (#585 front end, ADR-0026 §1, §2) — one form, reused for create
             and edit. A GI picks a station (the Group's active kinds), a start on the 15-minute
             grid, and a count of units; the end is derived and shown live, never entered. The
             server derives and stores the same end, and rejects an off-grid or out-of-range start
             per field. -->
        <Dialog v-model:open="selfServeDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ selfServeDialogTitle }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitSelfServe">
                    <div class="grid gap-2">
                        <Label for="self-serve-kind">{{ trans('group.scheduling_panel.self_serve.field.kind') }}</Label>
                        <NativeSelect id="self-serve-kind" v-model="writeShiftForm.shift_kind_id" required>
                            <option :value="null" disabled>{{ trans('group.scheduling_panel.self_serve.field.kind_placeholder') }}</option>
                            <option v-for="kind in scheduling.shift_kinds" :key="kind.id" :value="kind.id">{{ kind.name }}</option>
                        </NativeSelect>
                        <!-- The station clash warning takes over the actions below, so its message
                             is not repeated as a field error here (#588, ADR-0026 §5). -->
                        <InputError :message="stationClashPending ? undefined : writeShiftForm.errors.shift_kind_id" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="self-serve-starts-at">{{ trans('group.scheduling_panel.self_serve.field.starts_at') }}</Label>
                        <DateTimeField
                            id="self-serve-starts-at"
                            v-model="writeShiftForm.starts_at"
                            :step-minutes="SELF_SERVE_STEP_MINUTES"
                            required
                        />
                        <InputError :message="writeShiftForm.errors.starts_at" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="self-serve-units">{{ trans('group.scheduling_panel.self_serve.field.units') }}</Label>
                        <NativeSelect id="self-serve-units" v-model.number="writeShiftForm.units" required>
                            <option v-for="count in unitOptions" :key="count" :value="count">
                                {{ transChoice('group.scheduling_panel.self_serve.units_option', count, { count: String(count) }) }}
                            </option>
                        </NativeSelect>
                        <p v-if="selfServeEnd" class="text-muted-foreground text-sm">{{ selfServeEnd }}</p>
                        <InputError :message="writeShiftForm.errors.units" />
                    </div>
                    <!-- The Objects the Member is taking onto the floor (#586, ADR-0026 §3) — shown
                         only when the Group has listed Objects; a Group with none never sees it. -->
                    <div v-if="hasObjects" class="grid gap-2">
                        <Label>{{ trans('group.scheduling_panel.objects.field_label') }}</Label>
                        <ObjectPicker
                            v-model="writeShiftForm.objects"
                            :options="listedObjects"
                            :held="writeHeld"
                            :kept="writeKept"
                            :search-placeholder="trans('group.scheduling_panel.objects.search')"
                            :no-matches="trans('group.scheduling_panel.objects.no_matches')"
                        />
                        <InputError :message="writeShiftForm.errors.objects" />
                    </div>

                    <!-- The station clash confirm (#588, ADR-0026 §5) — another interpreter is on
                         this station at that time. Continue waves the warning through and resubmits;
                         Cancel returns to the form. Replaces Save while the warning stands. -->
                    <div v-if="stationClashPending" class="flex flex-col gap-2">
                        <p class="text-sm">{{ trans('group.scheduling_panel.self_serve.station_clash_confirm') }}</p>
                        <div class="flex gap-2">
                            <Button type="button" size="sm" :disabled="writeShiftForm.processing" @click="confirmStationClash">
                                {{ trans('group.scheduling_panel.self_serve.continue') }}
                            </Button>
                            <Button type="button" variant="ghost" size="sm" :disabled="writeShiftForm.processing" @click="cancelStationClash">
                                {{ trans('group.scheduling_panel.self_serve.cancel') }}
                            </Button>
                        </div>
                    </div>
                    <div v-else class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="writeShiftForm.processing">{{
                            trans('group.scheduling_panel.self_serve.save')
                        }}</Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="writeShiftForm.processing" @click="closeSelfServe">
                            {{ trans('group.scheduling_panel.self_serve.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Bulk-create / bulk-delete / change-kind dialog (#362 front end, #1097) — one filter, three verbs. It
             takes a kind, one or more start / end times (#734), a capacity, a set of weekdays and a date
             range — no interval (ADR-0021 §2): a Shift lands on every matching weekday.
             "Create shifts" fans out; "Delete matching" removes every Shift on the same
             filter and confirms first, since it clears many rows at once. "Change kind" switches
             the dialog into its own mode: the audience fields and the other two verbs give way to
             the new-kind picker, and Change kind becomes the one action. Server rejections
             surface per field; the run's report renders on the page above, not here. -->
        <Dialog v-model:open="bulkDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        trans(changingKind ? 'group.scheduling_panel.bulk.change_title' : 'group.scheduling_panel.bulk.title')
                    }}</DialogTitle>
                </DialogHeader>
                <p class="text-muted-foreground text-sm">{{ trans('group.scheduling_panel.bulk.description') }}</p>
                <form class="flex flex-col gap-4" @submit.prevent="runBulk(changingKind ? 'change' : 'create')">
                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm leading-none font-medium">{{ trans('group.scheduling_panel.bulk.field.weekdays') }}</legend>
                        <!-- All days (#1002): the usual select-all over the seven weekdays below. -->
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                :checked="allDaysState(bulkForm.days_of_week).checked"
                                :indeterminate="allDaysState(bulkForm.days_of_week).indeterminate"
                                class="accent-rom-slate size-4"
                                @change="bulkForm.days_of_week = toggleAllDays(($event.target as HTMLInputElement).checked)"
                            />
                            {{ trans('group.scheduling_panel.bulk.field.all_days') }}
                        </label>
                        <div class="flex flex-wrap gap-x-4 gap-y-2">
                            <label v-for="day in WEEKDAYS" :key="day.value" class="flex items-center gap-2 text-sm">
                                <input v-model="bulkForm.days_of_week" type="checkbox" :value="day.value" class="accent-rom-slate size-4" />
                                {{ day.label }}
                            </label>
                        </div>
                        <InputError :message="bulkForm.errors.days_of_week" />
                    </fieldset>
                    <div class="flex flex-col gap-2">
                        <!-- Each field is a subgrid of label / input / error, so a French label
                             that wraps never pushes its input out of line (docs/conventions.md).
                             Below sm the end field stacks under the start, so the hour select keeps
                             room for "12 PM" (#739). -->
                        <div
                            v-for="(time, index) in bulkForm.times"
                            :key="time.key"
                            class="grid grid-cols-[1fr_2rem] gap-x-4 gap-y-2 sm:grid-cols-[1fr_1fr_2rem]"
                        >
                            <div class="row-span-3 grid grid-rows-subgrid">
                                <Label :for="`bulk-starts-time-${index}`">{{ trans('group.scheduling_panel.bulk.field.starts_time') }}</Label>
                                <TimeField :id="`bulk-starts-time-${index}`" v-model="time.starts_time" required />
                                <InputError :message="bulkTimeError(index, 'starts_time')" />
                            </div>
                            <div class="col-start-1 row-span-3 grid grid-rows-subgrid sm:col-start-2">
                                <Label :for="`bulk-ends-time-${index}`">{{ trans('group.scheduling_panel.bulk.field.ends_time') }}</Label>
                                <TimeField :id="`bulk-ends-time-${index}`" v-model="time.ends_time" required />
                                <InputError :message="bulkTimeError(index, 'ends_time')" />
                            </div>
                            <Button
                                v-if="index > 0"
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="col-start-2 row-start-2 size-8 self-center sm:col-start-3"
                                :aria-label="trans('group.scheduling_panel.bulk.remove_time')"
                                @click="removeBulkTime(index)"
                            >
                                <PhX class="size-4" />
                            </Button>
                        </div>
                        <InputError :message="bulkForm.errors.times" />
                        <Button type="button" variant="outline" size="sm" class="gap-1.5 self-start" @click="addBulkTime">
                            <PhPlus class="size-4" />
                            {{ trans('group.scheduling_panel.bulk.add_time') }}
                        </Button>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="bulk-from-date">{{ trans('group.scheduling_panel.bulk.field.from_date') }}</Label>
                            <Input id="bulk-from-date" v-model="bulkForm.from_date" type="date" required />
                            <InputError :message="bulkForm.errors.from_date" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="bulk-to-date">{{ trans('group.scheduling_panel.bulk.field.to_date') }}</Label>
                            <Input id="bulk-to-date" v-model="bulkForm.to_date" type="date" required />
                            <InputError :message="bulkForm.errors.to_date" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="bulk-capacity">{{ trans('group.scheduling_panel.bulk.field.capacity') }}</Label>
                        <Input id="bulk-capacity" v-model.number="bulkForm.capacity" type="number" min="1" required />
                        <InputError :message="bulkForm.errors.capacity" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="bulk-kind">{{ trans('group.scheduling_panel.bulk.field.kind') }}</Label>
                        <NativeSelect id="bulk-kind" v-model="bulkForm.shift_kind_id">
                            <option :value="null">{{ trans('group.scheduling_panel.bulk.field.kind_none') }}</option>
                            <option v-for="kind in scheduling.shift_kinds" :key="kind.id" :value="kind.id">{{ kind.name }}</option>
                        </NativeSelect>
                        <InputError :message="bulkForm.errors.shift_kind_id" />
                    </div>
                    <!-- Change kind's target (#1097): the Group's active kinds, with no "No kind"
                         option, so a run never strips the kind off a month of Shifts. -->
                    <div v-if="changingKind" class="grid gap-2">
                        <Label for="bulk-new-kind">{{ trans('group.scheduling_panel.bulk.field.new_kind') }}</Label>
                        <NativeSelect id="bulk-new-kind" v-model="bulkForm.new_shift_kind_id" required>
                            <option :value="null" disabled hidden></option>
                            <option v-for="kind in scheduling.shift_kinds" :key="kind.id" :value="kind.id">{{ kind.name }}</option>
                        </NativeSelect>
                        <InputError :message="bulkForm.errors.new_shift_kind_id" />
                    </div>
                    <template v-if="audienceChoices && !changingKind">
                        <div class="grid gap-2">
                            <Label for="bulk-audience">{{ trans('group.scheduling_panel.shift_field.audience') }}</Label>
                            <NativeSelect id="bulk-audience" v-model="bulkForm.audience">
                                <option v-for="value in shiftAudiences" :key="value" :value="value">
                                    {{ trans(`group.scheduling_panel.audience.${value}`) }}
                                </option>
                            </NativeSelect>
                            <InputError :message="bulkForm.errors.audience" />
                        </div>
                        <AudienceGroupsPicker
                            v-if="bulkForm.audience === 'chosen'"
                            v-model="bulkForm.audience_group_ids"
                            :choices="audienceChoices"
                            id-prefix="bulk"
                            :error="audienceGroupsError(bulkForm)"
                        />
                    </template>

                    <div class="flex flex-wrap gap-2">
                        <Button v-if="changingKind" type="submit" size="sm" :disabled="bulkForm.processing">
                            {{ trans('group.scheduling_panel.bulk.change') }}
                        </Button>
                        <template v-else>
                            <Button type="submit" size="sm" :disabled="bulkForm.processing">{{ trans('group.scheduling_panel.bulk.create') }}</Button>
                            <Button type="button" variant="destructive" size="sm" :disabled="bulkForm.processing" @click="runBulk('delete')">
                                {{ trans('group.scheduling_panel.bulk.delete') }}
                            </Button>
                            <Button
                                v-if="scheduling.shift_kinds.length"
                                type="button"
                                variant="outline"
                                size="sm"
                                :disabled="bulkForm.processing"
                                @click="changingKind = true"
                            >
                                {{ trans('group.scheduling_panel.bulk.change') }}
                            </Button>
                        </template>
                        <Button type="button" variant="ghost" size="sm" :disabled="bulkForm.processing" @click="closeBulk">
                            {{ trans('group.scheduling_panel.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Bulk-place / bulk-remove a Member's Sign-ups dialog (#363 front end, ADR-0021 §5) —
             the Member-in-Schedule form: a member from the placeable roster, a set of weekdays,
             a start and end time, a date range, an interval (weekly / biweekly) and the anchor
             its biweekly phase counts from. "Place member" fans out; "Remove matching" unwinds
             the same filter and confirms first, since it clears someone else's seats, plural.
             The interval lives only here — no stored pattern (ADR-0021 §5). Server rejections
             surface per field; the run's report renders on the page above, not here. -->
        <Dialog v-model:open="bulkAssignDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ trans('group.scheduling_panel.bulk_assign.title') }}</DialogTitle>
                </DialogHeader>
                <p class="text-muted-foreground text-sm">{{ trans('group.scheduling_panel.bulk_assign.description') }}</p>
                <form class="flex flex-col gap-4" @submit.prevent="runBulkAssign('place')">
                    <div class="grid gap-2">
                        <Label for="bulk-assign-member">{{ trans('group.scheduling_panel.bulk_assign.field.member') }}</Label>
                        <NativeSelect id="bulk-assign-member" v-model="bulkAssignForm.member_id">
                            <option :value="null" disabled>{{ trans('group.scheduling_panel.bulk_assign.field.member_none') }}</option>
                            <option v-for="candidate in scheduling.roster" :key="candidate.id" :value="candidate.id">
                                {{ candidate.first_name }} {{ candidate.last_name }}
                            </option>
                        </NativeSelect>
                        <p v-if="!scheduling.roster.length" class="text-muted-foreground text-sm">
                            {{ trans('group.scheduling_panel.bulk_assign.field.member_empty') }}
                        </p>
                        <InputError :message="bulkAssignForm.errors.member_id" />
                    </div>
                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm leading-none font-medium">
                            {{ trans('group.scheduling_panel.bulk_assign.field.weekdays') }}
                        </legend>
                        <!-- All days (#1002): the usual select-all over the seven weekdays below. -->
                        <label class="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                :checked="allDaysState(bulkAssignForm.days_of_week).checked"
                                :indeterminate="allDaysState(bulkAssignForm.days_of_week).indeterminate"
                                class="accent-rom-slate size-4"
                                @change="bulkAssignForm.days_of_week = toggleAllDays(($event.target as HTMLInputElement).checked)"
                            />
                            {{ trans('group.scheduling_panel.bulk_assign.field.all_days') }}
                        </label>
                        <div class="flex flex-wrap gap-x-4 gap-y-2">
                            <label v-for="day in WEEKDAYS" :key="day.value" class="flex items-center gap-2 text-sm">
                                <input v-model="bulkAssignForm.days_of_week" type="checkbox" :value="day.value" class="accent-rom-slate size-4" />
                                {{ day.label }}
                            </label>
                        </div>
                        <InputError :message="bulkAssignForm.errors.days_of_week" />
                    </fieldset>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="bulk-assign-starts-time">{{ trans('group.scheduling_panel.bulk_assign.field.starts_time') }}</Label>
                            <TimeField id="bulk-assign-starts-time" v-model="bulkAssignForm.starts_time" required />
                            <InputError :message="bulkAssignForm.errors.starts_time" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="bulk-assign-ends-time">{{ trans('group.scheduling_panel.bulk_assign.field.ends_time') }}</Label>
                            <TimeField id="bulk-assign-ends-time" v-model="bulkAssignForm.ends_time" required />
                            <InputError :message="bulkAssignForm.errors.ends_time" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="bulk-assign-from-date">{{ trans('group.scheduling_panel.bulk_assign.field.from_date') }}</Label>
                            <Input id="bulk-assign-from-date" v-model="bulkAssignForm.from_date" type="date" required />
                            <InputError :message="bulkAssignForm.errors.from_date" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="bulk-assign-to-date">{{ trans('group.scheduling_panel.bulk_assign.field.to_date') }}</Label>
                            <Input id="bulk-assign-to-date" v-model="bulkAssignForm.to_date" type="date" required />
                            <InputError :message="bulkAssignForm.errors.to_date" />
                        </div>
                    </div>
                    <div class="grid gap-2">
                        <Label for="bulk-assign-interval">{{ trans('group.scheduling_panel.bulk_assign.field.interval') }}</Label>
                        <NativeSelect id="bulk-assign-interval" v-model="bulkAssignForm.interval">
                            <option v-for="value in INTERVALS" :key="value" :value="value">
                                {{ trans(`group.scheduling_panel.bulk_assign.interval.${value}`) }}
                            </option>
                        </NativeSelect>
                        <InputError :message="bulkAssignForm.errors.interval" />
                    </div>
                    <!-- The anchor only phases the biweekly cadence, so it shows only then; it is
                         seeded to the range start on open, kept valid for a weekly run too. -->
                    <div v-if="bulkAssignForm.interval === 'biweekly'" class="grid gap-2">
                        <Label for="bulk-assign-anchor-date">{{ trans('group.scheduling_panel.bulk_assign.field.anchor_date') }}</Label>
                        <Input id="bulk-assign-anchor-date" v-model="bulkAssignForm.anchor_date" type="date" required />
                        <p class="text-muted-foreground text-sm">{{ trans('group.scheduling_panel.bulk_assign.field.anchor_hint') }}</p>
                        <InputError :message="bulkAssignForm.errors.anchor_date" />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" size="sm" :disabled="bulkAssignForm.processing">
                            {{ trans('group.scheduling_panel.bulk_assign.place') }}
                        </Button>
                        <Button type="button" variant="destructive" size="sm" :disabled="bulkAssignForm.processing" @click="runBulkAssign('remove')">
                            {{ trans('group.scheduling_panel.bulk_assign.remove') }}
                        </Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="bulkAssignForm.processing" @click="closeBulkAssign">
                            {{ trans('group.scheduling_panel.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Officer assignment picker (#359) — opened from a Shift's "Place a member"
             control. Draws from the Group's placeable roster (server-filtered to both
             floors); the server re-checks the gate, floors, and capacity on POST. -->
        <Dialog v-model:open="assignOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ trans('group.scheduling_panel.agenda.assign.title') }}</DialogTitle>
                </DialogHeader>
                <div class="flex flex-col gap-3">
                    <!-- The Objects this placement reserves (#586, ADR-0026 §3) — picked before the
                         Member, shown only when the Group has listed Objects. The server refuses a
                         double-booked or unpickable one, and the error binds here. -->
                    <div v-if="hasObjects" class="grid gap-2">
                        <Label>{{ trans('group.scheduling_panel.objects.field_label') }}</Label>
                        <ObjectPicker
                            v-model="assignForm.objects"
                            :options="listedObjects"
                            :held="assignHeld"
                            :search-placeholder="trans('group.scheduling_panel.objects.search')"
                            :no-matches="trans('group.scheduling_panel.objects.no_matches')"
                        />
                        <InputError :message="assignForm.errors.objects" />
                    </div>
                    <!-- The Tour the placed Member gives (#791, ADR-0033 §6) — any of the kind's
                         active Tours or none, no qualification needed. -->
                    <div v-if="assigningShift?.tours_offered.length" class="grid gap-2">
                        <Label for="assign-tour">{{ trans('group.scheduling_panel.tour.field_label') }}</Label>
                        <NativeSelect id="assign-tour" v-model="assignForm.tour_id">
                            <option :value="null">{{ trans('group.scheduling_panel.tour.none') }}</option>
                            <option v-for="tour in assigningShift.tours_offered" :key="tour.id" :value="tour.id">{{ tour.name }}</option>
                        </NativeSelect>
                        <InputError :message="assignForm.errors.tour_id" />
                    </div>
                    <Input v-model="assignFilter" :placeholder="trans('group.scheduling_panel.agenda.assign.search')" />
                    <div class="flex max-h-72 flex-col gap-0.5 overflow-y-auto">
                        <Button
                            v-for="candidate in filteredRoster"
                            :key="candidate.id"
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="justify-start"
                            :disabled="assignForm.processing"
                            @click="assign(candidate.id)"
                        >
                            {{ candidate.first_name }} {{ candidate.last_name }}
                        </Button>
                        <p v-if="!filteredRoster.length" class="text-muted-foreground p-2 text-sm">
                            {{ trans('group.scheduling_panel.agenda.assign.empty') }}
                        </p>
                    </div>
                </div>
            </DialogContent>
        </Dialog>

        <!-- Substitute dialog (#798, ADR-0032 §8) — the holder of a Booking seat hands it on. -->
        <Dialog v-model:open="substituteOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ trans('group.scheduling_panel.substitute.title') }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitSubstitute">
                    <div class="grid gap-2">
                        <Label for="substitute-member">{{ trans('group.scheduling_panel.substitute.field_label') }}</Label>
                        <NativeSelect id="substitute-member" v-model="substituteForm.member_id" required :disabled="substitutes === null">
                            <option :value="null" disabled>{{ trans('group.scheduling_panel.substitute.placeholder') }}</option>
                            <option v-for="member in substitutes ?? []" :key="member.id" :value="member.id">{{ member.name }}</option>
                        </NativeSelect>
                        <p v-if="substitutes !== null && !substitutes.length" class="text-muted-foreground text-sm">
                            {{ trans('group.scheduling_panel.substitute.none') }}
                        </p>
                        <InputError :message="substituteForm.errors.member_id" />
                    </div>
                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="substituteForm.processing || substituteForm.member_id === null">
                            {{ trans('group.scheduling_panel.substitute.submit') }}
                        </Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="substituteForm.processing" @click="closeSubstitute">
                            {{ trans('group.scheduling_panel.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="changeTourOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ trans('group.scheduling_panel.tour.change') }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitChangeTour">
                    <div class="grid gap-2">
                        <Label for="change-tour">{{ trans('group.scheduling_panel.tour.field_label') }}</Label>
                        <NativeSelect id="change-tour" v-model="changeTourForm.tour_id" :required="!changeTourAsOfficer">
                            <option :value="null" :disabled="!changeTourAsOfficer">
                                {{
                                    changeTourAsOfficer ? trans('group.scheduling_panel.tour.none') : trans('group.scheduling_panel.tour.placeholder')
                                }}
                            </option>
                            <option v-for="tour in changeTourOptions" :key="tour.id" :value="tour.id">{{ tour.name }}</option>
                        </NativeSelect>
                        <InputError :message="changeTourForm.errors.tour_id" />
                    </div>
                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="changeTourForm.processing">
                            {{ trans('group.scheduling_panel.save') }}
                        </Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="changeTourForm.processing" @click="closeChangeTour">
                            {{ trans('group.scheduling_panel.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Take dialog (#586, ADR-0026 §3; #790, ADR-0033 §2) — on a Group with listed Objects,
             taking a Shift first asks which Objects the taker carries; on a kind mapping several
             Tours, which Tour they give. Otherwise `take` posts in one click instead. The server refuses a double-booked or missing
             Object, and the error binds here. -->
        <Dialog v-model:open="takeDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ trans('group.scheduling_panel.agenda.sign_up.take') }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitTake">
                    <!-- The Tour the Member gives (#790, ADR-0033 §2) — on a kind mapping several
                         Tours, listing only the ones they may give. -->
                    <div v-if="takePicksTour" class="grid gap-2">
                        <Label for="take-tour">{{ trans('group.scheduling_panel.tour.field_label') }}</Label>
                        <NativeSelect id="take-tour" v-model="takeForm.tour_id" required>
                            <option :value="null" disabled>{{ trans('group.scheduling_panel.tour.placeholder') }}</option>
                            <option v-for="tour in takingShift?.tours ?? []" :key="tour.id" :value="tour.id">{{ tour.name }}</option>
                        </NativeSelect>
                        <InputError :message="takeForm.errors.tour_id" />
                    </div>
                    <div v-if="hasObjects" class="grid gap-2">
                        <Label>{{ trans('group.scheduling_panel.objects.field_label') }}</Label>
                        <ObjectPicker
                            v-model="takeForm.objects"
                            :options="listedObjects"
                            :held="takeHeld"
                            :search-placeholder="trans('group.scheduling_panel.objects.search')"
                            :no-matches="trans('group.scheduling_panel.objects.no_matches')"
                        />
                        <InputError :message="takeForm.errors.objects" />
                    </div>
                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="takeForm.processing">
                            {{ trans('group.scheduling_panel.agenda.sign_up.take') }}
                        </Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="takeForm.processing" @click="closeTake">
                            {{ trans('group.scheduling_panel.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
