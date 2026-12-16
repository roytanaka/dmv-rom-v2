<script setup lang="ts">
// The selected Object's detail on the Objects tab (#1060, ADR-0039 §3): name, status, comment, its
// information-package Folder, the two figures and Coming up. Read-only here; the officers' actions
// ride beside the heading (#1061). Names, comments and kind names are content, shown as authored
// (ADR-0004). Instants arrive in UTC and are formatted in the org timezone, never the browser's.
import { Link, usePage } from '@inertiajs/vue3';
import { PhFolder } from '@phosphor-icons/vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import type { ObjectDetail, SharedData } from '@/types';

defineProps<{
    object: ObjectDetail;
}>();

const page = usePage<SharedData>();

const lastUsed = (iso: string) =>
    new Intl.DateTimeFormat(page.props.locale, { dateStyle: 'medium', timeZone: page.props.timezone }).format(new Date(iso));

const when = (iso: string) =>
    new Intl.DateTimeFormat(page.props.locale, {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: page.props.timezone,
    }).format(new Date(iso));
</script>

<template>
    <section class="flex flex-col gap-8" :aria-labelledby="`object-${object.id}-name`">
        <div class="flex flex-col gap-2">
            <h3 :id="`object-${object.id}-name`" class="text-3xl font-semibold tracking-tight">{{ object.name }}</h3>
            <p class="text-muted-foreground text-lg">{{ trans(`group.objects_page.status_line.${object.status}`) }}</p>
            <p v-if="object.comment" class="text-base whitespace-pre-line">{{ object.comment }}</p>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <div v-if="object.folder" class="bg-muted flex flex-col gap-2 p-5">
                <h4 class="text-sm font-bold tracking-wide uppercase">{{ trans('group.objects_page.folder') }}</h4>
                <Link
                    v-if="object.folder.href"
                    :href="object.folder.href"
                    class="text-primary inline-flex min-h-11 items-center gap-2 text-lg underline-offset-4 hover:underline"
                >
                    <PhFolder class="size-5 shrink-0" aria-hidden="true" />
                    {{ object.folder.name }}
                </Link>
                <span v-else class="inline-flex min-h-11 items-center gap-2 text-lg">
                    <PhFolder class="size-5 shrink-0" aria-hidden="true" />
                    {{ object.folder.name }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-4" :class="{ 'md:col-span-2': !object.folder }">
                <div class="bg-muted flex flex-col gap-2 p-5">
                    <h4 class="text-sm font-bold tracking-wide uppercase">{{ trans('group.objects_page.past_year') }}</h4>
                    <p class="text-2xl font-bold">{{ transChoice('group.objects_page.uses', object.pastYear) }}</p>
                </div>
                <div class="bg-muted flex flex-col gap-2 p-5">
                    <h4 class="text-sm font-bold tracking-wide uppercase">{{ trans('group.objects_page.last_used') }}</h4>
                    <p class="text-2xl font-bold">{{ object.lastUsed ? lastUsed(object.lastUsed) : trans('group.objects_page.never_used') }}</p>
                </div>
            </div>
        </div>

        <div v-if="object.comingUp !== null" class="flex flex-col gap-3">
            <h4 class="text-xl font-semibold">{{ trans('group.objects_page.coming_up') }}</h4>
            <p v-if="object.comingUp.length === 0" class="text-muted-foreground text-base">{{ trans('group.objects_page.nothing_coming_up') }}</p>
            <ul v-else class="border-foreground border-t-2">
                <li
                    v-for="signUp in object.comingUp"
                    :key="signUp.id"
                    class="border-border flex flex-col gap-1 border-b py-3 text-base sm:flex-row sm:gap-6"
                >
                    <span class="font-bold sm:w-44 sm:shrink-0">{{ when(signUp.startsAt) }}</span>
                    <span>{{ signUp.kind ? `${signUp.member} · ${signUp.kind}` : signUp.member }}</span>
                </li>
            </ul>
        </div>
    </section>
</template>
