<script setup lang="ts">
// The in-page index of a long form (#848, #1073): from `lg`, sticky at the left of the cards,
// one anchor per FormSection. A 1px rule runs down its left; the section in view is bold black
// with a 3px bar on the rule and aria-current="location". The marker follows scroll; a click
// marks its entry at once and holds it while the jump scrolls. A red dot marks a section with
// a validation error. A page with fewer than three sections gets no index (the page checks
// `showsSectionIndex` for its own grid too), unless it lowers the bar with `minSections`.
import { currentSectionId, showsSectionIndex } from '@/lib/formSectionIndex';
import { useEventListener } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';

export interface IndexedSection {
    id: string;
    title: string;
    hasError?: boolean;
}

const props = defineProps<{ sections: readonly IndexedSection[]; label: string; errorLabel: string; minSections?: number }>();

const shown = computed(() => showsSectionIndex(props.sections.length, props.minSections));
const current = ref<string | null>(props.sections[0]?.id ?? null);

// After a click, the jump's own scroll events must not move the marker off the clicked entry
// (a short last section never reaches the reading line). The hold ends when that scroll ends.
let held = false;
let holdTimer: ReturnType<typeof setTimeout> | undefined;
const release = () => {
    held = false;
    clearTimeout(holdTimer);
};

const track = () => {
    if (held || !shown.value) return;
    const positions = props.sections.flatMap((section) => {
        const element = document.getElementById(section.id);

        return element ? [{ id: section.id, top: element.getBoundingClientRect().top }] : [];
    });
    const root = document.documentElement;
    current.value =
        currentSectionId(positions, {
            scrollY: window.scrollY,
            atBottom: window.innerHeight + window.scrollY >= root.scrollHeight - 2,
            line: window.innerHeight / 3,
        }) ?? current.value;
};

let frame = 0;
const onScroll = () => {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(track);
};

const mark = (id: string) => {
    current.value = id;
    held = true;
    clearTimeout(holdTimer);
    // No scroll follows a click on the entry already in place; let the next scroll track again.
    holdTimer = setTimeout(release, 800);
};

if (typeof window !== 'undefined') {
    useEventListener(window, 'scroll', onScroll, { passive: true });
    useEventListener(window, 'scrollend', release);
    useEventListener(window, 'resize', onScroll, { passive: true });
}
onMounted(track);
// A section that comes or goes (an archived Group loses Archive) may take the marker with it.
watch(
    () => props.sections.map((section) => section.id).join(),
    () => {
        if (!props.sections.some((section) => section.id === current.value)) current.value = props.sections[0]?.id ?? null;
        track();
    },
);
</script>

<template>
    <nav
        v-if="shown"
        :aria-label="label"
        class="hidden lg:sticky lg:top-[calc(var(--header-offset)+var(--section-bar-offset,0px)+1.5rem)] lg:block lg:transition-[top] lg:duration-200 lg:ease-out lg:motion-reduce:transition-none"
    >
        <ul class="border-border flex flex-col border-l">
            <li v-for="section in sections" :key="section.id">
                <a
                    :href="`#${section.id}`"
                    :aria-current="section.id === current ? 'location' : undefined"
                    :class="[
                        '-ml-0.5 flex items-center gap-2 border-l-[3px] py-1.5 pr-2 pl-3 text-sm',
                        section.id === current
                            ? 'border-rom-ink text-rom-ink font-bold'
                            : 'text-muted-foreground hover:text-rom-ink hover:bg-muted border-transparent font-medium',
                    ]"
                    @click="mark(section.id)"
                >
                    {{ section.title }}
                    <span v-if="section.hasError" role="img" :aria-label="errorLabel" class="bg-destructive size-2 shrink-0 rounded-full" />
                </a>
            </li>
        </ul>
    </nav>
</template>
