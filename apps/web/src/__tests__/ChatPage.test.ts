import { api, ApiError } from '@focus/api-client';
import type { ChatItem, ChatMessage } from '@focus/types';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ChatPage from '@/pages/ChatPage.vue';
import { useOutboxStore } from '@/stores/outbox';

const item: ChatItem = {
    id: 1,
    kind: 'task',
    state: 'saved',
    title: 'Washed the car',
    date: '2026-12-20',
    minutes: 30,
    chapters: 0,
    ongoing: false,
    created: true,
    suggested_type: null,
    suggested_time: null,
    question: null,
    choices: [],
    amount: null,
    transaction_type: null,
    account_id: null,
    to_account_id: null,
    category_id: null,
};
const reply = (body: string, key: string): ChatMessage => ({
    id: 1,
    client_key: key,
    body,
    reply: 'Saved.',
    created_at: '2026-12-20T10:00:00Z',
    items: [item],
});

async function open() {
    const page = mount(ChatPage, { attachTo: document.body });
    await flushPromises();
    return page;
}

async function say(page: Awaited<ReturnType<typeof open>>, text: string) {
    await page.get('textarea').setValue(text);
    await page.get('textarea').trigger('keydown', { key: 'Enter' });
    await flushPromises();
}

describe('ChatPage', () => {
    beforeEach(() => {
        localStorage.clear();
        setActivePinia(createPinia());
        vi.spyOn(api.accounting.accounts, 'list').mockResolvedValue([]);
        vi.spyOn(api.accounting.categories, 'list').mockResolvedValue([]);
        vi.spyOn(api.chat, 'list').mockResolvedValue([]);
    });
    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('records a message and can undo it', async () => {
        vi.spyOn(api.chat, 'send').mockImplementation(async ({ body, client_key }) => reply(body, client_key));
        vi.spyOn(api.chat, 'undo').mockResolvedValue({ ...item, state: 'undone' });
        const page = await open();

        await say(page, 'washed the car for 30 minutes');
        expect(page.text()).toContain('Added as done');
        expect(page.text()).toContain('30m');

        await page.get('button[aria-label="Undo Washed the car"]').trigger('click');
        await flushPromises();
        expect(page.text()).toContain('Not saved');
        page.unmount();
    });

    it('offers time the tracker recorded', async () => {
        const offered = { ...item, minutes: null, suggested_time: { project: 'website', minutes: 95 } };
        vi.spyOn(api.chat, 'list').mockResolvedValue([{ ...reply('built the website', 'key-1'), items: [offered] }]);
        const add = vi.spyOn(api.chat, 'addTrackedTime').mockResolvedValue({ ...item, minutes: 95 });
        const page = await open();

        const button = page.findAll('button').find((entry) => entry.text() === 'Add 1h 35m tracked on website')!;
        await button.trigger('click');
        await flushPromises();
        expect(add).toHaveBeenCalledWith(1);
        expect(page.text()).not.toContain('tracked on');
        page.unmount();
    });

    it('keeps messages typed while the app is unreachable and sends them once it is back', async () => {
        const send = vi
            .spyOn(api.chat, 'send')
            .mockRejectedValue(new ApiError({ kind: 'network', message: 'offline' }));
        const page = await open();
        const outbox = useOutboxStore();

        await say(page, 'cooked supper');
        expect(outbox.pending).toHaveLength(1);
        expect(page.text()).toContain('Kept on this device');
        const key = send.mock.calls[0]![0].client_key;

        send.mockReset().mockImplementation(async ({ body, client_key }) => reply(body, client_key));
        await outbox.flush();
        expect(send).toHaveBeenCalledWith(expect.objectContaining({ body: 'cooked supper', client_key: key }));
        expect(outbox.pending).toHaveLength(0);
        page.unmount();
    });
});
