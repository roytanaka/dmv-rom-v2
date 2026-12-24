<script setup lang="ts">
// The section index (#848, #1073, #1242): one link per section of a long page, in two layouts.
//   • From `lg`: sticky at the left of the cards. A 1px rule runs down its left; the section in
//     view is bold black with a 3px bar on the rule and aria-current="location".
//   • Below `lg`: a 48px line, sticky under the chrome, with the current name and its place
//     ("2 of 4"). It opens the same list, even for two sections: names side by side would read
//     as a second tab strip.
// The marker follows scroll; a click marks its entry at once and holds it until the reader
// scrolls. A red dot marks a section with a validation error. A page with fewer than three
// sections gets no index (the page checks `showsSectionIndex` for its own grid too), unless it
// lowers the bar with `minSections`.
import { chromeHiddenAt } from '@/composables/useChromeReveal';
import { currentSectionId, readingLine, showsSectionIndex } from '@/lib/formSectionIndex';
import { PhCaretDown } from '@phosphor-icons/vue';
import { useEventListener } from '@vueuse/core';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref, useId, useTemplateRef, watch } from 'vue';

export interface IndexedSection {
    id: string;
    title: string;
    hasError?: boolean;
}

const props = defineProps<{ sections: readonly IndexedSection[]; label: string; errorLabel: string; minSections?: number }>();

const shown = computed(() => showsSectionIndex(props.sections.length, props.minSections));
const current = ref<string | null>(props.sections[0]?.id ?? null);

const currentIndex = computed(() =>
    Math.max(
        props.sections.findIndex((section) => section.id === current.value),
        0,
    ),
);
const currentSection = computed(() => props.sections[currentIndex.value]);
// The closed line hides the other sections' dots, so it carries one for them, with their names.
const otherProblems = computed(() =>
    props.sections
        .filter((section) => section.hasError && section !== currentSection.value)
        .map((section) => section.title)
        .join(', '),
);

const nav = useTemplateRef<HTMLElement>('nav');
const trigger = useTemplateRef<HTMLButtonElement>('trigger');
const listId = useId();
const open = ref(false);

// The space between the sticky bars and a section a jump landed on.
const JUMP_GAP = 16;

// Where a jump puts a section's top now, in viewport pixels. From `lg` the line is not rendered
// (height 0) and the list starts below that point.
const landing = () => {
    const lineBox = trigger.value?.getBoundingClientRect();

    return lineBox && lineBox.height > 0 ? lineBox.bottom + JUMP_GAP : (nav.value?.getBoundingClientRect().top ?? 0);
};

// After a click the marker stays on the clicked entry while the page rests where the jump left
// it: a short last section never reaches the reading line, and at the bottom of the page the last
// section would take the marker. `y` is that resting place, null until the jump has happened.
let hold: { y: number | null } | null = null;
let holdTimer: ReturnType<typeof setTimeout> | undefined;
let jumpTarget: HTMLElement | null = null;

const settle = () => {
    clearTimeout(holdTimer);
    if (hold && hold.y === null) hold.y = window.scrollY;
};
// Chrome can run the same jump again a moment later, so the section keeps the margin its jump
// used until the reader scrolls away.
const release = () => {
    clearTimeout(holdTimer);
    hold = null;
    if (jumpTarget) jumpTarget.style.scrollMarginTop = '';
    jumpTarget = null;
};
onBeforeUnmount(() => clearTimeout(holdTimer));

const track = () => {
    if (!shown.value) return;
    if (hold) {
        if (hold.y === null || Math.abs(window.scrollY - hold.y) <= 1) return;
        release();
    }
    const positions = props.sections.flatMap((section) => {
        const element = document.getElementById(section.id);

        return element ? [{ id: section.id, top: element.getBoundingClientRect().top }] : [];
    });
    const root = document.documentElement;
    current.value =
        currentSectionId(positions, {
            scrollY: window.scrollY,
            atBottom: window.innerHeight + window.scrollY >= root.scrollHeight - 2,
            line: readingLine(window.innerHeight, landing()),
        }) ?? current.value;
};

let frame = 0;
const trackSoon = () => {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(track);
};
const onScroll = () => {
    settle();
    trackSoon();
};

// The link itself does the jump; this sets how far below the top of the screen it stops. The
// chrome moves on a jump, so the section must clear the chrome as it will be on arrival.
const prepareJump = (element: HTMLElement) => {
    const lineHeight = trigger.value?.offsetHeight ?? 0;
    const clear = (chrome: string) => {
        element.style.scrollMarginTop = `calc(${chrome} + ${lineHeight + JUMP_GAP}px)`;
    };

    clear('var(--header-height, 0px) + var(--section-bar-height, 0px)');
    const margin = parseFloat(getComputedStyle(element).scrollMarginTop) || 0;
    const furthest = document.documentElement.scrollHeight - window.innerHeight;
    const arrival = Math.min(window.scrollY + element.getBoundingClientRect().top - margin, furthest);
    if (chromeHiddenAt(Math.max(arrival, 0))) clear('0px');
    jumpTarget = element;
};

