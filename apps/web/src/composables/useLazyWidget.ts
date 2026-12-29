import type { DashboardWidgetName, DashboardWidgets } from '@focus/types';
import type { Ref } from 'vue';

export function useLazyWidget<K extends DashboardWidgetName>(name: K, target: Ref<HTMLElement | null>, eager = false) {
    const store = useDashboardWidgetsStore();
    useWhenVisible(target, () => void store.ensure(name), eager);

    return {
        data: computed(() => store.data[name] as DashboardWidgets[K] | undefined),
        loading: computed(() => store.loading.has(name)),
        error: computed(() => store.errors[name] ?? null),
        retry: () => store.load(name),
    };
}
