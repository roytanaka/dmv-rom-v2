<script setup lang="ts">
// Wraps a report's table (#1254): while a report chip or tab loads the next report, the table is
// dimmed and marked `aria-busy`, and a polite live region says the report is loading. The shared
// state is {@link useReportLoading}.
import { useReportLoading } from '@/composables/useReportLoading';
import { trans } from 'laravel-vue-i18n';

const { busy } = useReportLoading();
</script>

<template>
    <div :aria-busy="busy ? 'true' : undefined" class="transition-opacity" :class="{ 'opacity-50': busy }">
        <slot />
    </div>
    <p class="sr-only" aria-live="polite">{{ busy ? trans('hours.report_loading') : '' }}</p>
</template>
