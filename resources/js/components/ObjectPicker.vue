<script setup lang="ts">
// The Object picker (#586, ADR-0026 §3) — a searchable multi-select for the handling collection a
// Gallery Interpreter takes onto the floor. Shown on the three write flows (write my shift, take,
// place) only when the Group has listed Objects; a Group with no Objects never renders it. The
// list is A to Z; an Unavailable Object shows disabled with "Unavailable" (ADR-0039 §7), and
// Archived ones never reach it. An Object another Sign-up holds at the dialog's time (`held`, asked
// of the server by the dialog, #1061) shows disabled with "Taken at" and that Shift's start
// (./objects/objectPickerRows.ts). Built
// on radix-vue's Combobox primitive (the repo's installed combobox lib), held open inline inside
// its dialog: a search box narrows the list, each row toggles, and the chosen Objects show as
// removable chips above. The server re-checks required, Available, and the double-booking block on
// every write regardless of what this offers.
import { Badge } from '@/components/ui/badge';
import { objectPickerChips, objectPickerRows } from '@/objects/objectPickerRows';
import type { HeldObject, ObjectPickerOption, SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { PhCheck, PhX } from '@phosphor-icons/vue';
import { ComboboxContent, ComboboxInput, ComboboxItem, ComboboxItemIndicator, ComboboxRoot, ComboboxViewport } from 'radix-vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

const props = defineProps<{
    options: ObjectPickerOption[];
    // The Objects already held at the dialog's time; empty until the dialog knows the time.
    held?: HeldObject[];
    // On an owner's edit, the Objects the seat already carries. One since made Archived is no
    // longer an option, yet the seat keeps it, so it still shows as a chip the owner can remove.
    kept?: ObjectPickerOption[];
    // The picker's field labels, passed in so the same component reads correctly on every flow.
    searchPlaceholder: string;
    noMatches: string;
}>();

// The selected Object ids, two-way bound to the owning form field.
const model = defineModel<number[]>({ required: true });

// The search term drives the visible rows; radix's own filter is disabled below so the one shown
// list is this filter's, matched on the Object name the reader is scanning for.
const search = ref('');

const rows = computed(() => objectPickerRows(props.options, props.held ?? []));

const filtered = computed(() => {
    const needle = search.value.trim().toLowerCase();

    if (needle === '') {
        return rows.value;
    }

    return rows.value.filter((option) => option.name.toLowerCase().includes(needle));
});

// The holding Shift's start, in the org timezone and the page locale.
const page = usePage<SharedData>();
const takenAt = (iso: string) =>
    new Intl.DateTimeFormat(page.props.locale, {
        day: 'numeric',
        month: 'short',
        hour: 'numeric',
        minute: '2-digit',
        timeZone: page.props.timezone,
    }).format(new Date(iso));

// The chosen Objects, A to Z, so the chips read stably as the search narrows. A chip not
// Available names its status.
const selected = computed(() => objectPickerChips(props.options, props.kept ?? [], model.value));

const removeObject = (id: number) => {
    model.value = model.value.filter((selectedId) => selectedId !== id);
};
</script>

<template>
    <ComboboxRoot
        v-model="model"
        v-model:search-term="search"
        multiple
        :open="true"
        :filter-function="(value: number[]) => value"
        class="flex flex-col gap-2"
    >
        <!-- The chosen Objects, removable, so a long list is not re-scrolled to unpick one. -->
        <div v-if="selected.length" class="flex flex-wrap gap-1.5">
            <Badge v-for="option in selected" :key="option.id" variant="secondary" class="gap-1 font-normal">
                {{ option.name }}
                <span v-if="option.status !== 'available'" class="text-muted-foreground">
                    · {{ trans(`group.scheduling_panel.objects.status.${option.status}`) }}
                </span>
                <button
                    type="button"
                    class="hover:text-destructive -mr-0.5 rounded-full transition-colors"
                    :aria-label="option.name"
                    @click="removeObject(option.id)"
                >
                    <PhX class="size-3" />
                </button>
            </Badge>
        </div>

        <ComboboxInput
            :placeholder="searchPlaceholder"
            class="border-input bg-background focus-visible:border-rom-slate focus-visible:ring-rom-slate-50 flex h-11 w-full rounded-none border px-3 py-2 text-base focus-visible:ring-2 focus-visible:outline-hidden"
        />

        <ComboboxContent position="inline" class="max-h-56 overflow-y-auto rounded-none border">
            <ComboboxViewport>
                <p v-if="!filtered.length" class="text-muted-foreground p-2 text-sm">{{ noMatches }}</p>
                <ComboboxItem
                    v-for="option in filtered"
                    :key="option.id"
                    :value="option.id"
                    :disabled="option.disabled"
                    class="data-[highlighted]:bg-muted flex cursor-pointer items-center justify-between gap-2 px-3 py-2 text-sm data-[disabled]:cursor-not-allowed data-[disabled]:opacity-60"
                >
                    <span>{{ option.name }}</span>
                    <span v-if="option.reason === 'unavailable'" class="text-muted-foreground text-xs">
                        {{ trans('group.scheduling_panel.objects.unavailable') }}
                    </span>
                    <span v-else-if="option.takenAt" class="text-muted-foreground text-xs">
                        {{ trans('group.scheduling_panel.objects.taken', { when: takenAt(option.takenAt) }) }}
                    </span>
                    <ComboboxItemIndicator>
                        <PhCheck class="text-rom-slate size-4" />
                    </ComboboxItemIndicator>
                </ComboboxItem>
            </ComboboxViewport>
        </ComboboxContent>
    </ComboboxRoot>
</template>
