<script setup lang="ts">
// A Post's byline (ADR-0040, spec #980): "author · Group · date (edited)", each part optional
// but the date. Shared by the feed's PostCard, the Post page and a Group's Overview.
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        createdAt: string;
        editedAt: string | null;
        author?: string | null;
        group?: string | null;
        dateStyle?: 'long' | 'medium';
    }>(),
    { author: null, group: null, dateStyle: 'long' },
);

const page = usePage<SharedData>();
const date = computed(() => new Intl.DateTimeFormat(page.props.locale, { dateStyle: props.dateStyle }).format(new Date(props.createdAt)));
</script>

<template>
    <span>
        <template v-if="author">{{ author }} · </template>
        <template v-if="group">{{ group }} · </template>
        <time :datetime="createdAt">{{ date }}</time>
        <template v-if="editedAt"> ({{ trans('news.edited') }})</template>
    </span>
</template>
