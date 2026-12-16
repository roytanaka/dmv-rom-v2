// Reordering a save-as-you-go list whose retired items are folded away (#1077, spec #1071): the
// Up/Down controls show on active items only, so a move swaps an item with its nearest active
// neighbour and leaves every retired item where it was. Returns the whole id list in the new
// order (what the reorder endpoints take), or null when the item cannot move that way.
export const moveAmongActive = (items: readonly { id: number; active: boolean }[], id: number, delta: -1 | 1): number[] | null => {
    const from = items.findIndex((item) => item.id === id);
    if (from < 0) {
        return null;
    }

    let to = from + delta;
    while (to >= 0 && to < items.length && !items[to].active) {
        to += delta;
    }
    if (to < 0 || to >= items.length) {
        return null;
    }

    const ids = items.map((item) => item.id);
    [ids[from], ids[to]] = [ids[to], ids[from]];

    return ids;
};
