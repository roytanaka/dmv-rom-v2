<script setup lang="ts">
// Group Roster tab (#189, #192, PRD #186) — the Group-scoped instance of the
// Directory surface. Reuses the Directory's row presentation (avatar, name linking
// through to the profile, contact gated by `viewContact`) plus its name filter and
// A–Z jump rail, so a member doesn't learn a new surface. Two Group-specific
// additions per row: the role badge(s) the member holds in this Group, and a
// standing badge shown only when the within-Group standing isn't Full. A roster
// manager also sees a Member's DMV-wide standing when it isn't Active (#877).
//
// Ordering is pure A–Z by surname (officers are surfaced on the Overview, not floated
// here). The payload arrives pre-sorted from the server; the rail re-derives its
// letter buckets from the same surname so the two can never disagree. Contact PII is
// present in a row only when the server deemed the viewer authorized — this surface
// renders what it's given and computes no authority.
//
// Officers (Secretary / Chair / super-tier) get inline CRUD on top of the read
// surface, gated entirely by the server's `can.manageRoster` hint: a "show past
// members" toggle that reveals Resigned, an "Add member" search, and a per-row
// manage menu (change standing with a leave window, assign/revoke roles, resign, and
// the added-in-error hard-remove). Every mutation is enforced by the
// GroupMemberPolicy regardless of what renders.
import AddDonorDialog from '@/components/AddDonorDialog.vue';
import AlphaJumpRail from '@/components/AlphaJumpRail.vue';
import DonationsDialog from '@/components/DonationsDialog.vue';
import EditDonorDialog from '@/components/EditDonorDialog.vue';
import GroupStandingBadge from '@/components/GroupStandingBadge.vue';
import MemberPickList from '@/components/MemberPickList.vue';
import StandingBadge from '@/components/StandingBadge.vue';
import TextLink from '@/components/TextLink.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import EmailMenu from '@/emailing/EmailMenu.vue';
import { telHref } from '@/directory/contact';
import { formatDateOnly } from '@/lib/dates';
import { dmvStandingMarker, rosterMembershipActions } from '@/directory/rosterStanding';
import { type EmailReason, type Recipient } from '@/emailing/composer';
import { type DonorMatch, type RosterMember, type RosterMeta, type SharedData } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { PhCaretDown, PhCaretUp, PhDotsThree, PhMagnifyingGlass, PhPlus } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    members: RosterMember[];
    canManage: boolean;
    meta: RosterMeta;
    groupSlug: string;
    groupName: string;
    // The Email control's empty state for this Group (#513) — passed straight to the toolbar's
    // Email menu so a plain member of the root sees a greyed button with the reason.
    emailReason: EmailReason | null;
    // A Vetting officer, the Chair or super-tier (#789): each row links to the by-Member
    // qualification screen.
    canManageTours: boolean;
    // Whoever keeps the Group's Donations (#1212): the Last donation column and the row's
    // Donations dialog.
    canViewDonations: boolean;
    // Add donor (#1210) on a Group that takes donors, and the search's matches once asked for.
    canAddDonor: boolean;
    donorMatches: DonorMatch[] | null;
}>();

// The Group's roster as the composer's hand-pick pool (#490, ADR-0024 §6.2): the same
// Group-context Audiences the section-tab strip offers, here in the roster toolbar. Shaped to
// the composer's Recipient (a within-Group standing hint, never an address); the server
// re-resolves who is actually reached.
const emailRoster = computed<Recipient[]>(() =>
    props.members.map((member) => ({
        id: member.id,
        first_name: member.first_name,
        last_name: member.last_name,
        photo: member.photo,
        standing: member.group_standing,
    })),
);

// The standings an officer may set directly. Resigned is reached through the Resign
// action (it keeps history), and Deceased is never set here — both are excluded.
const SETTABLE_STANDINGS = ['full', 'loa', 'trainee', 'transitional', 'auxiliary', 'projects', 'emeritus', 'inactive', 'donor'] as const;

