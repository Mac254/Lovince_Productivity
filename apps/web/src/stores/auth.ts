import { api, isApiError } from '@focus/api-client';
import type { Access, AuthSession, LoginInput, Me, RegisterInput, User } from '@focus/types';
import { opensPage } from '@/lib/access';
import { setDayTimeZone } from '@/lib/dates';
import { claimDevice } from '@/lib/deviceAccount';

export const useAuthStore = defineStore('auth', () => {
    const user = ref<User | null>(null);
    const session = ref<AuthSession | null>(null);
    const access = ref<Access | null>(null);
    const changedAccount = ref(false);
    const resolved = ref(false);
    const settings = useSettingsStore();

    const isAuthenticated = computed(() => user.value !== null);
    const permissions = computed(() => new Set(access.value?.permissions));
    const mustChangePassword = computed(() => access.value?.must_change_password ?? false);
    const can = (permission: string) => permissions.value.has(permission);
    const opens = (page: string) => opensPage(page, can);

    function dropPreviousAccount(): void {
        useOutboxStore().clear();
        useTimerStore().forget();
        settings.discardUnsaved();
        useGoalsStore().reset();
        useDashboardStore().reset();
    }

    function apply(me: Me): void {
        changedAccount.value = claimDevice(me.user.id).changedAccount;
        if (changedAccount.value) dropPreviousAccount();
        access.value = me.access;
        user.value = me.user;
        session.value = me.session;
        setDayTimeZone(me.session.timezone);
        settings.hydrate(me.settings);
        resolved.value = true;
    }

    async function resolve(): Promise<void> {
        if (resolved.value) return;
        try {
            apply(await api.auth.me());
        } catch (error) {
            if (!isApiError(error) || error.kind !== 'unauthorized') throw error;
            clear();
        }
    }

    async function refresh(): Promise<void> {
        apply(await api.auth.me());
    }

    async function login(input: LoginInput): Promise<void> {
        apply(await api.auth.login(input));
    }

    async function register(input: RegisterInput): Promise<boolean> {
        const me = await api.auth.register(input);
        if (me) apply(me);
        return me !== null;
    }

    async function logout(): Promise<void> {
        try {
            await api.auth.logout();
        } finally {
            clear();
        }
    }

    function clear(): void {
        user.value = null;
        session.value = null;
        access.value = null;
        settings.signOut();
        resolved.value = true;
    }

    return {
        user,
        session,
        access,
        changedAccount,
        isAuthenticated,
        mustChangePassword,
        can,
        opens,
        resolve,
        refresh,
        login,
        register,
        logout,
        clear,
    };
});
