import { api, errorMessage } from '@focus/api-client';
import type { DashboardLayoutItem, DashboardTile } from '@focus/types';

const SAVE_DELAY_MS = 600;

export function useDashboardLayout() {
    const toast = useToast();
    const widgets = ref<DashboardLayoutItem[]>([]);
    const customised = ref(false);
    const ready = ref(false);
    let timer: ReturnType<typeof setTimeout> | undefined;
    const controller = new AbortController();

    onMounted(async () => {
        try {
            const layout = await api.v2.dashboard.layout({ signal: controller.signal });
            widgets.value = layout.widgets;
            customised.value = layout.customised;
        } catch (e) {
            if (!controller.signal.aborted) toast.error(errorMessage(e, 'Could not load your dashboard layout.'));
        } finally {
            ready.value = true;
        }
    });

    onBeforeUnmount(() => {
        controller.abort();
        if (timer) {
            clearTimeout(timer);
            void persist();
        }
    });

    async function persist(): Promise<void> {
        timer = undefined;
        try {
            const layout = await api.v2.dashboard.saveLayout(widgets.value);
            customised.value = layout.customised;
        } catch (e) {
            toast.error(errorMessage(e, 'Could not save your layout.'));
        }
    }

    function changed(): void {
        customised.value = true;
        if (timer) clearTimeout(timer);
        timer = setTimeout(persist, SAVE_DELAY_MS);
    }

    function move(id: DashboardTile, to: number): void {
        const list = [...widgets.value];
        const from = list.findIndex((w) => w.id === id);
        if (from < 0 || to < 0 || to >= list.length || from === to) return;
        const [item] = list.splice(from, 1);
        if (!item) return;
        list.splice(to, 0, item);
        widgets.value = list;
        changed();
    }

    function update(id: DashboardTile, patch: Partial<Omit<DashboardLayoutItem, 'id'>>): void {
        widgets.value = widgets.value.map((w) => (w.id === id ? { ...w, ...patch } : w));
        changed();
    }

    async function reset(): Promise<void> {
        if (timer) clearTimeout(timer);
        timer = undefined;
        try {
            const layout = await api.v2.dashboard.resetLayout();
            widgets.value = layout.widgets;
            customised.value = false;
        } catch (e) {
            toast.error(errorMessage(e, 'Could not reset your layout.'));
        }
    }

    const auth = useAuthStore();
    const allowed = (id: string): boolean => id !== 'money' || auth.can('accounting.view');
    const visible = computed(() => widgets.value.filter((w) => !w.hidden && allowed(w.id)));
    const hidden = computed(() => widgets.value.filter((w) => w.hidden && allowed(w.id)));

    return { widgets, visible, hidden, customised, ready, move, update, reset };
}
