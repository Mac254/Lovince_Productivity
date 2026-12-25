import type { Ref } from 'vue';
import { usePrimitive } from './usePrimitive';

export function useFrame(root: Readonly<Ref<HTMLElement | null>>): void {
    usePrimitive(root, async () => {
        const { frame } = await import('@lovince/motion/primitives/frame');
        return (el) => frame(el);
    });
}
