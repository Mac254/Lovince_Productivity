import type { Ref } from 'vue';
import { prefersReducedMotion } from '../presets/motion';
import { usePrimitive } from './usePrimitive';

export function useSpotlight(root: Readonly<Ref<HTMLElement | null>>): void {
    usePrimitive(root, async () => {
        if (prefersReducedMotion()) return null;
        const { spotlight } = await import('@lovince/motion/primitives/spotlight');
        return (el) => spotlight(el);
    });
}
