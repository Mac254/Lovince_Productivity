import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import KanbanBoard from '../patterns/KanbanBoard/KanbanBoard.vue';

const columns = [
    { id: 'todo', title: 'To do', items: [{ id: 1, title: 'Write the plan' }] },
    { id: 'done', title: 'Done', items: [] },
];

describe('KanbanBoard', () => {
    it('renders a column per status with its cards and an empty note', () => {
        const wrapper = mount(KanbanBoard, {
            props: { columns, label: 'Board' },
            slots: { card: '<template #card="{ item }"><span class="card">{{ item.title }}</span></template>' },
        });
        const sections = wrapper.findAll('section');
        expect(sections).toHaveLength(2);
        expect(sections[0]!.text()).toContain('To do');
        expect(wrapper.find('.card').text()).toBe('Write the plan');
        expect(sections[1]!.text()).toContain('Nothing here');
    });

    it('emits a move when a card is dropped on another column', async () => {
        const wrapper = mount(KanbanBoard, {
            props: { columns, label: 'Board' },
            slots: { card: '<template #card="{ item }">{{ item.title }}</template>' },
        });
        await wrapper.find('li[draggable="true"]').trigger('dragstart', { dataTransfer: { setData: () => undefined } });
        const done = wrapper.findAll('section')[1]!;
        await done.trigger('dragover');
        await done.trigger('drop');
        expect(wrapper.emitted('move')?.[0]).toEqual([columns[0]!.items[0], 'done']);
    });

    it('ignores a drop back on the same column', async () => {
        const wrapper = mount(KanbanBoard, {
            props: { columns, label: 'Board' },
            slots: { card: '<template #card="{ item }">{{ item.title }}</template>' },
        });
        await wrapper.find('li[draggable="true"]').trigger('dragstart', { dataTransfer: { setData: () => undefined } });
        await wrapper.findAll('section')[0]!.trigger('drop');
        expect(wrapper.emitted('move')).toBeUndefined();
    });

    it('refuses drops on a locked column and leaves it out of the move menu', async () => {
        const wrapper = mount(KanbanBoard, {
            props: { columns: [columns[0]!, { ...columns[1]!, locked: true }], label: 'Board' },
            slots: { card: '<template #card="{ item }">{{ item.title }}</template>' },
        });
        await wrapper.find('li[draggable="true"]').trigger('dragstart', { dataTransfer: { setData: () => undefined } });
        await wrapper.findAll('section')[1]!.trigger('drop');
        expect(wrapper.emitted('move')).toBeUndefined();
        expect(wrapper.find('li [aria-label^="Move"]').exists()).toBe(false);
    });
});
