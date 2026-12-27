<script setup lang="ts">
// Group Meetings tab (#190, #193, PRD #186) — the Group's first own-data surface.
// Lists the Group's meetings in two headed blocks — upcoming (soonest first), then
// past (most recent first) — each showing its date and time on the organization's
// wall clock, its location, the optional video link, and the agenda / minutes /
// report links.
//
// Officers (a Secretary / Chair / super-tier) get inline CRUD on top of the read
// surface, gated entirely by the server's `can` hints: a "New meeting" control, a
// per-meeting edit/delete pair, the published/hidden toggle, and a Draft badge on a
// hidden meeting. Every mutation is enforced by the MeetingPolicy regardless of
// what renders. Meeting title, description, and location are member-authored
// content, rendered as-authored; the link labels and everything else are translated
// chrome (ADR-0004).
//
// Behind the `meetings` flag (#1193, ADR-0044): a new meeting saves as a draft, Publish and
// "Move to draft" replace the Published checkbox, Delete shows only on drafts (`can.delete`),
// and the papers (description, video link, links) render only when the server sent them
// (`can.viewFiles`). The dialog keeps one section per concern so the Participant picker
// (#1194) and the agenda upload (#1195) slot in beside the fields.
//
// Files (#1195, ADR-0044 §4), behind the flag: the pasted links give way to uploads. The New
// meeting dialog takes an optional agenda; Edit lists the meeting's files with Remove and uploads
// one at a time (an agenda or minutes replaces the earlier one; reports take a name). Each file
// opens through its policy-checked download route.
//
// Copy (#1197): the dialog opens on a copy of a meeting, with its title, location, video link and
// Participants and a blank date. Nothing is saved until the date is chosen; the server copies
// the Participant entries from the source and never the description or files.
import DateTimeField from '@/components/DateTimeField.vue';
import FormSectionIndex from '@/components/FormSectionIndex.vue';
import MeetingParticipantPicker from '@/components/MeetingParticipantPicker.vue';
import TextLink from '@/components/TextLink.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Progress } from '@/components/ui/progress';
import { Textarea } from '@/components/ui/textarea';
import { showsSectionIndex } from '@/lib/formSectionIndex';
import { type Meeting, type MeetingFile, type MeetingParticipant, type SharedData } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import {
    PhArrowCounterClockwise,
    PhCopy,
    PhFileText,
    PhMapPin,
    PhPaperPlaneTilt,
    PhPencilSimple,
    PhPlus,
    PhTrash,
    PhVideoCamera,
} from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    meetings: Meeting[];
    canCreate: boolean;
    groupSlug: string;
    groupId: number;
    groupName: string;
    // The Participant picker's options (#1194): the page's optional prop, null until asked for.
    participantOptions: MeetingParticipant[] | null;
}>();

// The list arrives already ordered — upcoming soonest-first, then past most-recent-
// first — and each meeting carries the `is_upcoming` split the server resolved
// against one clock. Splitting here only heads the two blocks; it never re-sorts.
// An empty block is dropped rather than rendering a bare heading.
const sections = computed(() =>
    (['upcoming', 'past'] as const)
        .map((key) => ({ key, meetings: props.meetings.filter((meeting) => meeting.is_upcoming === (key === 'upcoming')) }))
        .filter((section) => section.meetings.length > 0),
);

// The section index (#1242): Past sits under a long Upcoming, so two sections are enough for one.
// A Group with only one of the two gets none.
const MIN_SECTIONS = 2;
const indexedSections = computed(() => sections.value.map(({ key }) => ({ id: `${key}-meetings`, title: trans(`group.meetings.${key}`) })));

const page = usePage<SharedData>();

// The `meetings` flag (ADR-0042 §10): on, the draft / publish workflow and Participants.
const meetingsFlag = computed(() => page.props.flags.includes('meetings'));

// Meeting times are the organization's wall clock, not the reader's: a meeting at
// 11am is 11am at the museum for a member reading from anywhere. `held_at` arrives
// as a UTC instant, so every render and every edit pins the format to the org
// timezone the server shares — leaving it to the browser's zone is what turned an
// 11am meeting into a 7am one.
const timeZone = page.props.timezone;

const formatDateTime = (iso: string) =>
    new Intl.DateTimeFormat(page.props.locale, { dateStyle: 'long', timeStyle: 'short', timeZone }).format(new Date(iso));

// The conventional labelled-link set a meeting hangs off itself. Each is at most one
// URL; an empty field means the link is absent.
const LINK_KINDS = ['agenda', 'minutes', 'report'] as const;
type LinkKind = (typeof LINK_KINDS)[number];

