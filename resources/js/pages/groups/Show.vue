<script setup lang="ts">
// Group detail page (#188, PRD #186) — the "committee shell" every Group runs on,
// expressed once and reused for every Kind. A persistent header (full-bleed banner
// from the curated set with the Group name overlaid, the parent as a breadcrumb, a
// lifecycle badge), a sticky in-body section-tab strip (the first consumer of the
// section-tab relocation, ADR-0013 amendment), and the Overview tab.
//
// Roster (#189) and Meetings (#190) supply their own surfaces on top of this shell.
// The Group's name and About Us are member-authored content, rendered as-authored;
// everything else is translated chrome (ADR-0004). Officer edits to the Overview
// (#191) — inline About Us and banner selection — render only behind the server's
// `can.update` hint; the GroupPolicy enforces every mutation regardless.
import GroupDocuments from '@/components/GroupDocuments.vue';
import GroupFavourites from '@/components/GroupFavourites.vue';
import GroupHours from '@/components/GroupHours.vue';
import GroupJoinNotice from '@/components/GroupJoinNotice.vue';
import GroupMeetings from '@/components/GroupMeetings.vue';
import GroupObjects from '@/components/GroupObjects.vue';
import GroupQualifications, { type QualificationScreen } from '@/components/GroupQualifications.vue';
import GroupRoster from '@/components/GroupRoster.vue';
import GroupScheduling from '@/components/GroupScheduling.vue';
import ObjectsViewSwitch from '@/components/ObjectsViewSwitch.vue';
import GroupSettings from '@/components/GroupSettings.vue';
import type { SettingsBookings } from '@/components/GroupBookingTypesList.vue';
import type { SettingsTourRules } from '@/components/GroupTourRulesCard.vue';
import GroupTours, { type ToursPageTour } from '@/components/GroupTours.vue';
import type { SettingsTour } from '@/components/GroupToursCard.vue';
import SectionTabs from '@/components/SectionTabs.vue';
import TextLink from '@/components/TextLink.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import type { NavNode } from '@/chrome/types';
import EmailMenu from '@/emailing/EmailMenu.vue';
import { type EmailReason, type Recipient } from '@/emailing/composer';
import { bannerSources, defaultBannerKey, groupBannerKeys, groupBanners } from '@/groups/banners';
import { useChromeBar } from '@/composables/useChromeReveal';
import AppLayout from '@/layouts/AppLayout.vue';
import PostByline from '@/news/PostByline.vue';
import type { PostSummary } from '@/news/types';
import {
    type DonorMatch,
    type GroupHours as GroupHoursData,
    type GroupLibrary,
    type Meeting,
    type MeetingParticipant,
    type ObjectsFavourites,
    type ObjectsTab,
    type RosterMember,
    type RosterMeta,
    type Scheduling,
    type SharedData,
} from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { PhImage, PhPencilSimple } from '@phosphor-icons/vue';
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';

interface Parent {
    name: string;
    slug: string;
}

interface ChildGroup {
    name: string;
    slug: string;
    // A Container has no page (#293), so it renders as plain text, not a link (#968).
    is_container: boolean;
}

// One row of the Leadership card (#1238): a Position in the Group's own words (not
// translated), or, for a Group with no Positions, a role key to translate.
interface LeadershipEntry {
    role: string | null;
    position: string | null;
    member_id: number;
    name: string;
}

interface Facts {
    member_count: number;
    meets: boolean;
    time_boxed: boolean;
    start_date: string | null;
    end_date: string | null;
}

