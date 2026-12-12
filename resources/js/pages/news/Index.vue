<script setup lang="ts">
// News (ADR-0040, spec #980): the viewer's readable Posts — All Members Posts and Posts to their
// own Groups — newest first. Every authority decision is made server-side: the New post button
// shows when the server lists at least one postable Audience, and each Post carries `can`
// hints for Edit and Delete. Each Post renders as a PostCard; Edit reopens the composer sheet
// filled with the Post (#986). The filter and paging are later tickets.
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import PostCard from '@/news/PostCard.vue';
import PostComposerSheet from '@/news/PostComposerSheet.vue';
import type { PostAudienceOption, PostCard as PostCardData } from '@/news/types';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

defineProps<{
    posts: PostCardData[];
    postableAudiences: PostAudienceOption[];
}>();

// `computed` so the label survives a full-page locale switch — the messages load
// async, so a `trans()` snapshot taken at setup would capture the raw key.
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: trans('news.title'), href: '#' }]);

// One composer sheet for New post and Edit: `editing` is the Post being edited, or null.
const composerOpen = ref(false);
const editing = ref<PostCardData | null>(null);
const openNew = () => {
    editing.value = null;
    composerOpen.value = true;
};
const openEdit = (post: PostCardData) => {
    editing.value = post;
    composerOpen.value = true;
};
</script>

<template>
    <Head :title="trans('news.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6 p-4 sm:p-6">
            <div class="flex items-center justify-between gap-4">
                <h1 class="text-rom-ink text-lg font-semibold">{{ trans('news.title') }}</h1>
                <Button v-if="postableAudiences.length" type="button" @click="openNew">{{ trans('news.new_post') }}</Button>
            </div>

            <PostComposerSheet v-model:open="composerOpen" :audiences="postableAudiences" :post="editing" />

            <p v-if="!posts.length" class="text-muted-foreground text-sm">{{ trans('news.empty') }}</p>

            <ul v-else class="flex flex-col gap-4">
                <li v-for="post in posts" :key="post.id" class="min-w-0">
                    <PostCard :post="post" @edit="openEdit">
                        <template #title>
                            <Link :href="route('news.show', { post: post.id })" class="hover:underline">{{ post.title }}</Link>
                        </template>
                    </PostCard>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
