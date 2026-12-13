// Picking a saved group list ticks its Groups, and the select goes back to its prompt (#1012, #1015).
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent, ref } from 'vue';
import AudienceGroupsPicker from './AudienceGroupsPicker.vue';

const choices = {
    owner_id: 1,
    groups: [
        { id: 1, name: 'Docents' },
        { id: 2, name: 'Visitor Guides' },
        { id: 3, name: 'Gallery Interpreters' },
    ],
    lists: [{ id: 7, name: 'MIS', group_ids: [2, 3] }],
};

function mountParent() {
    const Parent = defineComponent({
        components: { AudienceGroupsPicker },
        setup() {
            const picked = ref<number[]>([1]);
            return { picked, choices };
        },
        template: `<AudienceGroupsPicker v-model="picked" :choices="choices" id-prefix="shift" />`,
    });

    return mount(Parent);
}

describe('AudienceGroupsPicker', () => {
    it('adds the Groups of the picked list to the ticks', async () => {
        const wrapper = mountParent();

        await wrapper.find('#shift-audience-list').setValue('7');

        expect((wrapper.vm as unknown as { picked: number[] }).picked).toEqual([1, 2, 3]);
    });

    it('returns the list select to its prompt after a pick', async () => {
        const wrapper = mountParent();

        await wrapper.find('#shift-audience-list').setValue('7');

        const select = wrapper.find('#shift-audience-list').element as HTMLSelectElement;
        expect(select.selectedIndex).toBe(0);
    });
});
