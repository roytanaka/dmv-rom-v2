// Edit meeting › Files (#1255): the list of the meeting's files and the "Add a file" area read as
// two things. The add controls sit in their own fieldset with a legend, the picker reads "Type",
// and a meeting with no files says so above the add area.
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => ({ props: { locale: 'en', timezone: 'America/Toronto', flags: ['meetings'] } }),
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
    router: { reload: () => undefined, patch: () => undefined, post: () => undefined, delete: () => undefined },
    useForm: (initial: Record<string, unknown>) => {
        const form = reactive({
            ...initial,
            errors: {} as Record<string, string>,
            processing: false,
            progress: null,
            clearErrors: () => (form.errors = {}),
            reset: () => Object.assign(form, initial),
            transform: () => form,
        });

        return form;
    },
}));

vi.mock('laravel-vue-i18n', () => ({
    trans: (key: string) => key,
}));

const { passThrough } = vi.hoisted(() => ({ passThrough: { template: '<div><slot /></div>' } }));
vi.mock('@/components/ui/dialog', () => ({
    Dialog: { props: ['open'], template: '<div v-if="open" data-dialog><slot /></div>' },
    DialogContent: passThrough,
    DialogHeader: passThrough,
    DialogTitle: passThrough,
}));
vi.mock('@/components/MeetingParticipantPicker.vue', () => ({ default: { template: '<div />' } }));

vi.stubGlobal('route', (name: string) => `/${name}`);

import { type Meeting, type MeetingFile } from '@/types';
import GroupMeetings from './GroupMeetings.vue';

const meeting = (files: MeetingFile[]): Meeting => ({
    id: 9,
    title: 'General meeting',
    held_at: '2027-01-14T19:00:00Z',
    is_upcoming: true,
    location: null,
    is_published: false,
    description: null,
    video_url: null,
    files,
    participants: [],
    can: { update: true, delete: false, publish: false, unpublish: false, copy: false, viewFiles: true },
});

const openEdit = async (files: MeetingFile[]) => {
    const wrapper = mount(GroupMeetings, {
        props: { meetings: [meeting(files)], canCreate: true, groupSlug: 'docents', groupId: 1, groupName: 'Docents', participantOptions: [] },
        global: { mocks: { route: (name: string) => `/${name}` } },
    });
    await wrapper
        .findAll('button')
        .find((button) => button.text() === 'group.meetings.edit')!
        .trigger('click');

    return wrapper.find('[data-dialog]');
};

describe('Edit meeting › Files', () => {
    it('puts the add controls in an "Add a file" area, with the picker labelled Type', async () => {
        const dialog = await openEdit([{ id: 1, kind: 'agenda', name: null, filename: 'agenda.pdf', href: '/a', is_link: false }]);

        const fieldset = dialog.find('fieldset');
        expect(fieldset.find('legend').text()).toBe('group.meetings.add_file');
        expect(fieldset.find('label[for="meeting-file-kind"]').text()).toBe('group.meetings.field.file_kind');
        expect(fieldset.find('#meeting-file').exists()).toBe(true);
        expect(fieldset.text()).toContain('group.meetings.upload');
        // The existing file stays outside the add area.
        expect(fieldset.text()).not.toContain('agenda.pdf');
        expect(dialog.text()).toContain('agenda.pdf');
        expect(dialog.text()).not.toContain('group.meetings.no_files');
    });

    it('says "No files yet" above the add area when the meeting has none', async () => {
        const dialog = await openEdit([]);

        const html = dialog.html();
        expect(dialog.text()).toContain('group.meetings.no_files');
        expect(html.indexOf('group.meetings.no_files')).toBeLessThan(html.indexOf('group.meetings.add_file'));
    });
});