// Render a UTC ISO datetime as the `YYYY-MM-DDTHH:mm` the DateTimeField
// expects, on the org's wall clock — so the editor opens showing the same o'clock the
// card does, and saving it back is a no-op. The input has no timezone of its own; the
// server reads what it sends as org-local (`App\Support\OrgTime`).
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

// The open editor: 'create', the id of the meeting being edited, a copy of a meeting, or null
// when closed. Drives the single create/edit/copy dialog.
const mode = ref<'create' | number | { copyOf: number } | null>(null);
const copying = computed(() => typeof mode.value === 'object' && mode.value !== null);

const form = useForm<{
    title: string;
    description: string;
    held_at: string;
    location: string;
    video_url: string;
    is_published: boolean;
    links: Record<LinkKind, string>;
    // Who the meeting is for (ADR-0044 §2), edited with the picker (#1194).
    participants: MeetingParticipant[];
    // Behind the flag, the New meeting dialog's optional agenda (#1195).
    agenda: File | null;
}>({
    title: '',
    description: '',
    held_at: '',
    location: '',
    video_url: '',
    is_published: true,
    links: { agenda: '', minutes: '', report: '' },
    participants: [],
    agenda: null,
});

// Shape the payload the server expects: optional text fields collapse empty strings
// to null (so a blank `video_url` is absent, not an invalid URL), and the links map
// becomes the labelled `{ kind, url }` array, dropping the blanks.
form.transform((data) => ({
    title: data.title,
    held_at: data.held_at,
    description: data.description || null,
    location: data.location || null,
    video_url: data.video_url || null,
    // Behind the flag publishing has its own actions; the server ignores the field there.
    ...(meetingsFlag.value ? {} : { is_published: data.is_published }),
    // Behind the flag files replace the pasted links, so none are sent and the server keeps any
    // already stored; a new meeting may carry its agenda (#1195).
    ...(meetingsFlag.value
        ? mode.value === 'create' && data.agenda
            ? { agenda: data.agenda }
            : {}
        : { links: LINK_KINDS.filter((kind) => data.links[kind].trim() !== '').map((kind) => ({ kind, url: data.links[kind].trim() })) }),
    // Behind the flag, the picked Participant entries (#1194), as `{ type, id }`.
    ...(meetingsFlag.value ? { participants: data.participants.map(({ type, id }) => ({ type, id })) } : {}),
}));

// The first Participant error, whether for the set or one entry ("participants.0").
const participantsError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;
    return errors.participants ?? Object.entries(errors).find(([key]) => key.startsWith('participants.'))?.[1];
});

// Ask for the picker's options once, when a dialog first opens behind the flag (ADR-0005).
const loadParticipantOptions = () => {
    if (meetingsFlag.value && props.participantOptions === null) {
        router.reload({ only: ['meetingParticipantOptions'] });
    }
};

const dialogOpen = computed({
    get: () => mode.value !== null,
    set: (open: boolean) => {
        if (!open) close();
    },
});

const dialogTitle = computed(() =>
    trans(mode.value === 'create' ? 'group.meetings.create_title' : copying.value ? 'group.meetings.copy_title' : 'group.meetings.edit_title'),
);

const openCreate = () => {
    form.reset();
    form.clearErrors();
    // A new meeting's Participants start as its own Group (ADR-0044 §2).
    form.participants = [{ type: 'group', id: props.groupId, label: props.groupName }];
    mode.value = 'create';
    loadParticipantOptions();
};

const openEdit = (meeting: Meeting) => {
    form.title = meeting.title;
    form.description = meeting.description ?? '';
    form.held_at = toDateTimeLocal(meeting.held_at);
    form.location = meeting.location ?? '';
    form.video_url = meeting.video_url ?? '';
    form.is_published = meeting.is_published;
    for (const kind of LINK_KINDS) {
        form.links[kind] = meeting.links?.find((link) => link.kind === kind)?.url ?? '';
    }
    form.participants = meeting.participants ?? [];
    form.clearErrors();
    mode.value = meeting.id;
    loadParticipantOptions();
};

// Open the dialog on a copy (ADR-0044 §5): same title, location, video link and Participants;
// no date, no description, no files.
const openCopy = (meeting: Meeting) => {
    form.reset();
    form.clearErrors();
    form.title = meeting.title;
    form.location = meeting.location ?? '';
    form.video_url = meeting.video_url ?? '';
    form.participants = meeting.participants ?? [];
    mode.value = { copyOf: meeting.id };
    loadParticipantOptions();
};

const close = () => {
    mode.value = null;
    form.reset();
    fileForm.reset();
    fileForm.clearErrors();
};

