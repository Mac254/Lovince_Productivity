import { api } from '@focus/api-client';
import type { TrackedTime } from '@focus/types';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import TrackedTimeCard from '@/features/time/TrackedTimeCard.vue';

const tracked: TrackedTime = {
    total: 95,
    listening_total: 30,
    work: [{ kind: 'project', name: 'furniture', detail: null, minutes: 95, logged: false }],
    reading: [],
    listening: [{ kind: 'podcast', name: 'Episode 12', detail: 'Alex Hormozi', minutes: 30, logged: true }],
    synced_at: null,
};

describe('TrackedTimeCard', () => {
    afterEach(() => vi.restoreAllMocks());

    it('lists what was recorded and says what reached the log', async () => {
        const get = vi.spyOn(api.trackedTime, 'get').mockResolvedValue(tracked);
        const card = mount(TrackedTimeCard, { props: { from: '2026-12-21', to: '2026-12-27' } });
        await flushPromises();

        expect(card.text()).toContain('1h 35m');
        expect(card.text()).toContain('furniture');
        expect(card.text()).toContain('Alex Hormozi · added to your log');
        expect(card.text()).not.toContain('Reading');

        await card.setProps({ from: '2026-12-14', to: '2026-12-20' });
        await flushPromises();
        expect(get).toHaveBeenLastCalledWith('2026-12-14', '2026-12-20', expect.anything());
    });

    it('explains an empty period', async () => {
        vi.spyOn(api.trackedTime, 'get').mockResolvedValue({ ...tracked, work: [], listening: [] });
        const card = mount(TrackedTimeCard, { props: { from: '2026-12-21', to: '2026-12-27' } });
        await flushPromises();

        expect(card.text()).toContain('Nothing recorded');
    });
});