const props = defineProps<{
    group: {
        id: number;
        name: string;
        slug: string;
        archived: boolean;
        end_date: string | null;
        parent: Parent | null;
        banner_key: string | null;
        capabilities: {
            meetings: boolean;
            // Whether the Group runs vetting (#792) — opens the Tours tab.
            vetting: boolean;
            // Whether the Group keeps Objects (#1059) — opens the Objects tab.
            objects: boolean;
            documents: boolean;
            scheduling: boolean;
            collectsVisitorCount: boolean;
            collectsExtraInteractions: boolean;
            collectsVisitorProvenance: boolean;
        };
        // The Group's self-serve unit length (#585) — the Scheduling tab's "Write my shift" dialog
        // derives a Shift's end from it.
        selfServeUnitMinutes: number;
    };
    section: string;
    // The sections a Donor opens on their Friends Group (#1209), or null for every tab. For a
    // Donor the page also drops the Email control and the links to pages the gate refuses them.
    openSections: string[] | null;
    // ADR-0037 §2: true when the active section is members-only (Meetings, the Tours page, Objects)
    // and the viewer is not a member. The section shows only the join notice; its payload is empty.
    joinNotice: boolean;
    // UI hints from the policies — drive the officer affordances only; the server
    // enforces every mutation regardless. `update` gates the Overview edits (#191);
    // `createMeeting` gates the Meetings tab's "New meeting" control (#193);
    // `manageRoster` gates the Roster tab's officer CRUD (#192);
    // `createSchedule` gates the Scheduling tab's "New schedule" control (#354);
    // `manageSettings` gates the Settings tab (ADR-0027 §1).
    can: {
        update: boolean;
        createMeeting: boolean;
        manageRoster: boolean;
        // `viewDonations` gates the roster's Last donation column and Donations dialog (#1212).
        viewDonations: boolean;
        // `addDonor` gates the Roster tab's Add donor (#1210), behind the `people-records` flag.
        addDonor: boolean;
        createSchedule: boolean;
        // `viewPastSchedules` gates the Scheduling tab's "Past schedules" link (ADR-0037 §4).
        viewPastSchedules: boolean;
        manageSettings: boolean;
        manageReminders: boolean;
        manageEmptyDesk: boolean;
        manageSelfServe: boolean;
        manageAudiences: boolean;
        manageShiftKinds: boolean;
        // `manageTours` gates the Settings tab's Tours card (#788).
        manageTours: boolean;
        // `manageTourRules` gates the Settings tab's Tour rules card (#793).
        manageTourRules: boolean;
        // `manageBookings` gates the Settings tab's Group tours card (#794).
        manageBookings: boolean;
        enterHours: boolean;
        viewReports: boolean;
        // `manageDocuments` gates the Documents tab's upload control and uploader column (#712).
        manageDocuments: boolean;
    };
    // The Email control's empty state (#513, ADR-0024 §6) — why the viewer can pick no
    // Audience on this Group-scoped surface, or null when at least one is pickable. Read
    // by every Email control on the page (the strip, the roster, the opened Schedule).
    // `roster` is the strip control's hand-pick pool (#551): the Group's roster shaped as
    // the composer's Recipient (a standing hint, never an address), sent on every section
    // so "Pick people…" has rows to tick wherever the strip opens, not only on Members.
    email: { reason: EmailReason | null; roster: Recipient[] };
    roster: RosterMember[];
    rosterMeta: RosterMeta;
    meetings: Meeting[];
    // The Documents tab's payload (#712, ADR-0030), resolved only on that tab.
    library: GroupLibrary;
    scheduling: Scheduling;
    // Optional props a Scheduling dialog loads by partial reload when it opens (ADR-0005): the
    // Booking form's client suggestions and a seat-holder's substitutes. Absent on a visit.
    bookingClients?: string[];
    substitutes?: { id: number; name: string }[];
    // The meeting dialog's Participant picker options (#1194), loaded the same way.
    meetingParticipantOptions?: MeetingParticipant[];
    // The Add donor search's matches (#1210), loaded by partial reload as the officer types.
    donorMatches?: DonorMatch[];
    hours: GroupHoursData;
    // A qualification screen's payload (#789) — by Tour or by Member — or null on every other page.
    qualifications: QualificationScreen | null;
    // The Tours page's payload (#792), resolved only on that page.
    tours: ToursPageTour[];
    // The Objects tab's payload (#1059), resolved only on that tab.
    objects: ObjectsTab;
    // The Objects tab's Favourites view and its `?view=` switch (#1062), resolved only on that tab.
    favourites: ObjectsFavourites;
    // The Settings tab's payload (ADR-0027), resolved only on that tab. Each card's values ride
    // only with that card's right: the Reminders card (#486) reads `reminders`, the Empty-desk
    // alert card (#487) `emptyDesk`, the Self-serve shifts card (#582) `selfServe`, the Shift kinds
    // card (#567) `shiftKinds`. The Objects are managed on their own tab (#1061).
    settings: {
        reminders: { enabled: boolean; leadDays: number } | null;
        emptyDesk: { enabled: boolean; daysAhead: number; shiftKinds: { id: number; name: string; watched: boolean }[] } | null;
        selfServe: { enabled: boolean; unitMinutes: number } | null;
        audiences: { enabled: boolean; private: boolean } | null;
        shiftKinds: { id: number; name: string; active: boolean; offSite: boolean; sortOrder: number; tours: string[] }[] | null;
        // The Tours card (#788): the Tour list and the kinds to map onto.
        tours: { tours: SettingsTour[]; shiftKinds: { id: number; name: string; active: boolean }[] } | null;
        // The Tour rules card (#793): the trainee Tour, the starter Tours and the LOA rule.
        tourRules: SettingsTourRules | null;
        bookings: SettingsBookings | null;
        // The Sub-groups card (#888): DMV Settings at this Group's row, for its Chair or Secretary.
        subGroupsHref: string | null;
        // The Save bar's last-changed line (#1074); only on the Settings section.
        lastChanged: { name: string; date: string } | null;
    };
    overview: {
        description: string | null;
        // How to join (#867): the join steps, as-authored; null shows the fallback line.
        how_to_join: string | null;
        // The root DMV Group has no Chair, so its fallback line points to the DMV Executive.
        is_root: boolean;
        children: ChildGroup[];
        leadership: LeadershipEntry[];
        // The Group's three latest Posts the viewer may read (#987), newest first, and News
        // filtered to this Group; null on the root, which nobody posts to (no card).
        posts: PostSummary[];
        news_href: string | null;
        facts: Facts;
    };
}>();

