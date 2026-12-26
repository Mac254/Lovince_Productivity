import { routeDirection } from '@focus/motion';
import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { h, nextTick, ref } from 'vue';
import Card from '../components/Card/Card.vue';
import CoverImage from '../components/CoverImage/CoverImage.vue';
import Field from '../components/Field/Field.vue';

describe('routeDirection', () => {
    it('slides forward into a child page, back out of it, and crossfades between siblings', () => {
        expect(routeDirection({ path: '/tasks/4' }, { path: '/tasks' })).toBe('forward');
        expect(routeDirection({ path: '/tasks' }, { path: '/tasks/4' })).toBe('back');
        expect(routeDirection({ path: '/goals' }, { path: '/tasks' })).toBe('none');
        expect(routeDirection({ path: '/tasks' }, { path: '/' })).toBe('forward');
        expect(routeDirection({ path: '/taskset' }, { path: '/tasks' })).toBe('none');
    });
});

describe('Field', () => {
    it('shakes its control when an error appears, and not while it stays', async () => {
        const animate = vi.fn(() => ({ cancel: () => undefined }));
        const error = ref<string | undefined>(undefined);
        const wrapper = mount({
            setup: () => () =>
                h(Field, { id: 'title', label: 'Title', error: error.value }, () => h('input', { id: 'title' })),
        });
        const input = wrapper.find('input').element;
        Object.assign(input, { animate, getAnimations: () => [] });
        error.value = 'Give it a title.';
        await nextTick();
        await nextTick();
        expect(animate).toHaveBeenCalledTimes(1);
        error.value = 'Still needs a title.';
        await nextTick();
        await nextTick();
        expect(animate).toHaveBeenCalledTimes(1);
    });
});

describe('Card', () => {
    it('adds a spotlight only to default interactive cards', () => {
        const interactive = mount(Card, { props: { interactive: true }, slots: { default: 'Body' } });
        expect(interactive.attributes('data-spotlight')).toBe('');
        expect(interactive.find('[data-spotlight-light]').exists()).toBe(true);
        expect(interactive.find('[data-spotlight-clip]').attributes('aria-hidden')).toBe('true');
        const plain = mount(Card, { slots: { default: 'Body' } });
        expect(plain.attributes('data-spotlight')).toBeUndefined();
        const highlight = mount(Card, { props: { interactive: true, tone: 'highlight' } });
        expect(highlight.find('[data-spotlight-light]').exists()).toBe(false);
    });
});

describe('CoverImage', () => {
    it('frames the image and shows the fallback when it fails', async () => {
        const wrapper = mount(CoverImage, {
            props: { src: '/covers/missing.webp', alt: '', frameClass: 'rounded-lg' },
        });
        expect(wrapper.attributes('data-frame')).toBe('');
        expect(wrapper.classes()).toContain('rounded-lg');
        const img = wrapper.find('img');
        expect(img.attributes('alt')).toBe('');
        await vi.waitFor(() => expect(wrapper.attributes('data-frame-state')).toBe('loading'));
        await img.trigger('error');
        expect(wrapper.attributes('data-frame-state')).toBe('error');
        expect(wrapper.find('[data-frame-fallback]').attributes('aria-hidden')).toBe('true');
    });
});
