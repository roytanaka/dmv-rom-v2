// The roster's sort by Last donation (#1212, ADR-0038 §16): off (A–Z), newest first, then oldest
// first with those who never gave at the top, so lapsed donors are easy to find.
import { computed, ref, type Ref } from 'vue';

export function useDonationSort<T extends { last_donation?: string | null }>(rows: Readonly<Ref<T[]>>) {
    const donationSort = ref<'desc' | 'asc' | null>(null);

    const toggleDonationSort = () => {
        donationSort.value = donationSort.value === null ? 'desc' : donationSort.value === 'desc' ? 'asc' : null;
    };

    const sortedRows = computed(() => {
        const direction = donationSort.value;
        if (direction === null) return rows.value;
        return [...rows.value].sort((a, b) => {
            const left = a.last_donation ?? '';
            const right = b.last_donation ?? '';
            return direction === 'desc' ? right.localeCompare(left) : left.localeCompare(right);
        });
    });

    return { donationSort, toggleDonationSort, sortedRows };
}
