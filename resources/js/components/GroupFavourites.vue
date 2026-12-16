<script setup lang="ts">
// The Objects tab's Favourites view (#1062, ADR-0039 §3, §8), ported from legacy GI's Favourites
// page: every Favourite in the Group in one table, sorted by Object as the server sends it. A
// Member likes a row once (no unlike); their own row has no Like, and carries Change and Remove.
// A Scheduler or Chair sees Remove on every row. The server re-checks every write (FavouritePolicy),
// and the page reloads with the fresh list, so no local list state is kept. Object names and
// notes are content, shown as authored (ADR-0004).
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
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
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { objectHref } from '@/objects/objectsView';
import type { FavouriteRow, ObjectsFavourites, ObjectsTabObject } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    favourites: ObjectsFavourites;
    // The listed Objects (Available and Unavailable), for Add Your Favourite.
    objects: ObjectsTabObject[];
    groupSlug: string;
}>();

const page = usePage();

// One Favourite per Member per Object: the picker leaves out the Objects the viewer already has one on.
const pickable = computed(() => {
    const mine = new Set(props.favourites.list.filter((row) => row.mine).map((row) => row.objectId));
    return props.objects.filter((object) => !mine.has(object.id));
});

// One dialog adds a Favourite or changes the viewer's own note. A change keeps the Object.
const editing = ref<FavouriteRow | null>(null);
const dialogOpen = ref(false);
const form = useForm<{ object_id: number | null; why: string }>({ object_id: null, why: '' });

const openAdd = () => {
    form.clearErrors();
    form.object_id = null;
    form.why = '';
    editing.value = null;
    dialogOpen.value = true;
};

const openChange = (row: FavouriteRow) => {
    form.clearErrors();
    form.object_id = row.objectId;
    form.why = row.why;
    editing.value = row;
    dialogOpen.value = true;
};

const save = () => {
    const options = { preserveScroll: true, onSuccess: () => (dialogOpen.value = false) };
    if (editing.value) {
        form.transform((data) => ({ why: data.why })).patch(route('favourites.update', { favourite: editing.value.id }), options);
    } else {
        form.transform((data) => data).post(route('groups.favourites.store', { group: props.groupSlug }), options);
    }
};

// A refused like (already liked) shows under the table.
const rowError = ref<string | undefined>(undefined);
const like = (row: FavouriteRow) => {
    rowError.value = undefined;
    router.post(
        route('favourites.like', { favourite: row.id }),
        {},
        { preserveScroll: true, onError: (errors) => (rowError.value = errors.favourite) },
    );
};

// Remove, behind a confirm. The open state is separate from the target: AlertDialogAction closes
// the dialog before its click handler runs, so `removing` must outlive the close.
const removing = ref<FavouriteRow | null>(null);
const removeOpen = ref(false);
const askRemove = (row: FavouriteRow) => {
    removing.value = row;
    removeOpen.value = true;
};
const confirmRemove = () => {
    if (!removing.value) {
        return;
    }
    router.delete(route('favourites.destroy', { favourite: removing.value.id }), {
        preserveScroll: true,
        onFinish: () => (removeOpen.value = false),
    });
};
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <p class="text-muted-foreground max-w-2xl text-base">{{ trans('group.favourites.intro') }}</p>
            <Button v-if="pickable.length > 0" type="button" @click="openAdd">{{ trans('group.favourites.add') }}</Button>
        </div>

        <p v-if="favourites.list.length === 0" class="text-muted-foreground py-12 text-center text-base">{{ trans('group.favourites.empty') }}</p>

        <Table v-else class="min-w-[48rem] text-base">
            <TableHeader>
                <TableRow>
                    <TableHead class="w-56">{{ trans('group.favourites.object') }}</TableHead>
                    <TableHead>{{ trans('group.favourites.why') }}</TableHead>
                    <TableHead class="w-48">{{ trans('group.favourites.posted_by') }}</TableHead>
                    <TableHead class="w-40">{{ trans('group.favourites.likes') }}</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow v-for="row in favourites.list" :key="row.id">
                    <TableCell class="align-top font-semibold whitespace-normal">
                        <TextLink :href="objectHref(page.url, row.objectId)">{{ row.object }}</TextLink>
                    </TableCell>
                    <TableCell class="align-top whitespace-normal">
                        <p class="leading-relaxed">{{ row.why }}</p>
                        <div v-if="row.mine || row.canRemove" class="mt-2 flex flex-wrap gap-2">
                            <Button v-if="row.mine" type="button" variant="outline" size="sm" @click="openChange(row)">
                                {{ trans('group.favourites.change') }}
                            </Button>
                            <Button v-if="row.canRemove" type="button" variant="outline" size="sm" @click="askRemove(row)">
                                {{ trans('group.favourites.remove') }}
                            </Button>
                        </div>
                    </TableCell>
                    <TableCell class="text-muted-foreground align-top whitespace-normal">{{ row.poster }}</TableCell>
                    <TableCell class="align-top">
                        <Button
                            v-if="!row.liked"
                            type="button"
                            variant="outline"
                            size="sm"
                            :aria-label="trans('group.favourites.like_label', { object: row.object, poster: row.poster })"
                            @click="like(row)"
                        >
                            {{ trans('group.favourites.like', { count: String(row.likes) }) }}
                        </Button>
                        <span v-else class="text-muted-foreground">{{
                            transChoice('group.favourites.like_count', row.likes, { count: String(row.likes) })
                        }}</span>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
        <InputError :message="rowError" />
    </div>

    <Dialog :open="dialogOpen" @update:open="(open: boolean) => (dialogOpen = open)">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ editing ? trans('group.favourites.change_title') : trans('group.favourites.add_title') }}</DialogTitle>
            </DialogHeader>
            <form class="flex flex-col gap-4" @submit.prevent="save">
                <div v-if="!editing" class="flex flex-col gap-1.5">
                    <Label for="favourite-object">{{ trans('group.favourites.object') }}</Label>
                    <NativeSelect id="favourite-object" v-model="form.object_id">
                        <option :value="null" disabled>{{ trans('group.favourites.object_placeholder') }}</option>
                        <option v-for="object in pickable" :key="object.id" :value="object.id">{{ object.name }}</option>
                    </NativeSelect>
                    <InputError :message="form.errors.object_id" />
                </div>
                <div class="flex flex-col gap-1.5">
                    <Label for="favourite-why">{{ trans('group.favourites.why') }}</Label>
                    <Textarea id="favourite-why" v-model="form.why" maxlength="255" rows="4" />
                    <InputError :message="form.errors.why" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="ghost" @click="dialogOpen = false">{{ trans('group.favourites.cancel') }}</Button>
                    <Button type="submit" :disabled="form.processing">{{ trans('group.favourites.save') }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <AlertDialog v-model:open="removeOpen">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle>{{ trans('group.favourites.remove_title') }}</AlertDialogTitle>
                <AlertDialogDescription>{{ trans('group.favourites.remove_body', { object: removing?.object ?? '' }) }}</AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel>{{ trans('group.favourites.cancel') }}</AlertDialogCancel>
                <AlertDialogAction class="bg-destructive text-destructive-foreground hover:bg-destructive/80" @click.prevent="confirmRemove">
                    {{ trans('group.favourites.remove') }}
                </AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
