<script setup lang="ts">
// The selected Object's detail on the Objects tab (#1060, ADR-0039 §3): name, status, comment, its
// information-package Folder, the two figures and Coming up. Names, comments and kind names are
// content, shown as authored (ADR-0004). Instants arrive in UTC and are formatted in the org
// timezone, never the browser's.
//
// A manager (#1061) gets the actions beside the heading: Rename, Edit comment, Mark Unavailable /
// Make Available and Archive, or Restore on an Archived Object, and Change folder in the
// information-package box. Before Mark Unavailable or Archive the page asks the server how many
// future Sign-ups carry the Object, and warns when there are any; those Sign-ups keep it. There is
// no Delete. The server re-checks every write.
import ObjectEditDialog, { type ObjectEdit } from '@/components/ObjectEditDialog.vue';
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
import { Button } from '@/components/ui/button';
import type { ObjectDetail, ObjectStatus, SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { PhFolder } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { ref } from 'vue';

const props = defineProps<{
    object: ObjectDetail;
    // Whether the viewer manages the Objects (UI hint only), and the Group's Folders for Change folder.
    manage: boolean;
    folders: { id: number; path: string }[] | null;
}>();

const page = usePage<SharedData>();

// The Objects tab moves focus here after a selection when the detail sits below the list.
const heading = ref<HTMLHeadingElement | null>(null);
defineExpose({ focusHeading: () => heading.value?.focus({ preventScroll: true }) });

// Rename, Edit comment and Change folder share one dialog, opened on the field being edited.
const editing = ref<ObjectEdit>('name');
const editOpen = ref(false);
const openEdit = (edit: ObjectEdit) => {
    editing.value = edit;
    editOpen.value = true;
};

const setStatus = (status: ObjectStatus) => router.patch(route('objects.update', { object: props.object.id }), { status }, { preserveScroll: true });

// The status change waiting on the officer's confirm, and the future Sign-ups that carry the Object.
const pending = ref<{ status: 'unavailable' | 'archived'; upcoming: number } | null>(null);
const confirmOpen = ref(false);
const checking = ref(false);

// Mark Unavailable or Archive: ask the server for the count first, and confirm only when future
// Sign-ups carry the Object. The change is allowed either way (ADR-0039 §3a).
const takeOut = async (status: 'unavailable' | 'archived') => {
    checking.value = true;
    const response = await fetch(route('objects.upcoming', { object: props.object.id }), { headers: { Accept: 'application/json' } }).catch(
        () => null,
    );
    checking.value = false;
    const upcoming = response?.ok ? ((await response.json()) as { count: number }).count : 0;

    if (upcoming === 0) {
        setStatus(status);
        return;
    }

    pending.value = { status, upcoming };
    confirmOpen.value = true;
};

const confirmTakeOut = () => {
    if (pending.value === null) return;
    setStatus(pending.value.status);
    confirmOpen.value = false;
};

const lastUsed = (iso: string) =>
    new Intl.DateTimeFormat(page.props.locale, { dateStyle: 'medium', timeZone: page.props.timezone }).format(new Date(iso));

const when = (iso: string) =>
    new Intl.DateTimeFormat(page.props.locale, {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: page.props.timezone,
    }).format(new Date(iso));
</script>

<template>
    <section class="flex flex-col gap-8" :aria-labelledby="`object-${object.id}-name`">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-col gap-2">
                <h3 :id="`object-${object.id}-name`" ref="heading" tabindex="-1" class="text-3xl font-semibold tracking-tight outline-none">
                    {{ object.name }}
                </h3>
                <p class="text-muted-foreground text-lg">{{ trans(`group.objects_page.status_line.${object.status}`) }}</p>
                <p v-if="object.comment" class="text-base whitespace-pre-line">{{ object.comment }}</p>
            </div>
            <div v-if="manage" class="flex flex-wrap gap-3">
                <template v-if="object.status !== 'archived'">
                    <Button variant="outline" @click="openEdit('name')">{{ trans('group.objects_page.actions.rename') }}</Button>
                    <Button variant="outline" @click="openEdit('comment')">{{ trans('group.objects_page.actions.edit_comment') }}</Button>
                    <Button v-if="object.status === 'available'" variant="outline" :disabled="checking" @click="takeOut('unavailable')">
                        {{ trans('group.objects_page.actions.mark_unavailable') }}
                    </Button>
                    <Button v-else variant="outline" @click="setStatus('available')">{{ trans('group.objects_page.actions.make_available') }}</Button>
                    <Button variant="outline" :disabled="checking" @click="takeOut('archived')">{{
                        trans('group.objects_page.actions.archive')
                    }}</Button>
                </template>
                <Button v-else variant="outline" @click="setStatus('available')">{{ trans('group.objects_page.actions.restore') }}</Button>
            </div>
        </div>

        <div class="grid gap-6 2xl:grid-cols-2">
            <div v-if="object.folder || (manage && object.status !== 'archived')" class="bg-muted flex flex-col gap-2 p-5">
                <h4 class="text-sm font-bold tracking-wide uppercase">{{ trans('group.objects_page.folder') }}</h4>
                <span v-if="!object.folder" class="text-muted-foreground inline-flex min-h-11 items-center text-lg">
                    {{ trans('group.objects_page.actions.no_folder') }}
                </span>
                <Link
                    v-else-if="object.folder.href"
                    :href="object.folder.href"
                    class="text-rom-slate decoration-rom-slate/40 hover:text-rom-slate-700 inline-flex min-h-11 items-center gap-2 self-start text-lg underline underline-offset-4 hover:decoration-current"
                >
                    <PhFolder class="size-5 shrink-0" aria-hidden="true" />
                    {{ object.folder.name }}
                </Link>
                <span v-else class="inline-flex min-h-11 items-center gap-2 text-lg">
                    <PhFolder class="size-5 shrink-0" aria-hidden="true" />
                    {{ object.folder.name }}
                </span>
                <button
                    v-if="manage && object.status !== 'archived'"
                    type="button"
                    class="min-h-11 self-start text-base underline underline-offset-4"
                    @click="openEdit('folder')"
                >
                    {{ trans('group.objects_page.actions.change_folder') }}
                </button>
            </div>

            <div class="grid grid-cols-2 gap-4" :class="{ '2xl:col-span-2': !object.folder && !(manage && object.status !== 'archived') }">
                <div class="bg-muted flex flex-col gap-2 p-5">
                    <h4 class="text-sm font-bold tracking-wide uppercase">{{ trans('group.objects_page.past_year') }}</h4>
                    <p class="text-2xl font-bold">{{ transChoice('group.objects_page.uses', object.pastYear) }}</p>
                </div>
                <div class="bg-muted flex flex-col gap-2 p-5">
                    <h4 class="text-sm font-bold tracking-wide uppercase">{{ trans('group.objects_page.last_used') }}</h4>
                    <p class="text-2xl font-bold">{{ object.lastUsed ? lastUsed(object.lastUsed) : trans('group.objects_page.never_used') }}</p>
                </div>
            </div>
        </div>

        <div v-if="object.comingUp !== null" class="flex flex-col gap-3">
            <h4 class="text-xl font-semibold">{{ trans('group.objects_page.coming_up') }}</h4>
            <p v-if="object.comingUp.length === 0" class="text-muted-foreground text-base">{{ trans('group.objects_page.nothing_coming_up') }}</p>
            <ul v-else class="border-foreground border-t-2">
                <li
                    v-for="signUp in object.comingUp"
                    :key="signUp.id"
                    class="border-border flex flex-col gap-1 border-b py-3 text-base sm:flex-row sm:gap-6"
                >
                    <span class="font-bold sm:w-60 sm:shrink-0">{{ when(signUp.startsAt) }}</span>
                    <span>{{ signUp.kind ? `${signUp.member} · ${signUp.kind}` : signUp.member }}</span>
                </li>
            </ul>
        </div>

        <ObjectEditDialog v-if="manage" v-model:open="editOpen" :object="object" :edit="editing" :folders="folders ?? []" />

        <AlertDialog v-model:open="confirmOpen">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {{
                            trans(
                                pending?.status === 'archived'
                                    ? 'group.objects_page.actions.confirm_archive'
                                    : 'group.objects_page.actions.confirm_unavailable',
                                {
                                    name: object.name,
                                },
                            )
                        }}
                    </AlertDialogTitle>
                    <AlertDialogDescription>{{ transChoice('group.objects_page.actions.upcoming', pending?.upcoming ?? 0) }}</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{{ trans('group.objects_page.actions.cancel') }}</AlertDialogCancel>
                    <AlertDialogAction @click.prevent="confirmTakeOut">
                        {{
                            trans(
                                pending?.status === 'archived' ? 'group.objects_page.actions.archive' : 'group.objects_page.actions.mark_unavailable',
                            )
                        }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </section>
</template>
