import { api, errorMessage } from '@focus/api-client';
import type { DashboardWidgetName, DashboardWidgets } from '@focus/types';

type Loaded = { [K in DashboardWidgetName]?: DashboardWidgets[K] };

export const useDashboardWidgetsStore = defineStore('dashboardWidgets', () => {
    const data = shallowRef<Loaded>({});
    const loading = ref(new Set<DashboardWidgetName>());
    const errors = ref<Partial<Record<DashboardWidgetName, string>>>({});
    const requests = new Map<DashboardWidgetName, AbortController>();
    const wanted = new Set<DashboardWidgetName>();
    let viewers = 0;

    async function load<K extends DashboardWidgetName>(name: K): Promise<void> {
        wanted.add(name);
        requests.get(name)?.abort();
        const controller = new AbortController();
        requests.set(name, controller);
        loading.value = new Set(loading.value).add(name);
        errors.value = { ...errors.value, [name]: undefined };
        try {
            const value = await api.v2.dashboard.widget(name, { signal: controller.signal });
            data.value = { ...data.value, [name]: value };
        } catch (e) {
            if (!controller.signal.aborted) errors.value = { ...errors.value, [name]: errorMessage(e, 'Could not load this part.') };
        } finally {
            if (requests.get(name) === controller) {
                requests.delete(name);
                const next = new Set(loading.value);
                next.delete(name);
                loading.value = next;
            }
        }
    }

    function ensure(name: DashboardWidgetName): Promise<void> {
        return data.value[name] || loading.value.has(name) ? Promise.resolve() : load(name);
    }

    function invalidate(): Promise<void> {
        if (viewers === 0) {
            data.value = {};
            return Promise.resolve();
        }
        return Promise.all([...wanted].map((name) => load(name))).then(() => undefined);
    }

    function attach(): () => void {
        viewers++;
        return () => {
            viewers = Math.max(0, viewers - 1);
            if (viewers === 0) {
                requests.forEach((controller) => controller.abort());
                requests.clear();
            }
        };
    }

    function reset(): void {
        requests.forEach((controller) => controller.abort());
        requests.clear();
        wanted.clear();
        data.value = {};
        errors.value = {};
    }

    return { data, loading, errors, load, ensure, invalidate, attach, reset };
});
