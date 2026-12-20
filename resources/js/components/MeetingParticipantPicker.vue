<script setup lang="ts">
// The meeting Participant picker (#1194, ADR-0044 §2): one search field over whole Groups, each
// Group's Executive ("Group name · Executive", so "DMV · Executive" reads apart from the "DMV
// Executive" Group) and every Member with a record. Picks show as removable chips above it. The
// options are the page's optional `meetingParticipantOptions` prop, loaded by the meeting dialog
// when it opens (ADR-0005); until they arrive the chips still show and can be removed. The server
// re-checks every entry and that at least one is left.
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { type MeetingParticipant } from '@/types';
import { PhX } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

const props = defineProps<{ options: MeetingParticipant[] | null; inputId: string }>();
const model = defineModel<MeetingParticipant[]>({ required: true });

// A long roster is searched, not scrolled: the list shows only once something is typed, capped.
const MAX_ROWS = 20;

const search = ref('');

const keyOf = (entry: MeetingParticipant) => `${entry.type}-${entry.id}`;
const picked = computed(() => new Set(model.value.map(keyOf)));

const matches = computed(() => {
    const needle = search.value.trim().toLowerCase();
    if (needle === '' || props.options === null) return [];
    return props.options.filter((option) => !picked.value.has(keyOf(option)) && option.label.toLowerCase().includes(needle)).slice(0, MAX_ROWS);
});

// The list is a listbox under a combobox input: Arrow keys move the active option, Enter picks it.
// Focus stays in the input throughout (aria-activedescendant), so typing goes on narrowing.
const listId = computed(() => `${props.inputId}-options`);
const optionId = (option: MeetingParticipant) => `${props.inputId}-${keyOf(option)}`;
const open = computed(() => search.value.trim() !== '' && props.options !== null);
const active = ref(0);

watch(matches, () => {
    active.value = 0;
});

const activeId = computed(() => (open.value && matches.value[active.value] ? optionId(matches.value[active.value]) : undefined));

const move = (step: number) => {
    if (!matches.value.length) return;
    active.value = (active.value + step + matches.value.length) % matches.value.length;
    document.getElementById(optionId(matches.value[active.value]))?.scrollIntoView({ block: 'nearest' });
};

const pickActive = () => {
    const option = matches.value[active.value];
    if (option) add(option);
};

const add = (option: MeetingParticipant) => {
    model.value = [...model.value, option];
    search.value = '';
};

const remove = (entry: MeetingParticipant) => {
    model.value = model.value.filter((other) => keyOf(other) !== keyOf(entry));
};
</script>

<template>
    <div class="flex flex-col gap-2">
        <div v-if="model.length" class="flex flex-wrap gap-1.5">
            <Badge v-for="entry in model" :key="keyOf(entry)" variant="secondary" class="gap-1 font-normal">
                {{ entry.label }}
                <button
                    type="button"
                    class="hover:text-foreground -mr-0.5 flex items-center justify-center rounded-full transition-colors pointer-coarse:size-11"
                    :aria-label="trans('group.meetings.participant_remove', { name: entry.label })"
                    @click="remove(entry)"
                >
                    <PhX class="size-3" />
                </button>
            </Badge>
        </div>
        <Input
            :id="inputId"
            v-model="search"
            type="search"
            role="combobox"
            autocomplete="off"
            aria-autocomplete="list"
            :aria-expanded="open"
            :aria-controls="listId"
            :aria-activedescendant="activeId"
            :placeholder="trans('group.meetings.participant_search')"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
            @keydown.enter.prevent="pickActive"
        />
        <ul v-if="open" :id="listId" role="listbox" class="max-h-48 overflow-y-auto border">
            <li
                v-for="(option, index) in matches"
                :id="optionId(option)"
                :key="keyOf(option)"
                role="option"
                :aria-selected="index === active"
                class="flex w-full cursor-pointer px-3 py-2 text-left text-sm pointer-coarse:min-h-11"
                :class="index === active ? 'bg-muted' : 'hover:bg-muted'"
                @mousedown.prevent
                @mousemove="active = index"
                @click="add(option)"
            >
                {{ option.label }}
            </li>
            <li v-if="!matches.length" role="presentation" class="text-muted-foreground px-3 py-2 text-sm">
                {{ trans('group.meetings.participant_no_matches') }}
            </li>
        </ul>
    </div>
</template>