// Live name search over the loaded roster — a case-insensitive substring of the full
// name. Nothing here touches the server.
const search = ref('');

const filteredMembers = computed(() => {
    const needle = search.value.trim().toLowerCase();
    if (needle === '') return props.members;
    return props.members.filter((member) => `${member.first_name} ${member.last_name}`.toLowerCase().includes(needle));
});

// The A–Z bucket for a surname: its first letter, accent-folded (so "Étienne" jumps
// under E) and uppercased. Non-letter or empty names fall outside A–Z.
const jumpLetter = (member: RosterMember) =>
    member.last_name
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .charAt(0)
        .toUpperCase();

const availableLetters = computed(() => [...new Set(filteredMembers.value.map(jumpLetter))]);

// The first row id under each letter, so a rail tap scrolls straight to the bucket.
const firstIdByLetter = computed(() => {
    const map = new Map<string, number>();
    for (const member of filteredMembers.value) {
        const letter = jumpLetter(member);
        if (!map.has(letter)) map.set(letter, member.id);
    }
    return map;
});

const anchorId = (member: RosterMember) => {
    const letter = jumpLetter(member);
    return firstIdByLetter.value.get(letter) === member.id ? `roster-letter-${letter}` : undefined;
};

const jumpTo = (letter: string) => {
    document.getElementById(`roster-letter-${letter}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const initials = (member: RosterMember) => `${member.first_name.charAt(0)}${member.last_name.charAt(0)}`.toUpperCase();

const displayName = (member: RosterMember) => `${member.last_name}, ${member.first_name}`;

const hasContact = (member: RosterMember) => member.email !== undefined || member.phone !== undefined;

// The DMV-wide standing marker (#877): shown to a roster manager when the Category isn't Active.
const dmvStanding = (member: RosterMember) => dmvStandingMarker(member.standing, props.canManage);

// Empty-state colspan tracks the optional officer columns: DMV standing (#877) and Actions.
// The Actions column carries the roster CRUD (#192) and the Tours link (#789).
const hasActions = computed(() => props.canManage || props.canManageTours || props.canViewDonations);
const columnCount = computed(() => 5 + (props.canManage ? 1 : 0) + (props.canViewDonations ? 1 : 0) + (hasActions.value ? 1 : 0));

// --- Donations (#1212) -----------------------------------------------------------

const page = usePage<SharedData>();

// Sorting by Last donation: off (A–Z), newest first, then oldest first with those who never gave
// at the top, so lapsed donors are easy to find. The A–Z rail hides while it is on.
const donationSort = ref<'desc' | 'asc' | null>(null);

const toggleDonationSort = () => {
    donationSort.value = donationSort.value === null ? 'desc' : donationSort.value === 'desc' ? 'asc' : null;
};

const displayedMembers = computed(() => {
    const direction = donationSort.value;
    if (direction === null) return filteredMembers.value;
    return [...filteredMembers.value].sort((a, b) => {
        const left = a.last_donation ?? '';
        const right = b.last_donation ?? '';
        return direction === 'desc' ? right.localeCompare(left) : left.localeCompare(right);
    });
});

// The open Donations dialog, by membership, re-read from the roster so a save shows at once.
const donationsMembershipId = ref<number | null>(null);
const donationsMember = computed(() => props.members.find((member) => member.membership_id === donationsMembershipId.value) ?? null);

// --- Officer CRUD (#192) ----------------------------------------------------

// Show-past toggle: a server round-trip that re-resolves the roster with (or
// without) the Resigned reveal. The officer-only gate also lives server-side.
const toggleShowPast = (next: boolean) => {
    const params = next ? { group: props.groupSlug, section: 'roster', past: 1 } : { group: props.groupSlug, section: 'roster' };
    router.get(route('groups.show', params), {}, { preserveScroll: true, preserveState: false });
};

// Toggle an item on or off within a form's array — the shared control for the role
// checkboxes in both dialogs.
const toggleIn = <T,>(list: T[], item: T, on: boolean) => {
    const index = list.indexOf(item);
    if (on && index === -1) list.push(item);
    if (!on && index !== -1) list.splice(index, 1);
};

// Add member — tick one or more of the Group's non-members (#873) in the shared pick list, set
// standing (default Full) for all of them, and optionally assign roles. Roles come only with a
// single Member: officers assign roles one person at a time, and the server agrees.
const addOpen = ref(false);
const addForm = useForm<{ member_ids: number[]; status: string; roles: string[] }>({ member_ids: [], status: 'full', roles: [] });

const rolesLocked = computed(() => addForm.member_ids.length > 1);

watch(rolesLocked, (locked) => {
    if (locked) addForm.roles = [];
});

// The batch errors arrive per index (`member_ids.2`); the dialog shows the first.
const memberIdsError = computed(() => Object.entries(addForm.errors).find(([key]) => key.startsWith('member_ids'))?.[1]);

const openAdd = () => {
    addForm.reset();
    addForm.clearErrors();
    addOpen.value = true;
};

const submitAdd = () => {
    addForm.post(route('group-members.store', { group: props.groupSlug }), {
        preserveScroll: true,
        onSuccess: () => (addOpen.value = false),
    });
};

// Manage a membership — change standing, set a leave window, assign/revoke roles.
const editMember = ref<RosterMember | null>(null);
const editForm = useForm<{ status: string; position: string; loa_start: string; loa_end: string; roles: string[] }>({
    status: 'full',
    position: '',
    loa_start: '',
    loa_end: '',
    roles: [],
});

const editOpen = computed({
    get: () => editMember.value !== null,
    set: (open: boolean) => {
        if (!open) editMember.value = null;
    },
});

const openManage = (member: RosterMember) => {
    editForm.status = member.group_standing;
    editForm.position = member.position ?? '';
    editForm.loa_start = member.loa_start ?? '';
    editForm.loa_end = member.loa_end ?? '';
    editForm.roles = [...member.group_roles];
    editForm.clearErrors();
    editMember.value = member;
};

// The leave dates show, and are sent, only for On leave; the server clears them otherwise (#892).
const onLeave = computed(() => editForm.status === 'loa');

const submitManage = () => {
    if (editMember.value === null) return;
    editForm
        .transform((data) => ({
            ...data,
            loa_start: (onLeave.value && data.loa_start) || null,
            loa_end: (onLeave.value && data.loa_end) || null,
        }))
        .patch(route('group-members.update', { membership: editMember.value.membership_id }), {
            preserveScroll: true,
            onSuccess: () => (editMember.value = null),
        });
};

// Add donor and Edit donor (#1210) live in their own dialogs.
const addDonorOpen = ref(false);
const editDonor = ref<RosterMember | null>(null);

// Resign — the default soft "remove": a status change that keeps the row and its
// history, so a resigned member can later be reinstated.
const resign = (member: RosterMember) => {
    if (window.confirm(trans('group.roster.confirm_resign'))) {
        router.patch(route('group-members.update', { membership: member.membership_id }), { status: 'resigned' }, { preserveScroll: true });
    }
};

// Reinstate — a Resigned row returns to Full. Its roles were removed when it resigned (#1011)
// and none come back; an officer assigns any afresh through Manage.
const reinstate = (member: RosterMember) => {
    if (window.confirm(trans('group.roster.confirm_reinstate'))) {
        router.patch(route('group-members.update', { membership: member.membership_id }), { status: 'full' }, { preserveScroll: true });
    }
};

// Hard-remove — the true row delete, offered only for an added-in-error membership
// with no dependent records (`can_hard_remove`). On a Donor row it is Remove a Donor (#1211),
// whose confirmation says whether the person or only the membership goes.
const hardRemove = (member: RosterMember) => {
    const message = member.donor_removal ? trans(`group.donor.confirm_remove_${member.donor_removal}`) : trans('group.roster.confirm_remove');
    if (window.confirm(message)) {
        router.delete(route('group-members.destroy', { membership: member.membership_id }), { preserveScroll: true });
    }
};
</script>

<template>
    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="relative sm:max-w-xs sm:flex-1">
                <PhMagnifyingGlass class="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                <Input
                    v-model="search"
                    type="search"
                    :placeholder="trans('group.roster.search.placeholder')"
                    :aria-label="trans('group.roster.search.label')"
                    class="pl-9"
                />
            </div>

            <!-- Officer controls: show-past toggle + add member (#192), and the Email control
                 (#490, ADR-0024 §6.2) — the Group-context Audiences, moved into the roster
                 toolbar. The Email menu is present for every member; the officer CRUD is gated. -->
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <template v-if="canManage">
                    <label class="text-muted-foreground flex items-center gap-2 text-sm">
                        <Checkbox :checked="meta.showingPast" @update:checked="toggleShowPast" />
                        {{ trans('group.roster.show_past') }}
                    </label>
                    <Button type="button" size="sm" class="gap-1.5" @click="openAdd">
                        <PhPlus class="size-4" />
                        {{ trans('group.roster.add') }}
                    </Button>
                </template>
                <Button v-if="canAddDonor" type="button" size="sm" variant="outline" class="gap-1.5" @click="addDonorOpen = true">
                    <PhPlus class="size-4" />
                    {{ trans('group.donor.add') }}
                </Button>
                <EmailMenu context="group" :context-subject="groupSlug" :group-name="groupName" :roster="emailRoster" :reason="emailReason" />
            </div>
        </div>

        <div class="flex items-start gap-2">
            <div class="min-w-0 flex-1">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-12"
                                ><span class="sr-only">{{ trans('group.roster.column.name') }}</span></TableHead
                            >
                            <TableHead>{{ trans('group.roster.column.name') }}</TableHead>
                            <TableHead class="hidden md:table-cell">{{ trans('group.roster.column.roles') }}</TableHead>
                            <TableHead class="hidden lg:table-cell">{{ trans('group.roster.column.contact') }}</TableHead>
                            <!-- A roster manager sees the DMV-wide standing in its own column (#877); the
                                 headers tell the two apart, as legacy's DMV Status / Status did. -->
                            <TableHead v-if="canManage" class="hidden md:table-cell">{{ trans('group.roster.column.dmv_standing') }}</TableHead>
                            <TableHead class="hidden md:table-cell">{{
                                trans(canManage ? 'group.roster.column.group_standing' : 'group.roster.column.standing')
                            }}</TableHead>
                            <TableHead
                                v-if="canViewDonations"
                                :aria-sort="donationSort === 'desc' ? 'descending' : donationSort === 'asc' ? 'ascending' : 'none'"
                            >
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1"
                                    :title="trans('group.donations.sort')"
                                    @click="toggleDonationSort"
                                >
                                    {{ trans('group.donations.last_donation') }}
                                    <PhCaretDown v-if="donationSort === 'desc'" class="size-3.5" />
                                    <PhCaretUp v-else-if="donationSort === 'asc'" class="size-3.5" />
                                </button>
                            </TableHead>
                            <TableHead v-if="hasActions" class="w-12 text-right"
                                ><span class="sr-only">{{ trans('group.roster.column.actions') }}</span></TableHead
                            >
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="member in displayedMembers"
                            :id="anchorId(member)"
                            :key="member.id"
                            class="scroll-mt-[calc(var(--header-height)+var(--section-bar-height,0px)+2rem)]"
                        >
                            <TableCell>
                                <Avatar size="sm">
                                    <AvatarImage v-if="member.photo" :src="member.photo" :alt="`${member.first_name} ${member.last_name}`" />
                                    <AvatarFallback>{{ initials(member) }}</AvatarFallback>
                                </Avatar>
                            </TableCell>
                            <TableCell class="whitespace-normal">
                                <TextLink class="font-medium" :href="route('members.show', { member: member.id })">{{
                                    displayName(member)
                                }}</TextLink>
                                <!-- On a phone the other columns hide; their facts ride under the name. -->
                                <div
                                    v-if="member.group_roles.length || member.group_standing !== 'full' || dmvStanding(member)"
                                    class="mt-1 flex flex-wrap gap-1.5 md:hidden"
                                >
                                    <Badge v-for="role in member.group_roles" :key="role" variant="secondary" class="whitespace-normal">{{
                                        trans(`group.role.${role}`)
                                    }}</Badge>
                                    <GroupStandingBadge :standing="member.group_standing" class="whitespace-normal" />
                                    <StandingBadge v-if="dmvStanding(member)" :standing="member.standing" class="whitespace-normal" />
                                </div>
                                <p v-if="member.position" class="text-muted-foreground mt-1 text-sm md:hidden">{{ member.position }}</p>
                                <!-- A narrow cell breaks the address after the @ first, and mid-word only if it must. -->
                                <div v-if="hasContact(member)" class="text-muted-foreground mt-1 flex flex-col text-sm wrap-anywhere lg:hidden">
                                    <a v-if="member.email !== undefined" :href="`mailto:${member.email}`" class="underline-offset-4 hover:underline"
                                        >{{ member.email.split('@')[0] }}@<wbr />{{ member.email.split('@')[1] }}</a
                                    >
                                    <a v-if="member.phone" :href="telHref(member.phone)" class="underline-offset-4 hover:underline">{{
                                        member.phone
                                    }}</a>
                                </div>
                            </TableCell>
                            <TableCell class="hidden whitespace-normal md:table-cell">
                                <!-- Roles, then the free-text Position (#1004): "Chair · Representing …". -->
                                <div v-if="member.group_roles.length || member.position" class="flex flex-wrap items-center gap-1.5">
                                    <Badge v-for="role in member.group_roles" :key="role" variant="secondary">{{
                                        trans(`group.role.${role}`)
                                    }}</Badge>
                                    <span v-if="member.group_roles.length && member.position" aria-hidden="true" class="text-muted-foreground"
                                        >·</span
                                    >
                                    <span v-if="member.position" class="text-sm">{{ member.position }}</span>
                                </div>
                            </TableCell>
                            <TableCell class="text-muted-foreground hidden text-sm lg:table-cell">
                                <div v-if="hasContact(member)" class="flex flex-col">
                                    <a
                                        v-if="member.email !== undefined"
                                        :href="`mailto:${member.email}`"
                                        class="underline-offset-4 hover:underline"
                                        >{{ member.email }}</a
                                    >
                                    <a v-if="member.phone" :href="telHref(member.phone)" class="underline-offset-4 hover:underline">{{
                                        member.phone
                                    }}</a>
                                </div>
                                <span v-else>{{ trans('group.roster.no_contact') }}</span>
                            </TableCell>
                            <TableCell v-if="canManage" class="hidden md:table-cell">
                                <StandingBadge v-if="dmvStanding(member)" :standing="member.standing" />
                            </TableCell>
                            <TableCell class="hidden md:table-cell"><GroupStandingBadge :standing="member.group_standing" /></TableCell>
                            <TableCell v-if="canViewDonations" class="text-sm whitespace-nowrap">{{
                                member.last_donation ? formatDateOnly(member.last_donation, page.props.locale) : ''
                            }}</TableCell>
                            <TableCell v-if="hasActions" class="text-right">
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button type="button" variant="ghost" size="icon" class="size-8">
                                            <PhDotsThree class="size-4" />
                                            <span class="sr-only">{{ trans('group.roster.manage') }}</span>
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <template v-if="canManage">
                                            <DropdownMenuItem
                                                v-if="rosterMembershipActions(member.group_standing).manage"
                                                @select="openManage(member)"
                                                >{{ trans('group.roster.manage') }}</DropdownMenuItem
                                            >
                                            <DropdownMenuItem v-if="rosterMembershipActions(member.group_standing).resign" @select="resign(member)">{{
                                                trans('group.roster.resign')
                                            }}</DropdownMenuItem>
                                            <DropdownMenuItem
                                                v-if="rosterMembershipActions(member.group_standing).reinstate"
                                                @select="reinstate(member)"
                                                >{{ trans('group.roster.reinstate') }}</DropdownMenuItem
                                            >
                                            <DropdownMenuItem v-if="member.donor_fields" @select="editDonor = member">{{
                                                trans('group.donor.edit')
                                            }}</DropdownMenuItem>
                                        </template>
                                        <DropdownMenuItem
                                            v-if="canViewDonations && member.membership_id"
                                            @select="donationsMembershipId = member.membership_id"
                                            >{{ trans('group.donations.roster_link') }}</DropdownMenuItem
                                        >
                                        <DropdownMenuItem
                                            v-if="canManageTours"
                                            @select="
                                                router.visit(route('groups.tours.member', { group: groupSlug, membership: member.membership_id }))
                                            "
                                            >{{ trans('group.qualifications.roster_link') }}</DropdownMenuItem
                                        >
                                        <template v-if="member.can_hard_remove">
                                            <DropdownMenuSeparator />
                                            <DropdownMenuItem class="text-destructive" @select="hardRemove(member)">{{
                                                trans(member.donor_removal ? 'group.donor.remove' : 'group.roster.remove')
                                            }}</DropdownMenuItem>
                                        </template>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </TableCell>
                        </TableRow>

                        <!-- Empty roster vs a search that matched nobody read as distinct states. -->
                        <TableRow v-if="!filteredMembers.length">
                            <TableCell :colspan="columnCount" class="text-muted-foreground py-10 text-center">
                                {{ members.length ? trans('group.roster.no_matches') : trans('group.roster.empty') }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <!-- A–Z jump rail: a large-screen scanning aid that sticks beside the table.
                 It rides just below whatever part of the sticky bars is on screen; a
                 jumped-to row clears the full stack, shown or hidden (#740). -->
            <AlphaJumpRail
                v-if="donationSort === null"
                :available="availableLetters"
                class="sticky top-[calc(var(--header-offset)+var(--section-bar-offset,0px)+2rem)] hidden self-start transition-[top] duration-200 ease-out motion-reduce:transition-none sm:flex"
                @jump="jumpTo"
            />
        </div>

        <!-- Add member dialog (#192, #873) — tick one or more Members, set standing, assign roles. -->
        <Dialog v-if="canManage" v-model:open="addOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ trans('group.roster.add_title') }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitAdd">
                    <div class="grid gap-2">
                        <Label for="add-search">{{ trans('group.roster.add_search') }}</Label>
                        <MemberPickList v-model="addForm.member_ids" :candidates="meta.candidates" input-id="add-search" />
                        <p v-if="memberIdsError" class="text-destructive text-sm">{{ memberIdsError }}</p>
                    </div>

                    <div class="grid gap-2">
                        <Label for="add-standing">{{ trans('group.roster.field.standing') }}</Label>
                        <NativeSelect id="add-standing" v-model="addForm.status">
                            <option v-for="standing in SETTABLE_STANDINGS" :key="standing" :value="standing">
                                {{ trans(`group.standing.${standing}`) }}
                            </option>
                        </NativeSelect>
                    </div>

                    <fieldset v-if="meta.assignableRoles.length" class="grid gap-2">
                        <legend class="text-muted-foreground mb-2 text-sm font-medium">{{ trans('group.roster.field.roles') }}</legend>
                        <label
                            v-for="role in meta.assignableRoles"
                            :key="role"
                            class="flex items-center gap-2 text-sm pointer-coarse:min-h-11"
                            :class="{ 'opacity-50': rolesLocked }"
                        >
                            <Checkbox
                                :checked="addForm.roles.includes(role)"
                                :disabled="rolesLocked"
                                @update:checked="(on: boolean) => toggleIn(addForm.roles, role, on)"
                            />
                            {{ trans(`group.role.${role}`) }}
                        </label>
                        <p v-if="addForm.errors.roles" class="text-destructive text-sm">{{ addForm.errors.roles }}</p>
                    </fieldset>

                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="addForm.processing || addForm.member_ids.length === 0">{{
                            transChoice('group.roster.add_submit', addForm.member_ids.length, { count: String(addForm.member_ids.length) })
                        }}</Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="addForm.processing" @click="addOpen = false">
                            {{ trans('group.roster.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- A membership's Donations (#1212) — the list plus add, edit and delete. -->
        <DonationsDialog v-if="canViewDonations" :member="donationsMember" @close="donationsMembershipId = null" />
        <AddDonorDialog v-if="canAddDonor" v-model:open="addDonorOpen" :group-slug="groupSlug" :matches="donorMatches" />
        <EditDonorDialog v-if="canManage" v-model:member="editDonor" />

        <!-- Manage membership dialog (#192) — standing, leave window, roles. -->
        <Dialog v-if="canManage" v-model:open="editOpen">
            <DialogContent>
                <DialogHeader>
                    <!-- The Member's name, so an officer who steps away knows whose row this is. -->
                    <DialogTitle>{{
                        trans('group.roster.edit_title', { name: editMember ? `${editMember.first_name} ${editMember.last_name}` : '' })
                    }}</DialogTitle>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitManage">
                    <div class="grid gap-2">
                        <Label for="edit-standing">{{ trans('group.roster.field.standing') }}</Label>
                        <NativeSelect id="edit-standing" v-model="editForm.status">
                            <option v-for="standing in SETTABLE_STANDINGS" :key="standing" :value="standing">
                                {{ trans(`group.standing.${standing}`) }}
                            </option>
                        </NativeSelect>
                    </div>

                    <!-- The leave window belongs to On leave only; the end date is required (#892). -->
                    <template v-if="onLeave">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="edit-loa-start">{{ trans('group.roster.field.loa_start') }}</Label>
                                <Input id="edit-loa-start" v-model="editForm.loa_start" type="date" />
                            </div>
                            <div class="grid gap-2">
                                <Label for="edit-loa-end">{{ trans('group.roster.field.loa_end') }}</Label>
                                <Input id="edit-loa-end" v-model="editForm.loa_end" type="date" required />
                            </div>
                        </div>
                        <p v-if="editForm.errors.loa_end" class="text-destructive text-sm">{{ editForm.errors.loa_end }}</p>
                    </template>

                    <div class="grid gap-2">
                        <Label for="edit-position">{{ trans('group.roster.field.position') }}</Label>
                        <Input id="edit-position" v-model="editForm.position" maxlength="100" />
                        <p v-if="editForm.errors.position" class="text-destructive text-sm">{{ editForm.errors.position }}</p>
                    </div>

                    <fieldset v-if="meta.assignableRoles.length" class="grid gap-2">
                        <legend class="text-muted-foreground mb-2 text-sm font-medium">{{ trans('group.roster.field.roles') }}</legend>
                        <label v-for="role in meta.assignableRoles" :key="role" class="flex items-center gap-2 text-sm pointer-coarse:min-h-11">
                            <Checkbox
                                :checked="editForm.roles.includes(role)"
                                @update:checked="(on: boolean) => toggleIn(editForm.roles, role, on)"
                            />
                            {{ trans(`group.role.${role}`) }}
                        </label>
                    </fieldset>

                    <div class="flex gap-2">
                        <Button type="submit" size="sm" :disabled="editForm.processing">{{ trans('group.roster.save') }}</Button>
                        <Button type="button" variant="ghost" size="sm" :disabled="editForm.processing" @click="editMember = null">
                            {{ trans('group.roster.cancel') }}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
