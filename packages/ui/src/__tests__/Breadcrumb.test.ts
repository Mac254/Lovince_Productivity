import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import Breadcrumb from '../components/Breadcrumb/Breadcrumb.vue';
import PageHeader from '../patterns/PageHeader/PageHeader.vue';

const router = createRouter({
    history: createMemoryHistory(),
    routes: [
        { path: '/', component: { template: '<div />' } },
        { path: '/goals', name: 'goals', component: { template: '<div />' } },
    ],
});

describe('Breadcrumb', () => {
    it('links the parents and marks the last item as the current page', async () => {
        const wrapper = mount(Breadcrumb, {
            props: { items: [{ label: 'Goals', to: { name: 'goals' } }, { label: 'Run a marathon' }] },
            global: { plugins: [router] },
        });
        await router.isReady();

        expect(wrapper.get('nav').attributes('aria-label')).toBe('Breadcrumb');
        const items = wrapper.findAll('ol > li');
        expect(items).toHaveLength(2);
        expect(items[0]!.get('a').attributes('href')).toBe('/goals');
        expect(items[0]!.find('[aria-current]').exists()).toBe(false);
        const current = items[1]!.get('[aria-current="page"]');
        expect(current.text()).toBe('Run a marathon');
        expect(items[1]!.find('a').exists()).toBe(false);
    });

    it('sits above the title in the page header', async () => {
        const wrapper = mount(PageHeader, {
            props: {
                title: 'Run a marathon',
                kinetic: 'none',
                crumbs: [{ label: 'Goals', to: '/goals' }, { label: 'Run a marathon' }],
            },
            global: { plugins: [router] },
        });
        await router.isReady();

        const nav = wrapper.get('nav[aria-label="Breadcrumb"]');
        const heading = wrapper.get('h1');
        expect(nav.element.compareDocumentPosition(heading.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
        expect(wrapper.text()).not.toContain('Back');
    });
});
