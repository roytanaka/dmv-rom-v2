<script setup lang="ts">
// News (ADR-0040, spec #980): the viewer's readable Posts — All Members Posts and Posts to their
// own Groups — newest first. Every authority decision is made server-side: the New post button
// shows when the server lists at least one postable Audience, and each Post carries `can`
// hints for Edit and Delete. Each Post renders as a PostCard; Edit reopens the composer sheet
// filled with the Post (#986). The feed is paged and filtered server-side (#984): the filter
// lives in the URL (`?audience=all_members` / `?group=<slug>`), each chip and the Older / Newer
// links are plain links the server builds.
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import PostCard from '@/news/PostCard.vue';
import PostComposerSheet from '@/news/PostComposerSheet.vue';
import type { FeedFilter, FeedFilterOption, FeedPaging, PostAudienceOption, PostCard as PostCardData } from '@/news/types';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    // Pinned Posts the viewer reads (#985): page one only, never among `posts`.
    pinned: PostCardData[];
    posts: PostCardData[];
    postableAudiences: PostAudienceOption[];
    filter: FeedFilter | null;
    filterOptions: FeedFilterOption[];
    paging: FeedPaging;
}>();

// Pins on top with no heading of their own; their cards carry the pin icon and tint.
const items = computed(() => [...props.pinned, ...props.posts]);

// `computed` so the label survives a full-page locale switch — the messages load
// async, so a `trans()` snapshot taken at setup would capture the raw key.
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: trans('news.title'), href: '#' }]);

// One composer sheet for New post and Edit: `editing` is the Post being edited, or null.
const composerOpen = ref(false);
const editing = ref<PostCardData | null>(null);
const composerAudienceKey = ref<string | null>(null);
// New post, optionally with an Audience picked (a filtered feed's empty state).
const openNew = (audienceKey: string | null = null) => {
    editing.value = null;
    composerAudienceKey.value = audienceKey;
    composerOpen.value = true;
};
const openEdit = (post: PostCardData) => {
    editing.value = post;
    composerOpen.value = true;
};

// Chips: Everything, All Members and the viewer's Groups with Posts. A Group opened by URL
// before it has Posts gets its own chip, so the active filter is always visible.
const chips = computed<FeedFilterOption[]>(() =>
    props.filter && !props.filterOptions.some((option) => option.key === props.filter?.key)
        ? [...props.filterOptions, props.filter]
        : props.filterOptions,
);
const activeKey = computed(() => props.filter?.key ?? null);
</script>

<template>
    <Head :title="trans('news.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6 p-4 sm:p-6">
            <div class="flex items-center justify-between gap-4">
                <h1 class="text-rom-ink text-lg font-semibold">{{ trans('news.title') }}</h1>
                <Button v-if="postableAudiences.length" type="button" @click="openNew()">{{ trans('news.new_post') }}</Button>
            </div>

            <PostComposerSheet v-model:open="composerOpen" :audiences="postableAudiences" :audience-key="composerAudienceKey" :post="editing" />

            <!-- Chips scroll sideways on a phone and wrap from sm up. -->
            <nav :aria-label="trans('news.filter.label')" class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:overflow-visible sm:px-0">
                <ul class="flex gap-2 sm:flex-wrap">
                    <li v-for="chip in chips" :key="chip.key ?? 'everything'" class="shrink-0">
                        <Link
                            :href="chip.href"
                            :aria-current="chip.key === activeKey ? 'page' : undefined"
                            class="focus-visible:ring-ring inline-flex min-h-11 items-center rounded-full border px-4 text-base whitespace-nowrap focus-visible:ring-2 focus-visible:outline-none"
                            :class="
                                chip.key === activeKey
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border hover:bg-muted text-rom-ink'
                            "
                        >
                            {{ chip.label }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <div v-if="!items.length" class="flex flex-col items-start gap-3">
                <p class="text-muted-foreground text-base">
                    {{ filter ? trans('news.filter.empty', { audience: filter.label }) : trans('news.empty') }}
                </p>
                <Button v-if="filter?.can_post" type="button" @click="openNew(filter.key)">{{ trans('news.new_post') }}</Button>
            </div>

            <ul v-else class="flex flex-col gap-4">
                <li v-for="post in items" :key="post.id" class="min-w-0">
                    <PostCard :post="post" @edit="openEdit">
                        <template #title>
                            <Link :href="route('news.show', { post: post.id })" class="hover:underline">{{ post.title }}</Link>
                        </template>
                    </PostCard>
                </li>
            </ul>

            <nav v-if="paging.newer || paging.older" :aria-label="trans('news.paging.label')" class="flex items-center justify-between gap-4">
                <Button v-if="paging.newer" variant="outline" as-child>
                    <Link :href="paging.newer">{{ trans('news.paging.newer') }}</Link>
                </Button>
                <span v-else />
                <Button v-if="paging.older" variant="outline" as-child>
                    <Link :href="paging.older">{{ trans('news.paging.older') }}</Link>
                </Button>
            </nav>
        </div>
    </AppLayout>
</template>
