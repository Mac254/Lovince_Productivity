export function useTabQuery<T extends string>(values: readonly T[], fallback: T, key = 'tab', keepFallback = false) {
    const route = useRoute();
    const router = useRouter();

    return computed<T>({
        get: () => {
            const tab = route.query[key];
            return typeof tab === 'string' && values.includes(tab as T) ? (tab as T) : fallback;
        },
        set: (tab) =>
            void router.replace({
                query: { ...route.query, [key]: tab === fallback && !keepFallback ? undefined : tab },
            }),
    });
}
