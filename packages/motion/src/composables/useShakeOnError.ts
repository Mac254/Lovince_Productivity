import { shake } from '@lovince/motion/feedback';
import { nextTick, watch, type Ref, type WatchSource } from 'vue';
import { prefersReducedMotion } from '../presets/motion';

const CONTROL = '[aria-invalid="true"], input, textarea, select, button, [role="combobox"]';

export function shakeField(el: Element | null | undefined): void {
    if (!prefersReducedMotion()) shake(el);
}

export function useShakeOnError(root: Readonly<Ref<HTMLElement | null>>, error: WatchSource<string | undefined>): void {
    watch(error, async (now, before) => {
        if (!now || before) return;
        await nextTick();
        shakeField(root.value?.querySelector(CONTROL) ?? root.value);
    });
}
