import { onBeforeUnmount, ref } from 'vue';

const QUERY = '(max-width: 39.999rem)';

export function useCompact() {
    const media = typeof window === 'undefined' ? null : window.matchMedia(QUERY);
    const compact = ref(media?.matches ?? false);
    const update = (event: MediaQueryListEvent): void => {
        compact.value = event.matches;
    };
    media?.addEventListener('change', update);
    onBeforeUnmount(() => media?.removeEventListener('change', update));
    return compact;
}