const page = usePage<SharedData>();
const formatDate = (iso: string) => new Intl.DateTimeFormat(page.props.locale, { dateStyle: 'long' }).format(new Date(iso));

// Lifecycle badge: Archived takes precedence; otherwise a time-boxed Group whose
// window has closed reads "Ended <date>". An open or open-ended Group shows none.
const ended = computed(() => !props.group.archived && props.group.end_date !== null && new Date(props.group.end_date) < new Date());

// The in-body section tabs. Overview · Roster are always present; Meetings, Documents
// (#712), Scheduling, Tours and Objects (#1059) each render when the Group runs that capability,
// for members and non-members alike (ADR-0037 §2: a non-member's Meetings, Tours or Objects tab
// shows only the join notice). Hours is always-on (ADR-0022
// §3): its tab renders on every Group and sub-Group, now a real tab carrying the
// extra-hours entry surface (#408). Settings comes last, only for a viewer
// holding a configuration right, on every visit, empty or not (ADR-0027 §1). Hrefs are
// English-canonical; SectionTabs localises them to the active locale (ADR-0008).
const tabs = computed<NavNode[]>(() => {
    const href = (section: string) => (section === 'overview' ? `/groups/${props.group.slug}` : `/groups/${props.group.slug}/${section}`);
    const sections: [string, string, boolean][] = [
        ['overview', 'group.tab.overview', true],
        ['roster', 'group.tab.members', true],
        ['meetings', 'group.tab.meetings', props.group.capabilities.meetings],
        ['documents', 'group.tab.documents', props.group.capabilities.documents],
        ['scheduling', 'group.tab.scheduling', props.group.capabilities.scheduling],
        ['tours', 'group.tab.tours', props.group.capabilities.vetting],
        ['objects', 'group.tab.objects', props.group.capabilities.objects],
        ['hours', 'group.tab.hours', true],
        ['settings', 'group.tab.settings', props.can.manageSettings],
    ];
    // A Donor on their Friends Group (#1209) gets only the sections the server opens to them.
    const open = props.openSections;
    return sections
        .filter(([section, , shown]) => shown && (open === null || open.includes(section)))
        .map(([section, labelKey]) => ({ href: href(section), labelKey }));
});

// The section bar is chrome too (#740): below lg it hides and shows with the top bar as
// one unit. Its measured height feeds the jump offsets of the roster's A–Z rail:
// --section-bar-height is the full height (rows always clear the whole stack), and
// --section-bar-offset is the part on screen now (the rail sits just below it).
const sectionBar = useTemplateRef<HTMLElement>('sectionBar');
const { hidden: chromeHidden } = useChromeBar(sectionBar);
const { height: sectionBarHeight } = useElementSize(sectionBar, undefined, { box: 'border-box' });
const stickyOffsets = computed(() => ({
    '--section-bar-height': `${sectionBarHeight.value}px`,
    '--section-bar-offset': chromeHidden.value ? '0px' : `${sectionBarHeight.value}px`,
}));

