<script setup lang="ts">
// The Account settings shell (#1079): the page heading, then the Profile · Password · Skills
// tab strip the Group and DMV Settings pages use (ADR-0013), placed as DMV Settings places
// its own. It replaced a left page menu. The strip is never hidden; below lg it is the
// Section dropdown.
import AccountSettingsTabs from '@/components/AccountSettingsTabs.vue';
import { trans } from 'laravel-vue-i18n';

// Profile (#1080) is a long form with a section index, so it takes the full width; Password and
// Skills keep the narrow column.
defineProps<{ wide?: boolean }>();
</script>

<template>
    <div class="flex flex-1 flex-col gap-6 p-4 sm:p-6">
        <div>
            <h1 class="text-rom-ink text-lg font-semibold">{{ trans('settings.title') }}</h1>
            <p class="text-muted-foreground mt-1 text-sm">{{ trans('settings.description') }}</p>
        </div>

        <AccountSettingsTabs />

        <section :class="wide ? 'min-w-0' : 'max-w-xl space-y-12'">
            <slot />
        </section>
    </div>
</template>
