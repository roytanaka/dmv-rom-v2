<script setup lang="ts">
// "Find a shift on a Schedule:" and a link to each of the Member's own Groups' Schedules (#1026,
// #1044), under an empty "my Shifts" line: the Dashboard's My next Shifts and My Calendar. The
// server sends the links (`ScheduleLinks::for`); with none, nothing renders.
import TextLink from '@/components/TextLink.vue';
import { trans } from 'laravel-vue-i18n';

/** One of the Member's scheduling Groups and its Schedule section. */
export type ScheduleLink = {
    name: string;
    href: string;
};

defineProps<{ links: ScheduleLink[] }>();
</script>

<template>
    <p v-if="links.length > 0" class="text-sm">
        {{ trans('scheduling.find') }}
        <template v-for="(link, index) in links" :key="link.href">
            <template v-if="index > 0">, </template>
            <TextLink :href="link.href" class="font-semibold">{{ link.name }}</TextLink>
        </template>
    </p>
</template>