// The time-boxed dates fact, phrased by which ends are known.
const datesFact = computed(() => {
    const { start_date, end_date } = props.overview.facts;
    if (start_date && end_date) return trans('group.facts_dates', { start: formatDate(start_date), end: formatDate(end_date) });
    if (start_date) return trans('group.facts_starts', { date: formatDate(start_date) });
    if (end_date) return trans('group.facts_ends', { date: formatDate(end_date) });
    return null;
});

// The selected banner's AVIF + JPG sources. An unset (or unknown) banner_key
// falls back to the default banner (Rotunda); the heritage gradient stays as the
// base layer underneath, showing through only while the image loads.
const banner = computed(() => bannerSources(props.group.banner_key) ?? groupBanners[defaultBannerKey]);

// Officer edits (#191) — gated entirely by `can.update`; the controls below only
// render when the server says so. Two independent forms hit `groups.update`, each
// sending exactly the field it owns so an unsaved About edit never rides along
// with a banner pick and vice versa.
const updateUrl = () => route('groups.update', { group: props.group.slug });

const editingAbout = ref(false);
const aboutForm = useForm<{ description: string | null }>({ description: props.overview.description });
// Bridge the nullable form field to the Textarea (which takes string|number):
// an emptied field persists as null so the Overview shows its "no description" state.
const aboutDraft = computed({
    get: () => aboutForm.description ?? '',
    set: (value: string) => (aboutForm.description = value === '' ? null : value),
});
const saveAbout = () =>
    aboutForm.patch(updateUrl(), {
        preserveScroll: true,
        onSuccess: () => (editingAbout.value = false),
    });
const cancelAbout = () => {
    aboutForm.description = props.overview.description;
    editingAbout.value = false;
};

// The How to join card (#867) edits the same way, with its own form and field.
const editingJoin = ref(false);
const joinForm = useForm<{ how_to_join: string | null }>({ how_to_join: props.overview.how_to_join });
const joinDraft = computed({
    get: () => joinForm.how_to_join ?? '',
    set: (value: string) => (joinForm.how_to_join = value === '' ? null : value),
});
const saveJoin = () =>
    joinForm.patch(updateUrl(), {
        preserveScroll: true,
        onSuccess: () => (editingJoin.value = false),
    });
const cancelJoin = () => {
    joinForm.how_to_join = props.overview.how_to_join;
    editingJoin.value = false;
};

const bannerPickerOpen = ref(false);
const bannerForm = useForm<{ banner_key: string | null }>({ banner_key: props.group.banner_key });
const pickBanner = (key: string | null) => {
    bannerForm.banner_key = key;
    bannerForm.patch(updateUrl(), {
        preserveScroll: true,
        onSuccess: () => (bannerPickerOpen.value = false),
    });
};
</script>

