import { api, errorMessage } from '@focus/api-client';
import type { Dashboard } from '@focus/types';
import { todayIso } from '@/lib/dates';

export const useDashboardStore = defineStore('dashboard', () => {
    const data = shallowRef<Dashboard | null>(null);
    const loading = ref(false);
    const error = ref<string | null>(null);
    const auth = useAuthStore();
    let stale = false;
    let viewers = 0;
    let inflight: Promise<void> | null = null;

    function load(): Promise<void> {
        if (!auth.can('dashboard.view')) return Promise.resolve();
        inflight ??= (async () => {
            loading.value = true;
            error.value = null;
            try {
                data.value = await api.dashboard.get();
                stale = false;
            } catch (e) {
                error.value = errorMessage(e, 'Could not load your dashboard.');
            } finally {
                loading.value = false;
                inflight = null;
            }
        })();
        return inflight;
    }

    function ensure(): Promise<void> {
        const usable = data.value && !stale && data.value.date === todayIso();
        return usable ? Promise.resolve() : load();
    }

    function invalidate(): Promise<void> {
        stale = true;
        void useDashboardWidgetsStore().invalidate();
        return viewers > 0 ? load() : Promise.resolve();
    }

    function attach(): () => void {
        viewers++;
        void ensure();
        return () => {
            viewers = Math.max(0, viewers - 1);
        };
    }

    function reset(): void {
        useDashboardWidgetsStore().reset();
        data.value = null;
        stale = false;
    }

    return { data, loading, error, load, ensure, invalidate, attach, reset };
});