// --- Files (#1195) ----------------------------------------------------------------------

// The meeting open in Edit, read from the props so its file list follows each upload or removal.
const editing = computed(() => (typeof mode.value === 'number' ? props.meetings.find((meeting) => meeting.id === mode.value) : undefined));

const fileLabel = (file: MeetingFile) => (file.kind === 'report' && file.name ? file.name : trans(`group.meetings.link.${file.kind}`));

const fileForm = useForm<{ kind: MeetingFile['kind']; name: string; file: File | null }>({ kind: 'minutes', name: '', file: null });

// Bumped after an upload so the file input renders empty again.
const fileInputKey = ref(0);

const pickAgenda = (event: Event) => {
    form.agenda = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const pickFile = (event: Event) => {
    fileForm.file = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const uploadFile = () => {
    if (!editing.value) return;
    fileForm
        .transform((data) => ({ kind: data.kind, file: data.file, ...(data.kind === 'report' ? { name: data.name } : {}) }))
        .post(route('meeting-files.store', { meeting: editing.value.id }), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                fileForm.reset();
                fileInputKey.value++;
            },
        });
};

const removeFile = (file: MeetingFile) => {
    if (window.confirm(trans('group.meetings.confirm_remove_file'))) {
        router.delete(route('meeting-files.destroy', { meetingFile: file.id }), { preserveScroll: true });
    }
};

const submit = () => {
    const onSuccess = () => close();
    if (mode.value === 'create') {
        form.post(route('meetings.store', { group: props.groupSlug }), { preserveScroll: true, onSuccess });
    } else if (typeof mode.value === 'object' && mode.value !== null) {
        form.post(route('meetings.copy', { meeting: mode.value.copyOf }), { preserveScroll: true, onSuccess });
    } else if (mode.value !== null) {
        form.patch(route('meetings.update', { meeting: mode.value }), { preserveScroll: true, onSuccess });
    }
};

// Publish a draft, or move a published meeting back to draft — each its own action (ADR-0044 §5).
const setPublished = (meeting: Meeting, published: boolean) => {
    router.post(route(published ? 'meetings.publish' : 'meetings.unpublish', { meeting: meeting.id }), {}, { preserveScroll: true });
};

const destroy = (meeting: Meeting) => {
    if (window.confirm(trans('group.meetings.confirm_delete'))) {
        router.delete(route('meetings.destroy', { meeting: meeting.id }), { preserveScroll: true });
    }
};
</script>

