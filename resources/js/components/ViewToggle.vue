<script setup lang="ts">
// The Agenda / Calendar toggle (#360), shared by the Group Schedule and My Calendar (#1047). Two
// pressed-state buttons in a group, so a screen reader hears which view is on; the `sm` button
// grows to the phone tap size on a coarse pointer (ADR-0031). The choice itself is remembered by
// `useRememberedView`, under each page's own key.
import { Button } from '@/components/ui/button';
import { type CalendarView } from '@/scheduling/viewPreference';
import { PhCalendarBlank, PhListBullets } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';

const view = defineModel<CalendarView>({ required: true });
</script>

<template>
    <div class="bg-muted inline-flex rounded-md p-0.5" role="group" :aria-label="trans('group.scheduling_panel.view.aria_label')">
        <Button
            type="button"
            size="sm"
            :variant="view === 'agenda' ? 'default' : 'ghost'"
            class="gap-1.5"
            :aria-pressed="view === 'agenda'"
            @click="view = 'agenda'"
        >
            <PhListBullets class="size-4" />
            {{ trans('group.scheduling_panel.view.agenda') }}
        </Button>
        <Button
            type="button"
            size="sm"
            :variant="view === 'calendar' ? 'default' : 'ghost'"
            class="gap-1.5"
            :aria-pressed="view === 'calendar'"
            @click="view = 'calendar'"
        >
            <PhCalendarBlank class="size-4" />
            {{ trans('group.scheduling_panel.view.calendar') }}
        </Button>
    </div>
</template>
