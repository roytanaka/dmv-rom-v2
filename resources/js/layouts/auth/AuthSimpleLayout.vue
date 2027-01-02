<script setup lang="ts">
import BetaBanner from '@/components/BetaBanner.vue';
import BrandLogo from '@/components/BrandLogo.vue';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{
    title?: string;
    description?: string;
    // Forgot password and Reset password (#1284) link to their twin in the other language.
    localeSwitch?: boolean;
}>();

const page = usePage<SharedData>();
// A plain anchor, not an Inertia visit, so the i18n bridge reboots (#110).
const otherLocales = computed(() => page.props.localeSwitcher.options.filter((option) => option.url !== null));
</script>

<template>
    <div class="bg-background flex min-h-svh flex-col">
        <BetaBanner />
        <header v-if="localeSwitch && otherLocales.length > 0" class="flex justify-end gap-6 px-6 pt-4 text-sm sm:px-8">
            <a
                v-for="option in otherLocales"
                :key="option.code"
                :href="option.url ?? undefined"
                :lang="option.code"
                class="underline underline-offset-4"
            >
                {{ option.label }}
            </a>
        </header>
        <div class="flex flex-1 flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="w-full max-w-sm">
                <div class="flex flex-col gap-8">
                    <div class="flex flex-col items-center gap-4">
                        <Link :href="route('home')" class="flex flex-col items-center gap-2 font-medium">
                            <BrandLogo variant="black" class="mb-1 h-9 w-auto" />
                            <span class="sr-only">{{ title }}</span>
                        </Link>
                        <div class="space-y-2 text-center">
                            <h1 class="text-xl font-medium">{{ title }}</h1>
                            <p class="text-muted-foreground text-center text-sm">{{ description }}</p>
                        </div>
                    </div>
                    <slot />
                </div>
            </div>
        </div>
    </div>
</template>