// Focus follows a pick from the open list, or it would stay on a link that is now hidden.
const focusSection = (element: HTMLElement) => {
    if (!element.hasAttribute('tabindex')) {
        element.setAttribute('tabindex', '-1');
        element.addEventListener('blur', () => element.removeAttribute('tabindex'), { once: true });
    }
    element.focus({ preventScroll: true });
};

const pick = (id: string) => {
    release();
    current.value = id;
    hold = { y: null };
    // No scroll follows a click on the entry already in place.
    holdTimer = setTimeout(settle, 800);

    const element = document.getElementById(id);
    if (element) {
        prepareJump(element);
        if (open.value) focusSection(element);
    }
    open.value = false;
};

const closeFromOutside = (target: EventTarget | null) => {
    // No target: the window lost focus, or Safari, which does not focus a tapped link.
    if (open.value && target instanceof Node && !nav.value?.contains(target)) open.value = false;
};

if (typeof window !== 'undefined') {
    useEventListener(window, 'scroll', onScroll, { passive: true });
    useEventListener(window, 'resize', trackSoon, { passive: true });
    useEventListener(document, 'pointerdown', (event) => closeFromOutside(event.target));
    // On the document: Safari leaves focus on the page after a tap on the line.
    useEventListener(document, 'keydown', (event) => {
        if (event.key !== 'Escape' || !open.value) return;
        open.value = false;
        trigger.value?.focus();
    });
}
onMounted(track);
// A section that comes or goes (an archived Group loses Archive) may take the marker with it.
watch(
    () => props.sections.map((section) => section.id).join(),
    () => {
        if (!props.sections.some((section) => section.id === current.value)) current.value = props.sections[0]?.id ?? null;
        track();
    },
    // After the page renders, so a section that was just added can be measured.
    { flush: 'post' },
);
</script>

<template>
    <!-- Below `lg` the line runs edge to edge: the negative margins undo the page's p-4 sm:p-6.
         Over the Save bar (z-10), under the Group's tabs (z-20). The chrome slides, so the
         reading line is measured again when the slide ends. -->
    <nav
        v-if="shown"
        ref="nav"
        :aria-label="label"
        class="bg-background sticky top-[calc(var(--header-offset)+var(--section-bar-offset,0px))] z-15 -mx-4 mb-4 border-b transition-[top] duration-200 ease-out motion-reduce:transition-none sm:-mx-6 lg:top-[calc(var(--header-offset)+var(--section-bar-offset,0px)+1.5rem)] lg:z-auto lg:mx-0 lg:mb-0 lg:border-b-0"
        @focusout="closeFromOutside($event.relatedTarget)"
        @transitionend.self="trackSoon"
    >
        <button
            ref="trigger"
            type="button"
            :aria-expanded="open"
            :aria-controls="listId"
            class="text-rom-ink flex h-12 w-full items-center gap-3 px-4 text-left text-sm sm:px-6 lg:hidden"
            @click="open = !open"
        >
            <span class="border-rom-ink flex min-w-0 items-center gap-2 border-l-[3px] pl-3 font-bold">
                <span class="truncate">{{ currentSection.title }}</span>
                <span v-if="currentSection.hasError" role="img" :aria-label="errorLabel" class="bg-destructive size-2 shrink-0 rounded-full" />
            </span>
            <span class="text-muted-foreground ml-auto flex shrink-0 items-center gap-2">
                <span
                    v-if="otherProblems"
                    role="img"
                    :aria-label="trans('forms.problem_in', { sections: otherProblems })"
                    class="bg-destructive size-2 shrink-0 rounded-full"
                />
                {{ trans('forms.section_place', { place: String(currentIndex + 1), count: String(sections.length) }) }}
                <PhCaretDown aria-hidden="true" class="size-5 shrink-0" :class="{ 'rotate-180': open }" />
            </span>
        </button>
        <div
            :id="listId"
            :class="open ? 'block' : 'hidden'"
            class="bg-background absolute inset-x-0 top-full max-h-[calc(100svh-var(--header-offset)-var(--section-bar-offset,0px)-3rem)] overflow-y-auto border-y px-4 py-2 shadow-md sm:px-6 lg:static lg:block lg:max-h-[calc(100svh-var(--header-offset)-var(--section-bar-offset,0px)-3rem)] lg:border-0 lg:p-0 lg:pl-px lg:shadow-none"
        >
            <ul class="border-border flex flex-col border-l">
                <li v-for="section in sections" :key="section.id">
                    <a
                        :href="`#${section.id}`"
                        :aria-current="section.id === current ? 'location' : undefined"
                        :class="[
                            '-ml-0.5 flex min-h-11 items-center gap-2 border-l-[3px] py-1.5 pr-2 pl-3 text-sm lg:min-h-0 lg:pointer-coarse:min-h-11',
                            section.id === current
                                ? 'border-rom-ink text-rom-ink font-bold'
                                : 'text-muted-foreground hover:text-rom-ink hover:bg-muted border-transparent font-medium',
                        ]"
                        @click="pick(section.id)"
                    >
                        {{ section.title }}
                        <span v-if="section.hasError" role="img" :aria-label="errorLabel" class="bg-destructive size-2 shrink-0 rounded-full" />
                    </a>
                </li>
            </ul>
        </div>
    </nav>
</template>
