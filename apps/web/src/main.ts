import './styles/app.css';
import { onUnauthorized } from '@focus/api-client';
import { preloadKinetic } from '@focus/motion';
import App from './App.vue';
import { router } from './app/router';
import { onAccountChangedElsewhere } from './lib/deviceAccount';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
usePreferencesStore(pinia);
app.use(router);

onUnauthorized(() => {
    const auth = useAuthStore(pinia);
    if (!auth.isAuthenticated) return;
    auth.clear();
    useGoalsStore(pinia).reset();
    useDashboardStore(pinia).reset();
    if (router.currentRoute.value.name !== 'login') {
        void router.replace({ name: 'login', query: { redirect: router.currentRoute.value.fullPath } });
    }
});

onAccountChangedElsewhere(
    () => useAuthStore(pinia).user?.id ?? null,
    () => window.location.reload(),
);

preloadKinetic();
app.mount('#app');

if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => undefined);
    });
}
