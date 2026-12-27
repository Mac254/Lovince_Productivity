import { SETTINGS_DEFAULTS, type Me } from '@focus/types';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { togglePermission } from '@/features/access/permissions';
import { router } from '@/app/router';
import { pageAccess } from '@/lib/access';
import { homePage, navigation, visibleNavigation } from '@/lib/navigation';
import { safeRedirect } from '@/lib/redirect';
import { useAuthStore } from '@/stores/auth';
import { useOutboxStore } from '@/stores/outbox';
import { useSettingsStore } from '@/stores/settings';
import { useTimerStore } from '@/stores/timer';

const api = vi.hoisted(() => ({
    auth: { me: vi.fn(), login: vi.fn(), logout: vi.fn(), register: vi.fn() },
    settings: { get: vi.fn(), update: vi.fn(), reset: vi.fn() },
    tasks: { create: vi.fn(), update: vi.fn() },
    focusTimer: { get: vi.fn(), save: vi.fn() },
    focusSessions: { create: vi.fn(), list: vi.fn() },
}));
vi.mock('@focus/api-client', async (original) => ({
    ...(await original<typeof import('@focus/api-client')>()),
    api,
}));

const me = (id: number, permissions: string[] = [], mustChange = false): Me => ({
    user: { id, name: `User ${id}`, email: `u${id}@example.test`, timezone: 'UTC', avatar_url: null },
    session: { remembered: false, expires_at: '', idle_timeout_minutes: 1, remember_days: 1, timezone: 'UTC' },
    settings: structuredClone(SETTINGS_DEFAULTS),
    access: { role: { key: 'member', name: 'Member' }, permissions, must_change_password: mustChange },
});
const credentials = { email: 'a@example.test', password: 'x', remember: false };

beforeEach(() => {
    localStorage.clear();
    vi.clearAllMocks();
    api.settings.update.mockReturnValue(new Promise(() => undefined));
    setActivePinia(createPinia());
});

describe('changing account on one device', () => {
    async function leaveWorkBehind(id: number) {
        const auth = useAuthStore();
        api.auth.login.mockResolvedValueOnce(me(id));
        await auth.login(credentials);
        useOutboxStore().queueTaskCreate({ title: 'Private plan' });
        const timer = useTimerStore();
        timer.setTask({ id: 5, title: 'Private plan' });
        timer.start();
        useSettingsStore().set('general', 'show_quotes', !SETTINGS_DEFAULTS.general.show_quotes);
        return auth;
    }

    it('drops the last person’s unsent work before the next one is signed in', async () => {
        const auth = await leaveWorkBehind(101);
        auth.clear();
        useSettingsStore().set('general', 'show_quotes', SETTINGS_DEFAULTS.general.show_quotes);
        api.auth.login.mockResolvedValueOnce(me(102));
        api.settings.update.mockClear();
        await auth.login(credentials);

        expect(auth.changedAccount).toBe(true);
        expect(useOutboxStore().pending).toEqual([]);
        expect(useTimerStore().task).toBeNull();
        expect(useTimerStore().status).toBe('idle');
        expect(api.settings.update).not.toHaveBeenCalled();
        expect(api.focusSessions.create).not.toHaveBeenCalled();
        expect(JSON.stringify({ ...localStorage })).not.toContain('Private plan');
    });

    it('drops it after a reload too', async () => {
        await leaveWorkBehind(103);
        setActivePinia(createPinia());
        api.auth.me.mockResolvedValueOnce(me(104));
        await useAuthStore().resolve();

        expect(useOutboxStore().pending).toEqual([]);
        expect(useTimerStore().task).toBeNull();
        expect(JSON.stringify({ ...localStorage })).not.toContain('Private plan');
    });

    it('keeps it when the same person signs in again', async () => {
        const auth = await leaveWorkBehind(105);
        auth.clear();
        api.auth.login.mockResolvedValueOnce(me(105));
        await auth.login(credentials);

        expect(auth.changedAccount).toBe(false);
        expect(useOutboxStore().pending).toHaveLength(1);
        expect(useTimerStore().task?.title).toBe('Private plan');
    });
});

describe('pages and permissions', () => {
    it('gives every page a permission or lists it as open to all', () => {
        const open = router
            .getRoutes()
            .map((route) => String(route.name ?? ''))
            .filter((name) => name && !pageAccess[name])
            .sort();
        expect(open).toEqual(
            ['account', 'focus', 'login', 'new-password', 'no-access', 'not-found', 'register', 'unavailable'].sort(),
        );
        expect(Object.keys(pageAccess).filter((name) => !router.hasRoute(name))).toEqual([]);
    });

    it('shows only the sections a role opens', () => {
        const auth = useAuthStore();
        auth.access = me(1, ['tasks.view', 'journal.view']).access;
        const names = visibleNavigation(SETTINGS_DEFAULTS, auth.opens).flatMap(({ items }) => items.map((i) => i.name));
        expect(names).toEqual(['today', 'tasks', 'types', 'journal']);
        expect(homePage('dashboard', auth.opens)).toBe('today');

        auth.access = me(1, []).access;
        expect(visibleNavigation(SETTINGS_DEFAULTS, auth.opens)).toEqual([]);
        expect(homePage('dashboard', auth.opens)).toBe('account');
        expect(navigation.flatMap(({ items }) => items).every(({ name }) => pageAccess[name])).toBe(true);
    });
});

describe('role permissions', () => {
    const tasks = {
        key: 'tasks',
        label: 'Tasks',
        permissions: ['tasks.view', 'tasks.create'].map((name) => ({ name, label: name })),
    };

    it('adds viewing with any action and removes the actions with viewing', () => {
        expect(togglePermission([], tasks, 'tasks.create', true).sort()).toEqual(['tasks.create', 'tasks.view']);
        expect(togglePermission(['tasks.view', 'tasks.create', 'goals.view'], tasks, 'tasks.view', false)).toEqual([
            'goals.view',
        ]);
        expect(togglePermission(['tasks.view', 'tasks.create'], tasks, 'tasks.create', false)).toEqual(['tasks.view']);
    });
});

describe('redirect after sign-in', () => {
    it('stays inside the app', () => {
        expect(safeRedirect('/tasks?tab=1#x')).toBe('/tasks?tab=1#x');
        for (const target of ['//evil.test', '/\\evil.test', 'https://evil.test', 'javascript:alert(1)', undefined]) {
            expect(safeRedirect(target)).toBe('/');
        }
    });
});
