<script setup lang="ts">
// The Beta banner (ADR-0035 §6, #1178): on every page, the sign-in pages too, while the Beta
// mail switch is on. The server shares `betaBanner` (null when off, or closed) with the Beta
// FAQ's link in the page's language; the FAQ is the one help article a guest can read.
// `closable` (#1243): a signed-in Member can close it until their next sign-in. The pages for
// someone who cannot sign in leave it out, so the FAQ's link stays.
import { Button } from '@/components/ui/button';
import { focusElement } from '@/lib/focusElement';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { PhInfo, PhX } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

defineProps<{ closable?: boolean }>();

const page = usePage<SharedData>();
const banner = computed(() => page.props.betaBanner);

const root = ref<HTMLElement>();
const close = () => {
    // Found before the banner goes: focus moves to the page content, not back to the top bar.
    const content = root.value?.closest('main');

    router.post(
        route('beta-banner.close'),
        {},
        { preserveScroll: true, preserveState: true, only: ['betaBanner'], onSuccess: () => content && focusElement(content) },
    );
};
</script>

<template>
    <aside
        v-if="banner"
        ref="root"
        :aria-label="trans('beta.banner.label')"
        class="border-warning/40 bg-warning-bg text-warning-foreground flex w-full items-start gap-3 border-b px-4 py-3 sm:px-8"
    >
        <PhInfo class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
        <p class="min-w-0 flex-1 text-sm leading-snug">
            <strong class="font-semibold">{{ trans('beta.banner.lead') }}</strong>
            {{ trans('beta.banner.body') }}
            <Link :href="banner.faqHref" class="font-semibold underline underline-offset-4">{{ trans('beta.banner.read_more') }}</Link>
        </p>
        <Button
            v-if="closable"
            type="button"
            variant="ghost"
            size="icon"
            class="hover:bg-warning/15 hover:text-warning-foreground -my-2 -mr-2 shrink-0 pointer-coarse:-my-3 pointer-coarse:-mr-3"
            :aria-label="trans('beta.banner.close')"
            @click="close"
        >
            <PhX class="size-5" aria-hidden="true" />
        </Button>
    </aside>
</template>
