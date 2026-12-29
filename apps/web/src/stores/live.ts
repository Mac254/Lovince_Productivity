import { api, setSocketId } from '@focus/api-client';
import type { LiveArea, RecordsChangedEvent } from '@focus/types';
import type Echo from 'laravel-echo';

type Status = 'off' | 'connecting' | 'live' | 'offline';

const REFRESH_DELAY_MS = 300;

export const useLiveStore = defineStore('live', () => {
    const status = ref<Status>('off');
    const versions = reactive<Record<LiveArea, number>>({
        tasks: 0,
        goals: 0,
        planner: 0,
        money: 0,
        journal: 0,
        timer: 0,
    });

    let echo: Echo<'reverb'> | null = null;
    let starting = false;
    let pending = new Set<LiveArea>();
    let flushTimer: number | undefined;

    function apply(): void {
        const areas = pending;
        pending = new Set();
        for (const area of areas) versions[area]++;
        if (areas.has('timer')) void useTimerStore().sync();
        if (areas.has('goals') && useGoalsStore().loaded) void useGoalsStore().load(true);
        if ([...areas].some((area) => area !== 'timer')) void useDashboardStore().invalidate();
    }

    function received(event: RecordsChangedEvent): void {
        for (const area of event.areas) if (area in versions) pending.add(area);
        window.clearTimeout(flushTimer);
        flushTimer = window.setTimeout(apply, REFRESH_DELAY_MS);
    }

    async function start(): Promise<void> {
        if (echo || starting || typeof window === 'undefined') return;
        starting = true;
        try {
            const config = await api.v2.live.config();
            if (!config.enabled) return;
            status.value = 'connecting';
            const [{ default: EchoClient }, { default: Pusher }] = await Promise.all([
                import('laravel-echo'),
                import('pusher-js'),
            ]);
            const client = new EchoClient<'reverb'>({
                broadcaster: 'reverb',
                Pusher,
                key: config.key,
                wsHost: config.host,
                wsPort: config.port,
                wssPort: config.port,
                forceTLS: config.scheme === 'https',
                enabledTransports: ['ws', 'wss'],
                authorizer: (channel: { name: string }) => ({
                    authorize: (
                        socketId: string,
                        done: (error: Error | null, data: { auth: string } | null) => void,
                    ) => {
                        api.v2.live
                            .authorize(socketId, channel.name)
                            .then((data) => done(null, data))
                            .catch((error: unknown) =>
                                done(error instanceof Error ? error : new Error('denied'), null),
                            );
                    },
                }),
            });
            client.connector.pusher.connection.bind('state_change', ({ current }: { current: string }) => {
                status.value = current === 'connected' ? 'live' : current === 'connecting' ? 'connecting' : 'offline';
                setSocketId(current === 'connected' ? (client.socketId() ?? null) : null);
            });
            client.private(config.channel).listen('.records.changed', received);
            echo = client;
        } catch {
            status.value = 'off';
        } finally {
            starting = false;
        }
    }

    function stop(): void {
        window.clearTimeout(flushTimer);
        pending = new Set();
        echo?.disconnect();
        echo = null;
        setSocketId(null);
        status.value = 'off';
    }

    return { status, versions, start, stop };
});
