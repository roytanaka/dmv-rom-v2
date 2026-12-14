<script setup lang="ts">
// Dashboard panel 3 (PRD #814, #1025): the 3 newest Posts the Member can read, newest first,
// All Members and their Groups mixed by date (DashboardController::recentPosts). Each entry
// opens its Post page; titles and Group names are content, never translated (ADR-0004).
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import TextLink from '@/components/TextLink.vue';
import PostByline from '@/news/PostByline.vue';
import { Link } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

export interface DashboardPost {
    id: number;
    title: string;
    // The Group's program-qualified label for a Group Post; null for an All Members Post.
    group: string | null;
    // ISO 8601 instant; PostByline formats it.
    created_at: string;
}

defineProps<{
    posts: DashboardPost[];
}>();
</script>

<template>
    <DashboardPanel :heading="trans('dashboard.news.heading')" :empty="trans('dashboard.news.empty')" :is-empty="posts.length === 0">
        <ul class="divide-y">
            <li v-for="post in posts" :key="post.id" class="flex flex-col gap-0.5 px-4 py-4 sm:px-6">
                <Link :href="route('news.show', { post: post.id })" class="text-rom-ink text-lg font-semibold break-words hover:underline">{{
                    post.title
                }}</Link>
                <PostByline class="text-muted-foreground text-sm" :group="post.group" :created-at="post.created_at" :edited-at="null" />
            </li>
        </ul>
        <template #footer>
            <TextLink :href="route('news')" class="text-sm font-semibold">{{ trans('dashboard.news.see_all') }}</TextLink>
        </template>
    </DashboardPanel>
</template>
