import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import Meter from '../components/Meter/Meter.vue';
import ProgressRing from '../components/ProgressRing/ProgressRing.vue';

describe('Meter', () => {
    const level = (value: number, max: number) => {
        const root = mount(Meter, { props: { value, max, label: 'Food' } }).get('[role="meter"]');
        return {
            level: root.attributes('data-level'),
            over: root.attributes('data-over') !== undefined,
            now: root.attributes('aria-valuenow'),
        };
    };

    it('is on track below 80% of the limit', () => {
        expect(level(400, 1000)).toEqual({ level: 'optimum', over: false, now: '400' });
    });

    it('warns close to the limit', () => {
        expect(level(900, 1000).level).toBe('suboptimum');
    });

    it('marks spending over the limit and caps the bar', () => {
        expect(level(1300, 1000)).toMatchObject({ over: true, now: '1000' });
    });

    it('survives a zero limit', () => {
        expect(level(0, 0).over).toBe(false);
    });
});

describe('ProgressRing', () => {
    it('labels the ring and shows the rounded percent', () => {
        const ring = mount(ProgressRing, { props: { value: 42.6, label: 'Laptop' } });
        expect(ring.get('[role="progressbar"]').attributes('aria-label')).toBe('Laptop');
        expect(ring.text()).toContain('43%');
    });
});
