import type { MediaAsset, Viewer } from '@lovince/motion/primitives/viewer';
import { onBeforeUnmount, watch, type Ref } from 'vue';

export type { MediaAsset };

export function useViewer(dialog: Readonly<Ref<HTMLDialogElement | null>>, items: () => readonly MediaAsset[]) {
    let viewer: Viewer | null = null;
    let run = 0;

    watch(
        [() => dialog.value, items],
        async ([el, list]) => {
            const current = ++run;
            viewer?.destroy();
            viewer = null;
            if (!el || list.length === 0) return;
            const { createViewer } = await import('@lovince/motion/primitives/viewer');
            if (current === run) viewer = createViewer({ dialog: el, items: list });
        },
        { flush: 'post', immediate: true },
    );

    onBeforeUnmount(() => {
        run++;
        viewer?.destroy();
    });

    return {
        open: (index: number, from?: HTMLElement | null) => viewer?.open(index, from) ?? Promise.resolve(),
    };
}
