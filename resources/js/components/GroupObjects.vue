<script setup lang="ts">
// The Objects tab (#1059, ADR-0039 §3) — the Group's Available and Unavailable Objects, A to Z as
// the server sends them, with one search box over the names (./objects/objectsSearch.ts). An
// Unavailable Object carries a badge. Object names are content, shown as authored (ADR-0004).
//
// Laid out as option C's "list and detail": the list is the left column, and the selected
// Object's detail (#1060) takes the space on the right. The selection lives in the address
// (`?object=<id>`), so Back, refresh and shared links keep it. From lg the list and the detail sit
// side by side; from md to lg the list stacks above the detail; on a phone (below md) they are two
// screens: selecting shows the detail alone, with a Back link to the list.
//
// The header row carries the Objects | Favourites switch (the `header` slot) and, for a manager
// (#1061), Add Object. A manager also gets a closed Archived (n) line under the list whose Objects
// open in the detail, where they can be restored. Members see neither.
//
// From md to lg the detail sits below the list, so a selection (which preserves scroll) would leave
// it off screen: after one, the page scrolls the detail into view and moves focus to its heading.
import GroupObjectDetail from '@/components/GroupObjectDetail.vue';
import MatchHighlight from '@/components/MatchHighlight.vue';
import ObjectAddDialog from '@/components/ObjectAddDialog.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { searchObjects } from '@/objects/objectsSearch';
import type { ObjectsTab } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { PhArrowLeft, PhCaretRight, PhMagnifyingGlass, PhPlus } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps<{
    objects: ObjectsTab;
    groupSlug: string;
}>();

const page = usePage();
const search = ref('');
const shown = computed(() => searchObjects(props.objects.list, search.value));

// The tab's own address, without a selection; a row adds `?object=<id>`.
const listHref = computed(() => page.url.split('?')[0]);
const objectHref = (id: number) => `${listHref.value}?object=${id}`;

const addOpen = ref(false);

const detailPane = ref<HTMLElement | null>(null);
const detail = ref<InstanceType<typeof GroupObjectDetail> | null>(null);

// Only on a new selection, not on first load or after an edit to the same Object.
watch(
    () => props.objects.selected?.id,
    async (id) => {
        if (id === undefined || !window.matchMedia('(min-width: 48rem) and (not (min-width: 64rem))').matches) return;
        await nextTick();
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        detailPane.value?.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
        detail.value?.focusHeading();
    },
);
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <slot name="header" />
        <template v-if="objects.can.manage">
            <Button @click="addOpen = true">
                <PhPlus class="size-5" aria-hidden="true" />
                {{ trans('group.objects_page.add.open') }}
            </Button>
            <ObjectAddDialog
                v-model:open="addOpen"
                :group-slug="groupSlug"
                :folders="objects.folders ?? []"
                :archived="objects.archived ?? []"
                :object-href="objectHref"
            />
        </template>
    </div>

    <div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:gap-10">
        <div class="w-full flex-col gap-3 md:flex lg:max-w-sm lg:shrink-0" :class="objects.selected ? 'hidden' : 'flex'">
            <p v-if="objects.list.length === 0" class="text-muted-foreground py-12 text-center text-base">{{ trans('group.objects_page.empty') }}</p>

            <template v-else>
                <div class="flex flex-col gap-2">
                    <div class="relative">
                        <PhMagnifyingGlass class="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" aria-hidden="true" />
                        <Input
                            v-model="search"
                            type="search"
                            class="pl-9"
                            :placeholder="trans('group.objects_page.search_label')"
                            :aria-label="trans('group.objects_page.search_label')"
                        />
                    </div>
                    <p class="text-muted-foreground text-sm" aria-live="polite">
                        {{
                            shown.length === 0
                                ? trans('group.objects_page.no_match')
                                : transChoice('group.objects_page.shown', objects.list.length, {
                                      shown: String(shown.length),
                                      total: String(objects.list.length),
                                  })
                        }}
                    </p>
                </div>

                <ul class="divide-border border-border bg-card divide-y border shadow-xs">
                    <li v-for="object in shown" :key="object.id">
                        <Link
                            :href="objectHref(object.id)"
                            preserve-state
                            preserve-scroll
                            :aria-current="objects.selected?.id === object.id ? 'true' : undefined"
                            class="focus-visible:ring-ring flex min-h-13 items-center justify-between gap-2 px-4 py-3 text-base focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset"
                            :class="
                                objects.selected?.id === object.id
                                    ? 'bg-foreground text-background [&_mark]:text-foreground font-bold'
                                    : 'hover:bg-muted'
                            "
                        >
                            <span><MatchHighlight :text="object.name" :query="search" /></span>
                            <Badge v-if="object.status === 'unavailable'" variant="outline" class="bg-background text-foreground shrink-0">
                                {{ trans('group.objects_page.unavailable') }}
                            </Badge>
                        </Link>
                    </li>
                </ul>
            </template>

            <details v-if="objects.archived && objects.archived.length > 0" class="group pt-2" :open="objects.selected?.status === 'archived'">
                <summary
                    class="text-muted-foreground focus-visible:ring-ring flex min-h-11 cursor-pointer list-none items-center gap-2 text-base focus-visible:ring-2 focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                >
                    <PhCaretRight class="size-4 shrink-0 transition-transform group-open:rotate-90" aria-hidden="true" />
                    {{ trans('group.objects_page.archived', { count: String(objects.archived.length) }) }}
                </summary>
                <ul class="divide-border border-border bg-card divide-y border">
                    <li v-for="object in objects.archived" :key="object.id">
                        <Link
                            :href="objectHref(object.id)"
                            preserve-state
                            preserve-scroll
                            :aria-current="objects.selected?.id === object.id ? 'true' : undefined"
                            class="focus-visible:ring-ring flex min-h-13 items-center px-4 py-3 text-base focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset"
                            :class="
                                objects.selected?.id === object.id
                                    ? 'bg-foreground text-background font-bold'
                                    : 'text-muted-foreground hover:bg-muted'
                            "
                        >
                            {{ object.name }}
                        </Link>
                    </li>
                </ul>
            </details>
        </div>

        <div
            ref="detailPane"
            class="min-w-0 flex-1 scroll-mt-[calc(var(--header-height)+var(--section-bar-height,0px)+2rem)] flex-col gap-4"
            :class="objects.selected ? 'flex' : 'hidden lg:flex'"
        >
            <template v-if="objects.selected">
                <Link
                    :href="listHref"
                    preserve-state
                    class="text-primary inline-flex min-h-11 items-center gap-2 self-start text-base underline-offset-4 hover:underline md:hidden"
                >
                    <PhArrowLeft class="size-4" aria-hidden="true" />
                    {{ trans('group.objects_page.back') }}
                </Link>
                <GroupObjectDetail
                    ref="detail"
                    :key="objects.selected.id"
                    :object="objects.selected"
                    :manage="objects.can.manage"
                    :folders="objects.folders"
                />
            </template>
            <p v-else-if="objects.list.length > 0" class="text-muted-foreground py-12 text-center text-base">
                {{ trans('group.objects_page.select_prompt') }}
            </p>
        </div>
    </div>
</template>
