<script setup lang="ts">
// The Objects tab's Objects | Favourites switch (#1062, ADR-0039 §3). Two links, not local state:
// the view lives in the address (`?view=favourites`) so Back, refresh and a shared link all work.
import { favouritesViewHref, objectsViewHref } from '@/objects/objectsView';
import { Link, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = defineProps<{
    view: 'objects' | 'favourites';
    favouriteCount: number;
}>();

const page = usePage();
const options = computed(() => [
    { view: 'objects' as const, label: trans('group.favourites.objects'), href: objectsViewHref(page.url) },
    {
        view: 'favourites' as const,
        label: trans('group.favourites.favourites', { count: String(props.favouriteCount) }),
        href: favouritesViewHref(page.url),
    },
]);
</script>

<template>
    <nav :aria-label="trans('group.favourites.switch_label')" class="border-foreground flex self-start border">
        <Link
            v-for="option in options"
            :key="option.view"
            :href="option.href"
            preserve-scroll
            :aria-current="option.view === view ? 'page' : undefined"
            class="focus-visible:ring-ring border-foreground flex min-h-11 items-center px-5 text-base transition-colors not-first:border-l focus-visible:ring-2 focus-visible:outline-none"
            :class="option.view === view ? 'bg-foreground text-background' : 'bg-background text-foreground hover:bg-accent'"
        >
            {{ option.label }}
        </Link>
    </nav>
</template>
