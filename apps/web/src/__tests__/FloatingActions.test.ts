import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import FloatingActions from '@/components/FloatingActions.vue';

vi.mock('@focus/api-client', async (original) => {
    const actual = await original<typeof import('@focus/api-client')>();
    return { ...actual, api: { ...actual.api, tasks: { list: vi.fn().mockResolvedValue({ data: [] }) } } };
});

async function mountActions() {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: ['dashboard', 'suggestions', 'schedules', 'journal'].map((name) => ({
            path: `/${name}`,
            name,
            component: {},
        })),
    });
    await router.push('/dashboard');
    const wrapper = mount(FloatingActions, {
        attachTo: document.body,
        global: {
            plugins: [createPinia(), router],
            stubs: { NotesPanel: { template: '<p>notes</p>' }, DayPlanner: true, Icon: true, AnimatedIcon: true },
        },
    });
    await flushPromises();
    return wrapper;
}

describe('FloatingActions notes panel', () => {
    it('closes when you press outside it', async () => {
        const wrapper = await mountActions();
        await wrapper.get('[aria-label="Open your notes"]').trigger('click');
        expect(wrapper.find('[aria-label="Your notes"]').exists()).toBe(true);

        wrapper.get('[aria-label="Your notes"]').element.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        await flushPromises();
        expect(wrapper.find('[aria-label="Your notes"]').exists()).toBe(true);

        document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
        await flushPromises();
        expect(wrapper.find('[aria-label="Your notes"]').exists()).toBe(false);
        wrapper.unmount();
    });
});