<template>
    <Head :title="group.name" />

    <AppLayout>
        <div class="flex h-full flex-1 flex-col" :style="stickyOffsets">
            <!-- Persistent header — a full-bleed banner from the curated set (#191),
                 the Group name on a dark bottom gradient, the parent breadcrumb, and
                 the lifecycle badge. The heritage gradient shows through as the
                 neutral default when no banner is set. No Kind badge (PRD #186).
                 Its height follows the screen height (#959): 28% of it, from 96 to 224 px.
                 svh, not dvh, so a phone's browser bar does not make the page jump; 28%
                 keeps the 224 px banner at the help screenshots' 800 px height. A min
                 height, not a height, so a long Group name grows the banner, not clips. -->
            <header
                class="from-rom-ink to-rom-slate-700 relative isolate flex min-h-[clamp(6rem,28svh,14rem)] items-end overflow-hidden bg-gradient-to-br"
            >
                <picture v-if="banner">
                    <source :srcset="banner.avif" type="image/avif" />
                    <img :src="banner.jpg" :alt="trans('group.banner.aria')" class="absolute inset-0 h-full w-full object-cover" />
                </picture>
                <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/45 to-black/10"></div>

                <!-- Officer affordance: pick the Group's banner from the curated set. -->
                <Dialog v-if="can.update" v-model:open="bannerPickerOpen">
                    <DialogTrigger as-child>
                        <Button variant="secondary" size="sm" class="absolute top-4 right-4 z-10 gap-1.5">
                            <PhImage class="h-4 w-4" />
                            {{ trans('group.edit.banner') }}
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>{{ trans('group.edit.banner_title') }}</DialogTitle>
                        </DialogHeader>
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            <!-- The 6 curated landmarks. An unset Group defaults to Rotunda,
                                 so the Rotunda swatch reads as selected when banner_key is null. -->
                            <button
                                v-for="key in groupBannerKeys"
                                :key="key"
                                type="button"
                                class="focus-visible:ring-rom-slate flex flex-col items-stretch gap-1.5 focus-visible:ring-2 focus-visible:outline-none"
                                :disabled="bannerForm.processing"
                                @click="pickBanner(key)"
                            >
                                <picture
                                    class="block h-16 w-full border-2"
                                    :class="(group.banner_key ?? defaultBannerKey) === key ? 'border-rom-slate' : 'border-transparent'"
                                >
                                    <source :srcset="groupBanners[key].avif" type="image/avif" />
                                    <img :src="groupBanners[key].jpg" alt="" class="h-full w-full object-cover" />
                                </picture>
                                <span class="text-muted-foreground text-sm">{{ trans(`group.banner.option.${key}`) }}</span>
                            </button>
                        </div>
                    </DialogContent>
                </Dialog>

                <!-- With the Change banner button, the top padding clears it, so a short
                     banner never puts the button over the parent link or the name. The
                     padding follows the button's top-4 and its height: 36 px, or 44 px on
                     a touch screen (pointer-coarse). -->
                <div
                    class="relative z-10 flex w-full flex-col gap-1.5 px-4 pb-4 sm:px-6 sm:pb-6"
                    :class="can.update ? 'pt-14 pointer-coarse:pt-16' : 'pt-4 sm:pt-6'"
                >
                    <nav v-if="group.parent" aria-label="Breadcrumb" class="text-sm text-white/80">
                        <span v-if="openSections !== null">{{ group.parent.name }}</span>
                        <TextLink
                            v-else
                            :href="route('groups.show', { group: group.parent.slug })"
                            class="text-white/80 decoration-white/40 hover:text-white"
                        >
                            {{ group.parent.name }}
                        </TextLink>
                    </nav>
                    <div class="flex flex-wrap items-center gap-3">
                        <h1 class="text-3xl font-semibold text-white sm:text-4xl">{{ group.name }}</h1>
                        <Badge v-if="group.archived" variant="secondary">{{ trans('group.archived') }}</Badge>
                        <Badge v-else-if="ended && group.end_date" variant="warning">
                            {{ trans('group.ended', { date: formatDate(group.end_date) }) }}
                        </Badge>
                    </div>
                </div>
            </header>

            <!-- Sticky in-body section-tab strip, directly under the header (ADR-0013
                 amendment). Reuses SectionTabs in its 'body' placement. The "Email ▾"
                 control sits at the strip's end on every section (#489, ADR-0024 §6);
                 its menu resolves the Group's pickable Audiences server-side. Below lg
                 it slides out with the top bar on scroll down (#740). It hides by a
                 negative sticky top, not a translate: a sticky top does nothing until the
                 bar sticks, so the bar never slides up over the banner. -->
            <div
                ref="sectionBar"
                class="bg-background sticky z-20 flex items-center justify-between gap-3 px-4 py-4 shadow-sm transition-[top] duration-200 ease-out motion-reduce:transition-none sm:px-6"
                :class="chromeHidden ? 'top-[calc(var(--section-bar-height)*-1)]' : 'top-(--header-height)'"
            >
                <SectionTabs :items="tabs" variant="body" :soon-label="trans('group.soon')" />
                <!-- The strip carries the Email control on every section but the roster, where
                     it moves into the roster toolbar beside the officer controls (#490,
                     ADR-0024 §6.2). -->
                <EmailMenu
                    v-if="section !== 'roster' && openSections === null"
                    context="group"
                    :context-subject="group.slug"
                    :group-name="group.name"
                    :roster="email.roster"
                    :reason="email.reason"
                />
            </div>

            <div class="flex-1 p-4 sm:p-6">
                <!-- Overview — two-column, read-only. Main: About Us + child Groups.
                     Sidebar: leadership at a glance + the quiet facts card. Contact
                     details are deliberately omitted from this surface (PRD #186). -->
                <div v-if="section === 'overview'" class="grid gap-6 lg:grid-cols-3">
                    <div class="flex flex-col gap-6 lg:col-span-2">
                        <Card>
                            <CardHeader class="flex flex-row items-center justify-between gap-2 space-y-0">
                                <CardTitle class="text-sm font-semibold tracking-wide uppercase">{{ trans('group.about') }}</CardTitle>
                                <Button v-if="can.update && !editingAbout" variant="ghost" size="sm" class="gap-1.5" @click="editingAbout = true">
                                    <PhPencilSimple class="h-4 w-4" />
                                    {{ trans('group.edit.about') }}
                                </Button>
                            </CardHeader>
                            <CardContent>
                                <form v-if="editingAbout" class="flex flex-col gap-3" @submit.prevent="saveAbout">
                                    <Textarea
                                        v-model="aboutDraft"
                                        :rows="6"
                                        :placeholder="trans('group.edit.about_placeholder')"
                                        :aria-label="trans('group.about')"
                                    />
                                    <div class="flex gap-2">
                                        <Button type="submit" size="sm" :disabled="aboutForm.processing">{{ trans('group.edit.save') }}</Button>
                                        <Button type="button" variant="ghost" size="sm" :disabled="aboutForm.processing" @click="cancelAbout">
                                            {{ trans('group.edit.cancel') }}
                                        </Button>
                                    </div>
                                </form>
                                <template v-else>
                                    <p v-if="overview.description" class="text-rom-ink text-base whitespace-pre-line">{{ overview.description }}</p>
                                    <p v-else class="text-muted-foreground text-sm">{{ trans('group.about_empty') }}</p>
                                </template>
                            </CardContent>
                        </Card>

                        <!-- Latest News (#987, spec #980): the Group's three latest Posts the viewer
                             may read, each opening its Post page, and News filtered to the Group. -->
                        <Card v-if="overview.news_href">
                            <CardHeader class="flex flex-row items-center justify-between gap-2 space-y-0">
                                <CardTitle class="text-sm font-semibold tracking-wide uppercase">{{ trans('group.news') }}</CardTitle>
                                <TextLink :href="overview.news_href" class="text-sm">{{ trans('group.news_all') }}</TextLink>
                            </CardHeader>
                            <CardContent>
                                <ul v-if="overview.posts.length" class="flex flex-col gap-3">
                                    <li v-for="post in overview.posts" :key="post.id" class="flex flex-col gap-0.5">
                                        <Link
                                            :href="route('news.show', { post: post.id })"
                                            class="text-rom-ink font-medium break-words hover:underline"
                                            >{{ post.title }}</Link
                                        >
                                        <PostByline
                                            class="text-muted-foreground text-sm"
                                            :author="post.author.name"
                                            :created-at="post.created_at"
                                            :edited-at="post.edited_at"
                                        />
                                    </li>
                                </ul>
                                <p v-else class="text-muted-foreground text-sm">{{ trans('group.news_empty') }}</p>
                            </CardContent>
                        </Card>

                        <Card v-if="overview.children.length">
                            <CardHeader>
                                <CardTitle class="text-sm font-semibold tracking-wide uppercase">{{ trans('group.children') }}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ul class="flex flex-col gap-2 text-base">
                                    <li v-for="child in overview.children" :key="child.slug">
                                        <span v-if="child.is_container || openSections !== null" class="font-medium">{{ child.name }}</span>
                                        <TextLink v-else :href="route('groups.show', { group: child.slug })" class="font-medium">{{
                                            child.name
                                        }}</TextLink>
                                    </li>
                                </ul>
                            </CardContent>
                        </Card>
                    </div>

                    <div class="flex flex-col gap-6">
                        <Card>
                            <CardHeader>
                                <CardTitle class="text-sm font-semibold tracking-wide uppercase">{{ trans('group.leadership') }}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ul v-if="overview.leadership.length" class="flex flex-col gap-3 text-sm">
                                    <li v-for="(entry, index) in overview.leadership" :key="index" class="flex flex-col gap-0.5">
                                        <span class="text-muted-foreground text-xs font-semibold tracking-wide uppercase">
                                            {{ entry.position ?? trans(`group.role.${entry.role}`) }}
                                        </span>
                                        <span v-if="openSections !== null" class="font-medium">{{ entry.name }}</span>
                                        <TextLink v-else :href="route('members.show', { member: entry.member_id })" class="font-medium">{{
                                            entry.name
                                        }}</TextLink>
                                    </li>
                                </ul>
                                <p v-else class="text-muted-foreground text-sm">{{ trans('group.leadership_empty') }}</p>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle class="text-sm font-semibold tracking-wide uppercase">{{ trans('group.facts') }}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ul class="text-rom-ink flex flex-col gap-2 text-sm">
                                    <li>
                                        {{ transChoice('group.facts_members', overview.facts.member_count) }}
                                    </li>
                                    <li v-if="overview.facts.meets">{{ trans('group.facts_meets') }}</li>
                                    <li v-if="overview.facts.time_boxed && datesFact">{{ datesFact }}</li>
                                </ul>
                            </CardContent>
                        </Card>

                        <!-- How to join (#867, ADR-0037 §3). The fixed `how-to-join` id is the
                             target of the members-only tabs' "How to join" link (#869). -->
                        <Card id="how-to-join" class="scroll-mt-[calc(var(--header-height)+var(--section-bar-height,0px)+2rem)]">
                            <CardHeader class="flex flex-row items-center justify-between gap-2 space-y-0">
                                <CardTitle class="text-sm font-semibold tracking-wide uppercase">{{ trans('group.how_to_join') }}</CardTitle>
                                <Button v-if="can.update && !editingJoin" variant="ghost" size="sm" class="gap-1.5" @click="editingJoin = true">
                                    <PhPencilSimple class="h-4 w-4" />
                                    {{ trans('group.edit.how_to_join') }}
                                </Button>
                            </CardHeader>
                            <CardContent>
                                <form v-if="editingJoin" class="flex flex-col gap-3" @submit.prevent="saveJoin">
                                    <Textarea
                                        v-model="joinDraft"
                                        :rows="6"
                                        :placeholder="trans('group.edit.how_to_join_placeholder')"
                                        :aria-label="trans('group.how_to_join')"
                                    />
                                    <div class="flex gap-2">
                                        <Button type="submit" size="sm" :disabled="joinForm.processing">{{ trans('group.edit.save') }}</Button>
                                        <Button type="button" variant="ghost" size="sm" :disabled="joinForm.processing" @click="cancelJoin">
                                            {{ trans('group.edit.cancel') }}
                                        </Button>
                                    </div>
                                </form>
                                <template v-else>
                                    <p v-if="overview.how_to_join" class="text-rom-ink text-sm whitespace-pre-line">{{ overview.how_to_join }}</p>
                                    <p v-else class="text-muted-foreground text-sm">
                                        {{ trans(overview.is_root ? 'group.how_to_join_empty_root' : 'group.how_to_join_empty') }}
                                    </p>
                                </template>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                <!-- Roster (#189) — the Group-scoped Directory surface, with officer
                     CRUD (#192) behind the `can.manageRoster` hint. -->
                <GroupRoster
                    v-else-if="section === 'roster'"
                    :members="roster"
                    :can-manage="can.manageRoster"
                    :meta="rosterMeta"
                    :group-slug="group.slug"
                    :group-name="group.name"
                    :email-reason="email.reason"
                    :can-manage-tours="can.manageTours"
                    :can-view-donations="can.viewDonations"
                    :can-add-donor="can.addDonor"
                    :donor-matches="donorMatches ?? null"
                />

                <!-- The join notice (ADR-0037 §2) — a non-member's Meetings, Tours or Objects tab, in place of
                     the members-only content. The qualification screens keep their own gates. -->
                <GroupJoinNotice v-else-if="joinNotice" :group-slug="group.slug" />

                <!-- Meetings (#190, #193) — the Group's first own-data, members-only
                     surface, with officer CRUD behind the `can` hints. -->
                <GroupMeetings
                    v-else-if="section === 'meetings'"
                    :meetings="meetings"
                    :can-create="can.createMeeting"
                    :group-slug="group.slug"
                    :group-id="group.id"
                    :group-name="group.name"
                    :participant-options="meetingParticipantOptions ?? null"
                />

                <!-- Documents (#712, ADR-0030) — the Group's Document library: the root Documents the
                     viewer may read, with the upload control behind `can.manageDocuments`. -->
                <GroupDocuments v-else-if="section === 'documents'" :library="library" :can-manage="can.manageDocuments" :group-slug="group.slug" />

                <!-- Scheduling (#353, #354) — the Schedule read surface (a list, an
                     empty state, or a single Schedule opened directly, org-open) with
                     the Scheduler's inline authoring gated by `can.createSchedule`. -->
                <GroupScheduling
                    v-else-if="section === 'scheduling'"
                    :scheduling="scheduling"
                    :booking-clients="bookingClients ?? null"
                    :substitutes="substitutes ?? null"
                    :can-create="can.createSchedule"
                    :can-view-past="can.viewPastSchedules"
                    :collects-visitor-count="group.capabilities.collectsVisitorCount"
                    :collects-extra-interactions="group.capabilities.collectsExtraInteractions"
                    :collects-visitor-provenance="group.capabilities.collectsVisitorProvenance"
                    :self-serve-unit-minutes="group.selfServeUnitMinutes"
                    :group-slug="group.slug"
                    :group-name="group.name"
                    :email-reason="email.reason"
                />

                <!-- Hours (#408, ADR-0022 §2) — always-on on every Group. The extra-hours
                     entry form (gated by `can.enterHours`) and the viewer's own records. -->
                <GroupHours
                    v-else-if="section === 'hours'"
                    :hours="hours"
                    :can-enter="can.enterHours"
                    :can-view-reports="can.viewReports"
                    :group-slug="group.slug"
                />

                <!-- Settings (#604, ADR-0027) — one page of the Group's settings cards, each behind
                     its own `can` hint. The tab and the route answer only to a configuration right. -->
                <GroupSettings
                    v-else-if="section === 'settings'"
                    :runs-scheduling="group.capabilities.scheduling"
                    :reminders="settings.reminders"
                    :can-manage-reminders="can.manageReminders"
                    :empty-desk="settings.emptyDesk"
                    :can-manage-empty-desk="can.manageEmptyDesk"
                    :self-serve="settings.selfServe"
                    :can-manage-self-serve="can.manageSelfServe"
                    :audiences="settings.audiences"
                    :can-manage-audiences="can.manageAudiences"
                    :shift-kinds="settings.shiftKinds"
                    :can-manage-shift-kinds="can.manageShiftKinds"
                    :tours="settings.tours"
                    :can-manage-tours="can.manageTours"
                    :tour-rules="settings.tourRules"
                    :can-manage-tour-rules="can.manageTourRules"
                    :bookings="settings.bookings"
                    :can-manage-bookings="can.manageBookings"
                    :sub-groups-href="settings.subGroupsHref"
                    :last-changed="settings.lastChanged"
                    :group-slug="group.slug"
                />

                <!-- The qualification screens (#789, ADR-0033 §4) — by Tour and by Member, for a Vetting
                     officer, the Chair or super-tier. -->
                <GroupQualifications v-else-if="section === 'tours' && qualifications" :screen="qualifications" :group-slug="group.slug" />

                <!-- Tours (#792, ADR-0033 §5) — who gives each active Tour, for Members of a vetting
                     Group. Tour names link to the by-Tour screens behind `can.manageTours`. -->
                <GroupTours
                    v-else-if="section === 'tours'"
                    :tours="tours"
                    :can-manage="can.manageTours"
                    :can-email="email.reason === null"
                    :group-slug="group.slug"
                    :group-name="group.name"
                    :email-roster="email.roster"
                />

                <!-- Objects (#1059, ADR-0039 §3) — the Group's Available and Unavailable Objects, A to Z,
                     for Members of a Group that keeps Objects. -->
                <div v-else-if="section === 'objects'" class="flex flex-col gap-6">
                    <!-- The Objects | Favourites switch (#1062), kept in the address as ?view=favourites. On
                         the Objects view it shares the header row with Add Object. -->
                    <template v-if="favourites.view === 'favourites'">
                        <ObjectsViewSwitch :view="favourites.view" :favourite-count="favourites.list.length" />
                        <GroupFavourites :favourites="favourites" :objects="objects.list" :group-slug="group.slug" />
                    </template>
                    <GroupObjects v-else :objects="objects" :group-slug="group.slug">
                        <template #header>
                            <ObjectsViewSwitch :view="favourites.view" :favourite-count="favourites.list.length" />
                        </template>
                    </GroupObjects>
                </div>

                <!-- The capability stubs fill in later slices. -->
                <p v-else class="text-muted-foreground py-12 text-center text-base">{{ trans('group.coming_soon') }}</p>
            </div>
        </div>
    </AppLayout>
</template>
