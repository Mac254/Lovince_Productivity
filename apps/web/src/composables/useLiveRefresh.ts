import type { LiveArea } from '@focus/types';

export function useLiveRefresh(areas: LiveArea[], refresh: () => unknown): void {
    const live = useLiveStore();
    watch(
        () => areas.map((area) => live.versions[area]).join(':'),
        () => void refresh(),
    );
}
