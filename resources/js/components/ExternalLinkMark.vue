<script setup lang="ts">
// What marks a link that leaves the app (#1244): the icon, and hidden text that tells a screen
// reader it opens in a new tab. Goes last inside the `<a>`. The word joiner (&#8288;) and
// `whitespace-nowrap` keep the icon on the line of the link's last word. `relative` holds the
// hidden text inside the link, so it cannot stretch a clamped body or the page.
import { PhArrowSquareOut } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
</script>

<template>
    <span class="relative whitespace-nowrap"
        >&#8288;<PhArrowSquareOut class="ml-[0.2em] inline size-[1em] align-[-0.125em]" aria-hidden="true" /><span class="sr-only">{{
            ` ${trans('links.new_tab')}`
        }}</span></span
    >
</template>
