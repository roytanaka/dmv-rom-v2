<script setup lang="ts">
// The Objects tab (#1059, ADR-0039 §3) — the Group's Available and Unavailable Objects, A to Z as
// the server sends them, with one search box over the names (./objects/objectsSearch.ts). An
// Unavailable Object carries a badge. Object names are content, shown as authored (ADR-0004).
//
// Laid out as option C's "list and detail": the list is the left column, and the selected
// Object's detail (#1060) takes the space on the right. Below lg the two stack.
import MatchHighlight from '@/components/MatchHighlight.vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { searchObjects } from '@/objects/objectsSearch';
import type { ObjectsTab } from '@/types';
import { PhMagnifyingGlass } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    objects: ObjectsTab;
}>();

const search = ref('');
const shown = computed(() => searchObjects(props.objects.list, search.value));
</script>

<template>
    <div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:gap-10">
        <div class="flex w-full flex-col gap-3 lg:max-w-sm lg:shrink-0">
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
                    <li v-for="object in shown" :key="object.id" class="flex min-h-13 items-center justify-between gap-2 px-4 py-3 text-base">
                        <span><MatchHighlight :text="object.name" :query="search" /></span>
                        <Badge v-if="object.status === 'unavailable'" variant="outline" class="shrink-0">
                            {{ trans('group.objects_page.unavailable') }}
                        </Badge>
                    </li>
                </ul>
            </template>
        </div>
    </div>
</template>
