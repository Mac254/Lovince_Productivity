import type { Cleanup } from '@lovince/motion';
import { onBeforeUnmount, watch, type Ref } from 'vue';

type Primitive = (root: HTMLElement) => Cleanup;

export function usePrimitive(root: Readonly<Ref<HTMLElement | null>>, load: () => Promise<Primitive | null>): void {
    let stop: Cleanup | null = null;
    let run = 0;

    async function start(el: HTMLElement | null): Promise<void> {
        const current = ++run;
        stop?.();
        stop = null;
        if (!el) return;
        const primitive = await load().catch(() => null);
        if (current !== run || !primitive || root.value !== el) return;
        stop = primitive(el);
    }

    watch(() => root.value, start, { flush: 'post', immediate: true });
    onBeforeUnmount(() => {
        run++;
        stop?.();
    });
}
