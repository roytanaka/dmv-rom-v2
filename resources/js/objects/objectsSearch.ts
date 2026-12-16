/**
 * The Objects tab search (#1059, ADR-0039 §3) — one box over the Object list, matched in the
 * browser. A case-insensitive substring of the name keeps the Object; the A to Z order the server
 * sent is kept. Framework-free so it unit-tests on Node. The matched part is marked with
 * MatchHighlight (../tours/toursSearch.ts `splitMatch`).
 */
export function searchObjects<T extends { name: string }>(objects: T[], query: string): T[] {
    const needle = query.trim().toLowerCase();
    if (needle === '') {
        return objects;
    }

    return objects.filter((object) => object.name.toLowerCase().includes(needle));
}
