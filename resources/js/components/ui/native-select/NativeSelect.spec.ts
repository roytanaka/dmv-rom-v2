// A parent's @change handler reads the value just picked, not the one before (#1001).
import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { defineComponent, ref } from 'vue';
import { NativeSelect } from '.';

function mountParent(initial = 'new') {
    const seenOnChange: string[] = [];

    const Parent = defineComponent({
        components: { NativeSelect },
        setup() {
            const status = ref(initial);
            const reload = () => seenOnChange.push(status.value);

            return { status, reload };
        },
        template: `
            <NativeSelect id="status" v-model="status" class="w-auto" @change="reload">
                <option value="new">New</option>
                <option value="accepted">Accepted</option>
                <option value="placed">Placed</option>
            </NativeSelect>
        `,
    });

    return { wrapper: mount(Parent), seenOnChange };
}

describe('NativeSelect', () => {
    it("updates the parent's v-model before the parent's @change handler runs", async () => {
        const { wrapper, seenOnChange } = mountParent();

        await wrapper.find('select').setValue('accepted');
        await wrapper.find('select').setValue('placed');

        expect(seenOnChange).toEqual(['accepted', 'placed']);
    });

    it('keeps the value picked after the change', async () => {
        const { wrapper } = mountParent();

        await wrapper.find('select').setValue('accepted');

        expect(wrapper.find('select').element.value).toBe('accepted');
        expect((wrapper.vm as unknown as { status: string }).status).toBe('accepted');
    });

    it('puts class on the wrapper and the other attributes on the select', () => {
        const { wrapper } = mountParent();

        expect(wrapper.find('[data-slot="native-select-wrapper"]').classes()).toContain('w-auto');
        expect(wrapper.find('select').attributes('id')).toBe('status');
        expect(wrapper.find('select').classes()).not.toContain('w-auto');
    });
});