<template>
    <div class="flex flex-col gap-4">
        <div v-if="canCreate" class="flex justify-end">
            <Button type="button" size="sm" class="gap-1.5" @click="openCreate">
                <PhPlus class="size-4" />
                {{ trans('group.meetings.new') }}
            </Button>
        </div>

        <div
            v-if="sections.length"
            :class="{ 'lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-8': showsSectionIndex(sections.length, MIN_SECTIONS) }"
        >
            <FormSectionIndex
                :sections="indexedSections"
                :min-sections="MIN_SECTIONS"
                :label="trans('forms.sections')"
                :error-label="trans('forms.has_problem')"
            />

            <div class="flex min-w-0 flex-col gap-4">
                <!-- Upcoming, then past — each block headed, and only when it has meetings. -->
                <section
                    v-for="section in sections"
                    :id="`${section.key}-meetings`"
                    :key="section.key"
                    class="flex scroll-mt-[calc(var(--header-offset)+var(--section-bar-offset,0px)+4rem)] flex-col gap-4 lg:scroll-mt-[calc(var(--header-offset)+var(--section-bar-offset,0px)+1rem)]"
                >
                    <h3 class="text-muted-foreground text-sm font-medium tracking-wide uppercase">
                        {{ trans(`group.meetings.${section.key}`) }}
                    </h3>

                    <Card v-for="meeting in section.meetings" :id="`meeting-${meeting.id}`" :key="meeting.id" class="scroll-mt-20">
                        <CardHeader>
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="flex flex-col gap-1">
                                    <CardTitle class="text-rom-ink flex items-center gap-2 text-lg">
                                        {{ meeting.title }}
                                        <Badge v-if="!meeting.is_published" variant="secondary">{{ trans('group.meetings.draft') }}</Badge>
                                    </CardTitle>
                                    <p class="text-muted-foreground text-sm">{{ formatDateTime(meeting.held_at) }}</p>
                                </div>
                                <div
                                    v-if="
                                        meeting.can.update || meeting.can.delete || meeting.can.publish || meeting.can.unpublish || meeting.can.copy
                                    "
                                    class="flex shrink-0 gap-1"
                                >
                                    <Button
                                        v-if="meeting.can.publish"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1.5"
                                        @click="setPublished(meeting, true)"
                                    >
                                        <PhPaperPlaneTilt class="size-4" />
                                        {{ trans('group.meetings.publish') }}
                                    </Button>
                                    <Button
                                        v-if="meeting.can.unpublish"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1.5"
                                        @click="setPublished(meeting, false)"
                                    >
                                        <PhArrowCounterClockwise class="size-4" />
                                        {{ trans('group.meetings.unpublish') }}
                                    </Button>
                                    <Button
                                        v-if="meeting.can.update"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1.5"
                                        @click="openEdit(meeting)"
                                    >
                                        <PhPencilSimple class="size-4" />
                                        {{ trans('group.meetings.edit') }}
                                    </Button>
                                    <Button
                                        v-if="meeting.can.copy"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1.5"
                                        @click="openCopy(meeting)"
                                    >
                                        <PhCopy class="size-4" />
                                        {{ trans('group.meetings.copy') }}
                                    </Button>
                                    <Button
                                        v-if="meeting.can.delete"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="gap-1.5"
                                        @click="destroy(meeting)"
                                    >
                                        <PhTrash class="size-4" />
                                        {{ trans('group.meetings.delete') }}
                                    </Button>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent class="flex flex-col gap-3">
                            <p v-if="meeting.description" class="text-rom-ink text-base whitespace-pre-line">{{ meeting.description }}</p>

                            <p v-if="meeting.location" class="text-muted-foreground flex items-center gap-1.5 text-sm">
                                <PhMapPin class="size-4 shrink-0" />
                                {{ meeting.location }}
                            </p>

                            <p v-if="meeting.video_url" class="text-sm">
                                <TextLink :href="meeting.video_url" class="inline-flex items-center gap-1.5">
                                    <PhVideoCamera class="size-4 shrink-0" />
                                    {{ trans('group.meetings.video') }}
                                </TextLink>
                            </p>

                            <!-- Behind the flag (#1195): the files, each through its policy-checked download.
                                 A report that is a link redirects from there, out of the app (#1244). -->
                            <ul v-if="meeting.files?.length" class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
                                <li v-for="file in meeting.files" :key="file.id">
                                    <TextLink v-if="file.is_link" :href="file.href" external class="inline-flex items-center gap-1.5">
                                        <PhFileText class="size-4 shrink-0" />
                                        {{ fileLabel(file) }}
                                    </TextLink>
                                    <a
                                        v-else
                                        :href="file.href"
                                        class="text-rom-slate decoration-rom-slate/40 hover:text-rom-slate-700 inline-flex items-center gap-1.5 underline underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current!"
                                    >
                                        <PhFileText class="size-4 shrink-0" />
                                        {{ fileLabel(file) }}
                                    </a>
                                </li>
                            </ul>

                            <ul v-if="meeting.links?.length" class="flex flex-wrap gap-x-4 gap-y-1.5 text-sm">
                                <li v-for="link in meeting.links" :key="`${link.kind}-${link.url}`">
                                    <TextLink :href="link.url" class="inline-flex items-center gap-1.5">
                                        <PhFileText class="size-4 shrink-0" />
                                        {{ trans(`group.meetings.link.${link.kind}`) }}
                                    </TextLink>
                                </li>
                            </ul>
                        </CardContent>
                    </Card>
                </section>
            </div>
        </div>

        <p v-if="!meetings.length" class="text-muted-foreground py-12 text-center text-base">{{ trans('group.meetings.empty') }}</p>

        <!-- Officer create/edit dialog (#193) — one form, reused; opened by the
             "New meeting" control or a per-meeting edit. -->
        <Dialog v-model:open="dialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ dialogTitle }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submit">
                    <div class="grid gap-2">
                        <Label for="meeting-title">{{ trans('group.meetings.field.title') }}</Label>
                        <Input id="meeting-title" v-model="form.title" required />
                    </div>
                    <div class="grid gap-2">
                        <Label for="meeting-held-at">{{ trans('group.meetings.field.held_at') }}</Label>
                        <DateTimeField id="meeting-held-at" v-model="form.held_at" required />
                    </div>
                    <div v-if="!copying" class="grid gap-2">
                        <Label for="meeting-description">{{ trans('group.meetings.field.description') }}</Label>
                        <Textarea id="meeting-description" v-model="form.description" :rows="4" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="meeting-location">{{ trans('group.meetings.field.location') }}</Label>
                        <Input id="meeting-location" v-model="form.location" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="meeting-video">{{ trans('group.meetings.field.video_url') }}</Label>
                        <Input id="meeting-video" v-model="form.video_url" type="url" />
                    </div>

                    <!-- Participants (ADR-0044 §2), behind the flag: Groups, Executives and people (#1194). -->
                    <div v-if="meetingsFlag" class="grid gap-2">
                        <Label for="meeting-participants">{{ trans('group.meetings.participants') }}</Label>
                        <MeetingParticipantPicker v-model="form.participants" input-id="meeting-participants" :options="participantOptions" />
                        <InputError :message="participantsError" />
                    </div>

                    <!-- The agenda may come with a new meeting (#1195); minutes and reports come from Edit. -->
                    <div v-if="meetingsFlag && mode === 'create'" class="grid gap-2">
                        <Label for="meeting-agenda">{{ trans('group.meetings.link.agenda') }}</Label>
                        <Input id="meeting-agenda" type="file" @change="pickAgenda" />
                        <Progress v-if="form.progress" :model-value="form.progress.percentage ?? 0" class="h-1.5" />
                        <InputError :message="form.errors.agenda" />
                    </div>

                    <!-- Edit's files (#1195): each saves on its own, apart from the meeting's fields. -->
                    <div v-if="meetingsFlag && editing" class="grid gap-3">
                        <span class="text-sm font-medium">{{ trans('group.meetings.files') }}</span>
                        <ul v-if="editing.files?.length" class="flex flex-col gap-1.5 text-sm">
                            <li v-for="file in editing.files" :key="file.id" class="flex items-center justify-between gap-2">
                                <span class="min-w-0 truncate">
                                    {{ fileLabel(file) }}<span v-if="file.filename" class="text-muted-foreground"> · {{ file.filename }}</span>
                                </span>
                                <Button type="button" variant="ghost" size="sm" class="gap-1.5" @click="removeFile(file)">
                                    <PhTrash class="size-4" />
                                    {{ trans('group.meetings.remove_file') }}
                                </Button>
                            </li>
                        </ul>
                        <p v-else class="text-muted-foreground text-sm">{{ trans('group.meetings.no_files') }}</p>
                        <!-- Adding a file is its own area, set apart from the list above (#1255). -->
                        <fieldset class="mt-2 grid gap-3 border-t pt-4">
                            <legend class="float-left mb-1 w-full text-sm font-medium">{{ trans('group.meetings.add_file') }}</legend>
                            <div class="grid gap-2">
                                <Label for="meeting-file-kind">{{ trans('group.meetings.field.file_kind') }}</Label>
                                <NativeSelect id="meeting-file-kind" v-model="fileForm.kind" class="w-full">
                                    <option v-for="kind in LINK_KINDS" :key="kind" :value="kind">{{ trans(`group.meetings.link.${kind}`) }}</option>
                                </NativeSelect>
                            </div>
                            <div v-if="fileForm.kind === 'report'" class="grid gap-2">
                                <Label for="meeting-file-name">{{ trans('group.meetings.field.report_name') }}</Label>
                                <Input id="meeting-file-name" v-model="fileForm.name" />
                                <InputError :message="fileForm.errors.name" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="meeting-file">{{ trans('group.meetings.field.file') }}</Label>
                                <Input id="meeting-file" :key="fileInputKey" type="file" @change="pickFile" />
                                <Progress v-if="fileForm.progress" :model-value="fileForm.progress.percentage ?? 0" class="h-1.5" />
                                <InputError :message="fileForm.errors.file" />
                            </div>
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    :disabled="fileForm.processing || !fileForm.file"
                                    @click="uploadFile"
                                >
                                    {{ trans('group.meetings.upload') }}
                                </Button>
                            </div>
                        </fieldset>
                    </div>

                    <fieldset v-if="!copying && !meetingsFlag" class="grid gap-2">
                        <legend class="text-muted-foreground mb-2 text-sm font-medium">{{ trans('group.meetings.field.links') }}</legend>
                        <div v-for="kind in LINK_KINDS" :key="kind" class="grid gap-2 sm:grid-cols-[6rem_1fr] sm:items-center">
                            <Label :for="`meeting-link-${kind}`">{{ trans(`group.meetings.link.${kind}`) }}</Label>
                            <Input :id="`meeting-link-${kind}`" v-model="form.links[kind]" type="url" />
                        </div>
                    </fieldset>

                    <div v-if="!meetingsFlag" class="flex items-center gap-3">
                        <Checkbox id="meeting-published" v-model:checked="form.is_published" />
                        <Label for="meeting-published">{{ trans('group.meetings.field.published') }}</Label>
                    </div>

                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="form.processing">{{ trans('group.meetings.save') }}</Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="form.processing" @click="close">
                            {{ trans('group.meetings.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
