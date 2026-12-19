// The section index's rules (#1073), pure so they test without a DOM.

// A page with fewer sections than this shows no index: two cards need no map. A page whose
// sections are separate tools (Communications, #1160) may lower it.
export const MIN_INDEXED_SECTIONS = 3;

export const showsSectionIndex = (count: number, min: number = MIN_INDEXED_SECTIONS): boolean => count >= min;

export interface SectionPosition {
    id: string;
    // The section's top edge, in viewport pixels (getBoundingClientRect().top).
    top: number;
}

export interface ScrollState {
    // Pixels scrolled; 0 before any scroll.
    scrollY: number;
    // Whether the page is scrolled as far down as it goes.
    atBottom: boolean;
    // The reading line, in viewport pixels: the section whose top last crossed it is current.
    line: number;
}

// The section in view: before any scroll, the first; at the very bottom, the last (a short last
// card never reaches the line); otherwise the last section whose top has crossed the reading
// line, or the first if none has.
export const currentSectionId = (sections: readonly SectionPosition[], { scrollY, atBottom, line }: ScrollState): string | null => {
    if (sections.length === 0) return null;
    if (scrollY <= 0) return sections[0].id;
    if (atBottom) return sections[sections.length - 1].id;

    let current = sections[0].id;
    for (const section of sections) {
        if (section.top > line) break;
        current = section.id;
    }

    return current;
};
