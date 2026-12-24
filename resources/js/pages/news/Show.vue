<script setup lang="ts">
// One Post's page (ADR-0040, spec #980, #982): the Post in full — author, the Group label for a
// Group Post, the date with "edited" when edited, title and body. Opened from its title in the
// feed, and the link the email copy and a Group's Overview point at. The server applies the
// feed's read rules before rendering (PostPolicy::view).
import SavedHtml from '@/components/SavedHtml.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PostByline from '@/news/PostByline.vue';
import type { PostCard } from '@/news/types';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = defineProps<{
    post: PostCard;
}>();

const page = usePage<SharedData>();

// `computed` so the label survives a full-page locale switch — the messages load async.
const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: trans('news.title'), href: route('news') },
    { title: props.post.title, href: page.url },
]);
</script>

<template>
    <Head :title="post.title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <article class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-3 p-4 sm:p-6">
            <h1 class="text-rom-ink text-lg font-semibold break-words">{{ post.title }}</h1>
            <PostByline
                class="text-muted-foreground text-sm"
                :author="post.author.name"
                :group="post.group?.label"
                :created-at="post.created_at"
                :edited-at="post.edited_at"
            />
            <!-- Sanitised server-side against the Broadcast allowlist (HtmlSanitizer). -->
            <SavedHtml class="prose prose-sm text-rom-ink max-w-none break-words" :html="post.body" />
        </article>
    </AppLayout>
</template>
