<script setup lang="ts">
// The Beta banner (ADR-0035 §6, #1178): on every page, the sign-in pages too, while the Beta
// mail switch is on. It cannot be closed. The server shares `betaBanner` (null when off) with
// the Beta FAQ's link in the page's language; the FAQ is the one help article a guest can read.
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { PhInfo } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const page = usePage<SharedData>();
const banner = computed(() => page.props.betaBanner);
</script>

<template>
    <aside
        v-if="banner"
        :aria-label="trans('beta.banner.label')"
        class="border-warning/40 bg-warning-bg text-warning-foreground flex w-full items-start gap-3 border-b px-4 py-3 sm:px-8"
    >
        <PhInfo class="mt-0.5 size-5 shrink-0" aria-hidden="true" />
        <p class="text-sm leading-normal sm:text-base">
            <strong class="font-semibold">{{ trans('beta.banner.lead') }}</strong>
            {{ trans('beta.banner.body') }}
            <Link :href="banner.faqHref" class="font-semibold underline underline-offset-4">{{ trans('beta.banner.read_more') }}</Link>
        </p>
    </aside>
</template>
