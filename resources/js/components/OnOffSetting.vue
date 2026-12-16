<script setup lang="ts">
// One on/off setting of a long form (#1074, spec #1071): its name and what it does on the left, a
// large On/Off button on the right (a toggle button: `aria-pressed` announces its state, its text
// says it), and the setting's details below, shown only while it is on, or while one of them has
// an error (a hidden field must not hold an unseen error). Used by the Group Settings sections;
// each setting sits in a FormSection card, separated by a rule.
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { trans } from 'laravel-vue-i18n';

defineProps<{ id: string; title: string; description?: string; error?: string; detailsHaveError?: boolean }>();
const on = defineModel<boolean>({ required: true });
</script>

<template>
    <div class="flex flex-col gap-4 border-b pb-6 last:border-b-0 last:pb-0">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex max-w-xl min-w-0 flex-col gap-1">
                <h3 :id="`${id}-title`" class="text-rom-ink text-base font-semibold">{{ title }}</h3>
                <p v-if="description" :id="`${id}-description`" class="text-muted-foreground text-base">{{ description }}</p>
            </div>
            <Button
                :id="id"
                type="button"
                :variant="on ? 'default' : 'outline'"
                class="min-h-11 min-w-24 text-base font-semibold"
                :aria-pressed="on"
                :aria-labelledby="`${id}-title`"
                :aria-describedby="description ? `${id}-description` : undefined"
                @click="on = !on"
            >
                {{ on ? trans('group.settings_form.on') : trans('group.settings_form.off') }}
            </Button>
        </div>
        <InputError :message="error" />
        <div v-if="(on || detailsHaveError) && $slots.default" class="flex flex-col gap-4">
            <slot />
        </div>
    </div>
</template>
