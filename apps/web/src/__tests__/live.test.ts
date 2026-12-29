import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useDashboardStore } from '@/stores/dashboard';
import { useLiveStore } from '@/stores/live';
import { useTimerStore } from '@/stores/timer';

const api = vi.hoisted(() => ({
    v2: { live: { config: vi.fn(), authorize: vi.fn() }, dashboard: { widget: vi.fn() } },
    dashboard: { get: vi.fn() },
    focusTimer: { get: vi.fn(), update: vi.fn() },
}));
const setSocketId = vi.hoisted(() => vi.fn());
const echo = vi.hoisted(() => ({
    options: null as Record<string, unknown> | null,
    channel: '',
    listener: null as ((event: unknown) => void) | null,
    stateChange: null as ((state: { current: string }) => void) | null,
    disconnect: vi.fn(),
}));

vi.mock('@focus/api-client', () => ({ api, setSocketId, isApiError: () => false }));
vi.mock('pusher-js', () => ({ default: class {} }));
vi.mock('laravel-echo', () => ({
    default: class {
        connector = {
            pusher: {
                connection: {
                    bind: (_: string, handler: (state: { current: string }) => void) => (echo.stateChange = handler),
                },
            },
        };
        constructor(options: Record<string, unknown>) {
            echo.options = options;
        }
        socketId = () => '123.456';
        private(name: string) {
            echo.channel = name;
            return {
                listen: (_: string, handler: (event: unknown) => void) => {
                    echo.listener = handler;
                },
            };
        }
        disconnect = echo.disconnect;
    },
}));

describe('live updates', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        setActivePinia(createPinia());
        echo.options = null;
        echo.listener = null;
        echo.disconnect.mockReset();
        setSocketId.mockReset();
    });

    afterEach(() => vi.useRealTimers());

    it('stays off and loads no socket code when the server has none', async () => {
        api.v2.live.config.mockResolvedValue({ enabled: false });
        const live = useLiveStore();

        await live.start();

        expect(live.status).toBe('off');
        expect(echo.options).toBeNull();
    });

    it('joins only the given private channel and refreshes changed areas once', async () => {
        api.v2.live.config.mockResolvedValue({
            enabled: true,
            key: 'k',
            host: '127.0.0.1',
            port: 8080,
            scheme: 'http',
            channel: 'users.7',
        });
        const live = useLiveStore();
        const invalidate = vi.fn().mockResolvedValue(undefined);
        const sync = vi.fn().mockResolvedValue(undefined);
        useDashboardStore().invalidate = invalidate;
        useTimerStore().sync = sync;

        await live.start();
        echo.stateChange?.({ current: 'connected' });
        echo.listener?.({ areas: ['tasks', 'timer'] });
        echo.listener?.({ areas: ['tasks', 'unknown'] });
        await vi.advanceTimersByTimeAsync(300);

        expect(echo.channel).toBe('users.7');
        expect(live.status).toBe('live');
        expect(setSocketId).toHaveBeenCalledWith('123.456');
        expect(live.versions.tasks).toBe(1);
        expect(live.versions.money).toBe(0);
        expect(sync).toHaveBeenCalledOnce();
        expect(invalidate).toHaveBeenCalledOnce();
    });

    it('disconnects and forgets the socket on stop', async () => {
        api.v2.live.config.mockResolvedValue({
            enabled: true,
            key: 'k',
            host: 'h',
            port: 1,
            scheme: 'https',
            channel: 'users.1',
        });
        const live = useLiveStore();
        await live.start();

        live.stop();

        expect(echo.disconnect).toHaveBeenCalledOnce();
        expect(setSocketId).toHaveBeenLastCalledWith(null);
        expect(live.status).toBe('off');
        expect(echo.options?.forceTLS).toBe(true);
    });
});
