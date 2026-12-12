<script setup lang="ts">
// News (ADR-0040, spec #980): the viewer's readable Posts — All Members Posts and Posts to their
// own Groups — newest first. Every authority decision is made server-side: the New post button
// shows when the server lists at least one postable Audience, and each Post carries `can`
// hints for Edit and Delete. The feed is paged and filtered server-side (#984): the filter
// lives in the URL (`?audience=all_members` / `?group=<slug>`), each chip and the Older / Newer
// links are plain links the server builds.
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import RichTextEditor from '@/emailing/RichTextEditor.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import PostComposerSheet from '@/news/PostComposerSheet.vue';
import type { FeedFilter, FeedFilterOption, FeedPaging, PostAudienceOption, PostCard } from '@/news/types';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    posts: PostCard[];
    postableAudiences: PostAudienceOption[];
    filter: FeedFilter | null;
    filterOptions: FeedFilterOption[];
    paging: FeedPaging;
}>();

// `computed` so the label survives a full-page locale switch — the messages load
// async, so a `trans()` snapshot taken at setup would capture the raw key.
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: trans('news.title'), href: '#' }]);

const locale = computed(() => usePage<SharedData>().props.locale);
const formatDate = (iso: string) => new Intl.DateTimeFormat(locale.value, { dateStyle: 'long' }).format(new Date(iso));

const composerOpen = ref(false);
const composerAudienceKey = ref<string | null>(null);
const openComposer = (audienceKey: string | null = null) => {
    composerAudienceKey.value = audienceKey;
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

// Inline edit — one Post at a time. A later ticket moves Edit into the side sheet.
const editingId = ref<number | null>(null);
const editForm = useForm({ title: '', body: '' });
const startEdit = (post: PostCard) => {
    editingId.value = post.id;
    editForm.title = post.title;
    editForm.body = post.body;
    editForm.clearErrors();
};
const submitEdit = () =>
    editForm.patch(route('posts.update', { post: editingId.value as number }), {
        preserveScroll: true,
        onSuccess: () => (editingId.value = null),
    });

const destroy = (post: PostCard) => {
    if (window.confirm(trans('news.confirm_delete'))) {
        router.delete(route('posts.destroy', { post: post.id }), { preserveScroll: true });
    }
};
</script>

<template>
    <Head :title="trans('news.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-6 p-4 sm:p-6">
            <div class="flex items-center justify-between gap-4">
                <h1 class="text-rom-ink text-lg font-semibold">{{ trans('news.title') }}</h1>
                <Button v-if="postableAudiences.length" type="button" @click="openComposer()">{{ trans('news.new_post') }}</Button>
            </div>

            <PostComposerSheet v-model:open="composerOpen" :audiences="postableAudiences" :audience-key="composerAudienceKey" />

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

            <div v-if="!posts.length" class="flex flex-col items-start gap-3">
                <p class="text-muted-foreground text-base">
                    {{ filter ? trans('news.filter.empty', { audience: filter.label }) : trans('news.empty') }}
                </p>
                <Button v-if="filter?.can_post" type="button" @click="openComposer(filter.key)">{{ trans('news.new_post') }}</Button>
            </div>

            <ul v-else class="flex flex-col gap-4">
                <li v-for="post in posts" :key="post.id" class="border-border min-w-0 rounded-lg border p-4">
                    <form v-if="editingId === post.id" class="flex flex-col gap-4" @submit.prevent="submitEdit">
                        <div class="grid gap-2">
                            <Label :for="`edit-title-${post.id}`">{{ trans('news.form.title') }}</Label>
                            <Input :id="`edit-title-${post.id}`" v-model="editForm.title" required />
                        </div>
                        <div class="grid gap-2">
                            <Label>{{ trans('news.form.body') }}</Label>
                            <RichTextEditor v-model="editForm.body" />
                        </div>
                        <div class="flex gap-2">
                            <Button type="submit" :disabled="editForm.processing">{{ trans('news.save') }}</Button>
                            <Button type="button" variant="ghost" @click="editingId = null">{{ trans('news.cancel') }}</Button>
                        </div>
                    </form>
                    <template v-else>
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                            <h2 class="text-rom-ink min-w-0 font-semibold break-words">{{ post.title }}</h2>
                            <div v-if="post.can.update || post.can.delete" class="flex shrink-0 flex-wrap gap-2">
                                <Button v-if="post.can.update" type="button" variant="ghost" size="sm" @click="startEdit(post)">
                                    {{ trans('news.edit') }}
                                </Button>
                                <Button v-if="post.can.delete" type="button" variant="ghost" size="sm" @click="destroy(post)">
                                    {{ trans('news.delete') }}
                                </Button>
                            </div>
                        </div>
                        <p class="text-muted-foreground mt-1 text-sm">
                            {{ post.author.name }}<template v-if="post.group"> · {{ post.group.name }}</template> · {{ formatDate(post.created_at)
                            }}<template v-if="post.edited_at"> ({{ trans('news.edited') }})</template>
                        </p>
                        <!-- Sanitised server-side against the Broadcast allowlist (HtmlSanitizer). -->
                        <div class="prose prose-sm text-rom-ink mt-3 max-w-none break-words" v-html="post.body" />
                    </template>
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
