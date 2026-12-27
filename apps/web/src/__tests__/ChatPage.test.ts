import { api, ApiError } from '@focus/api-client';
import type { ChatItem, ChatMessage } from '@focus/types';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ChatPage from '@/pages/ChatPage.vue';
import { useOutboxStore } from '@/stores/outbox';
import { useSettingsStore } from '@/stores/settings';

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
    planned: false,
    due: null,
    likely_work: false,
    suggested_type: null,
    suggested_time: null,
    text: null,
    question: null,
    choices: [],
    amount: null,
    amounts: [],
    notice: null,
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
    changed: [],
});

async function open() {
    const page = mount(ChatPage, { attachTo: document.body, global: { stubs: { RouterLink: true } } });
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

    it('offers to keep a moment and updates an earlier card from a later message', async () => {
        const moment: ChatItem = { ...item, kind: 'moment', state: 'draft', question: 'keep', created: false };
        const send = vi.spyOn(api.chat, 'send');
        send.mockResolvedValueOnce({ ...reply('my friend came over', 'k1'), items: [moment] });
        const page = await open();
        await say(page, 'my friend came over');
        expect(page.findAll('button').some((button) => button.text() === 'Add to journal')).toBe(true);

        const kept: ChatItem = { ...moment, kind: 'journal', state: 'saved', question: null };
        send.mockResolvedValueOnce({ ...reply('yes', 'k2'), id: 2, items: [], changed: [kept] });
        await say(page, 'yes');
        expect(page.text()).toContain('Added to your journal');
        expect(page.findAll('button').some((button) => button.text() === 'Add to journal')).toBe(false);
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

    it('asks which amount was meant and says when a debt account is missing', async () => {
        const draft: ChatItem = {
            ...item,
            kind: 'money',
            state: 'draft',
            amounts: ['13', '1000'],
            notice: 'Add an account for this debt.',
        };
        vi.spyOn(api.chat, 'list').mockResolvedValue([{ ...reply('spent 13 on 1000', 'key-1'), items: [draft] }]);
        const page = await open();
        expect(page.text()).toContain('Add an account for this debt.');

        await page
            .findAll('button')
            .find((entry) => entry.text() === 'KES 1000')!
            .trigger('click');
        expect(page.findAll('input').some((input) => (input.element as HTMLInputElement).value === '1000')).toBe(true);
        page.unmount();
    });

    it('can be turned off and on again', async () => {
        const settings = useSettingsStore();
        settings.set('chat', 'enabled', false);
        const page = await open();
        expect(page.find('textarea').exists()).toBe(false);

        const button = page.findAll('button').find((entry) => entry.text() === 'Turn on Chat')!;
        await button.trigger('click');
        expect(settings.values.chat.enabled).toBe(true);
        expect(page.find('textarea').exists()).toBe(true);
        page.unmount();
    });

    it('lets you edit a journal draft before saving it', async () => {
        const drafted: ChatItem = {
            ...item,
            kind: 'journal',
            state: 'draft',
            question: 'journal',
            text: 'Done: a walk.',
        };
        vi.spyOn(api.chat, 'list').mockResolvedValue([{ ...reply('write my journal', 'key-2'), items: [drafted] }]);
        const save = vi.spyOn(api.chat, 'saveJournal').mockResolvedValue({ ...drafted, state: 'saved' });
        const page = await open();

        const box = page.get<HTMLTextAreaElement>('li textarea');
        expect(box.element.value).toBe('Done: a walk.');
        await box.setValue('A long walk.');
        await page.get('li form').trigger('submit');
        await flushPromises();
        expect(save).toHaveBeenCalledWith(1, 'A long walk.');
        expect(page.text()).toContain('Added to your journal');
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
