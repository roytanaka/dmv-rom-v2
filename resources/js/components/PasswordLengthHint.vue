<script setup lang="ts">
// Password length hint (#1277, ADR-0035 §7): the live line under a new password field on Set
// password, reset and Account settings. The page passes the minimum from the server's rule
// (`passwordMin`) and points the field's aria-describedby at `id`.
import { PhCheck } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const props = defineProps<{
    id: string;
    password: string;
    min: number;
}>();

// Code points, as the server's mb_strlen counts them: an accented letter or an emoji is one.
const count = computed(() => Array.from(props.password).length);
const longEnough = computed(() => count.value >= props.min);
</script>

<template>
    <div class="text-muted-foreground text-sm">
        <p :id="id" class="flex items-center gap-1.5">
            <template v-if="longEnough">
                <PhCheck class="size-4 shrink-0" aria-hidden="true" />
                {{ trans('auth.password_length.enough') }}
            </template>
            <template v-else-if="count === 0">{{ trans('auth.password_length.empty', { min: String(min) }) }}</template>
            <template v-else>{{ trans('auth.password_length.count', { count: String(count), min: String(min) }) }}</template>
        </p>
        <!-- The count above is not live, so screen readers hear only the change to "Long enough". -->
        <span class="sr-only" aria-live="polite">{{ longEnough ? trans('auth.password_length.enough') : '' }}</span>
    </div>
</template>
