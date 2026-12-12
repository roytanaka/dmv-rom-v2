<script setup lang="ts">
// One Post as a card (ADR-0040, spec #980, #986): the author's photo and name, a Group badge
// for a Group Post, the date with "edited", the title and the body. A long body is clamped to
// about six lines with an in-place Read more, so the reader keeps their place in the feed.
// Edit and Delete sit in a "more" menu, each shown only with its `can` hint (the PostPolicy
// enforces every write). Edit is raised to the page, which opens the composer side sheet;
// Delete confirms in the app's own dialog. Reused by the News feed, the Post page, the pinned
// list and a Group's Overview.
//
// A Pinned Post (#985) shows a pin icon and a light tint, no heading. Pin / Unpin sits in the
// same menu, shown with the `can.pin` hint; pinning replaces the Audience's previous pin.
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
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import type { PostCard } from '@/news/types';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/vue3';
import { PhDotsThreeVertical, PhPencilSimple, PhPushPin, PhPushPinSlash, PhTrash } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{ post: PostCard }>();

const emit = defineEmits<{ (e: 'edit', post: PostCard): void }>();

const locale = computed(() => usePage<SharedData>().props.locale);
const date = computed(() => new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(props.post.created_at)));

// Two-initial fallback when the author has no photo (or it fails to load).
const initials = computed(() => {
    const words = props.post.author.name.trim().split(/\s+/);
    return `${words[0]?.charAt(0) ?? ''}${words.length > 1 ? words[words.length - 1].charAt(0) : ''}`.toUpperCase();
});

const hasActions = computed(() => props.post.can.update || props.post.can.delete || props.post.can.pin);

// --- Read more ------------------------------------------------------------------------
// The body is clamped by CSS; Read more shows only when the clamp actually hides something.
// A ResizeObserver re-measures as the card's width changes (rotation, sidebar, font load).

const body = ref<HTMLElement | null>(null);
const expanded = ref(false);
const clamped = ref(false);
let observer: ResizeObserver | null = null;

function measure(): void {
    if (body.value && !expanded.value) {
        clamped.value = body.value.scrollHeight > body.value.clientHeight + 1;
    }
}

onMounted(() => {
    measure();
    if (body.value && typeof ResizeObserver !== 'undefined') {
        observer = new ResizeObserver(measure);
        observer.observe(body.value);
    }
});

onBeforeUnmount(() => observer?.disconnect());

// --- Pin ------------------------------------------------------------------------------

function togglePin(): void {
    router.patch(route('posts.pin', { post: props.post.id }), { pinned: !props.post.pinned }, { preserveScroll: true });
}

// --- Delete ---------------------------------------------------------------------------

const deleting = ref(false);
const deleteBusy = ref(false);

function confirmDelete(): void {
    router.delete(route('posts.destroy', { post: props.post.id }), {
        preserveScroll: true,
        onStart: () => (deleteBusy.value = true),
        onFinish: () => {
            deleteBusy.value = false;
            deleting.value = false;
        },
    });
}
</script>

<template>
    <article class="border-border min-w-0 rounded-lg border p-4" :class="{ 'bg-muted/60': post.pinned }">
        <header class="flex min-w-0 items-start gap-3">
            <Avatar size="sm">
                <AvatarImage v-if="post.author.photo" :src="post.author.photo" :alt="post.author.name" />
                <AvatarFallback>{{ initials }}</AvatarFallback>
            </Avatar>

            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <p class="text-rom-ink flex min-w-0 items-center gap-1.5 text-sm font-semibold">
                    <span class="truncate">{{ post.author.name }}</span>
                    <PhPushPin
                        v-if="post.pinned"
                        class="text-muted-foreground size-4 shrink-0"
                        weight="fill"
                        role="img"
                        :aria-label="trans('news.pin.pinned')"
                    />
                </p>
                <div class="text-muted-foreground flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                    <Badge v-if="post.group" variant="secondary" class="max-w-full min-w-0">
                        <span class="truncate">{{ post.group.name }}</span>
                    </Badge>
                    <span>
                        <time :datetime="post.created_at">{{ date }}</time>
                        <template v-if="post.edited_at"> · {{ trans('news.edited') }}</template>
                    </span>
                </div>
            </div>

            <DropdownMenu v-if="hasActions">
                <DropdownMenuTrigger as-child>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="-mt-1 -mr-2 h-8 w-8 shrink-0"
                        :aria-label="trans('news.more_actions', { title: post.title })"
                    >
                        <PhDotsThreeVertical class="size-4" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem v-if="post.can.update" class="gap-2" @select="emit('edit', post)">
                        <PhPencilSimple class="size-4" />
                        {{ trans('news.edit') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem v-if="post.can.pin" class="gap-2" @select="togglePin">
                        <component :is="post.pinned ? PhPushPinSlash : PhPushPin" class="size-4" />
                        {{ post.pinned ? trans('news.pin.unpin') : trans('news.pin.pin') }}
                    </DropdownMenuItem>
                    <DropdownMenuItem v-if="post.can.delete" class="text-destructive gap-2" @select="deleting = true">
                        <PhTrash class="size-4" />
                        {{ trans('news.delete') }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </header>

        <h2 class="text-rom-ink mt-3 font-semibold [overflow-wrap:anywhere]">
            <slot name="title">{{ post.title }}</slot>
        </h2>

        <!-- Sanitised server-side against the Broadcast allowlist (HtmlSanitizer). Long words and
             URLs wrap, and wide images or tables stay inside the card on a phone. -->
        <div
            :id="`post-${post.id}-body`"
            ref="body"
            class="prose prose-sm text-rom-ink mt-2 max-w-none [overflow-wrap:anywhere] [&_img]:h-auto [&_img]:max-w-full [&_pre]:overflow-x-auto [&_table]:block [&_table]:overflow-x-auto"
            :class="{ 'line-clamp-6': !expanded }"
            v-html="post.body"
        />
        <Button
            v-if="clamped || expanded"
            type="button"
            variant="link"
            size="sm"
            class="mt-1 h-auto px-0"
            :aria-expanded="expanded"
            :aria-controls="`post-${post.id}-body`"
            @click="expanded = !expanded"
        >
            {{ expanded ? trans('news.show_less') : trans('news.read_more') }}
        </Button>

        <AlertDialog v-model:open="deleting">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{{ trans('news.confirm_delete') }}</AlertDialogTitle>
                    <AlertDialogDescription class="[overflow-wrap:anywhere]">
                        {{ trans('news.confirm_delete_body', { title: post.title }) }}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel :disabled="deleteBusy">{{ trans('news.cancel') }}</AlertDialogCancel>
                    <AlertDialogAction
                        class="bg-destructive text-destructive-foreground hover:bg-destructive/80"
                        :disabled="deleteBusy"
                        @click.prevent="confirmDelete"
                    >
                        {{ trans('news.delete') }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </article>
</template>
