import type { Ref } from 'vue';

export function useWhenVisible(target: Ref<HTMLElement | null>, run: () => void, eager = false): void {
    let observer: IntersectionObserver | null = null;

    function stop(): void {
        observer?.disconnect();
        observer = null;
    }

    onMounted(() => {
        if (eager || typeof IntersectionObserver === 'undefined' || !target.value) {
            run();
            return;
        }
        observer = new IntersectionObserver(
            (entries) => {
                if (!entries.some((entry) => entry.isIntersecting)) return;
                stop();
                run();
            },
            { rootMargin: '200px 0px' },
        );
        observer.observe(target.value);
    });
    onBeforeUnmount(stop);
}
