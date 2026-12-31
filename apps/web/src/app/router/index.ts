import { isApiError } from '@focus/api-client';
import { canTransitionRoutes, routeDirection, viewTransition } from '@focus/motion';
import { nextTick } from 'vue';
import { createRouter, createWebHistory, START_LOCATION, type RouteLocationNormalized } from 'vue-router';
import { homePage } from '@/lib/navigation';
import UnavailablePage from '@/pages/UnavailablePage.vue';
import { clearReloadGuard, isChunkLoadError, reloadOnce } from '@/lib/chunkReload';

function errorKind(error: unknown): string {
    if (isChunkLoadError(error)) return 'update';
    return isApiError(error) ? error.kind : 'unknown';
}

declare module 'vue-router' {
    interface RouteMeta {
        guest?: boolean;
        title?: string;
    }
}

export const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/login',
            name: 'login',
            component: () => import('@/pages/LoginPage.vue'),
            meta: { guest: true, title: 'Sign in' },
        },
        {
            path: '/register',
            name: 'register',
            component: () => import('@/pages/RegisterPage.vue'),
            meta: { guest: true, title: 'Create an account' },
        },
        {
            path: '/new-password',
            name: 'new-password',
            component: () => import('@/pages/NewPasswordPage.vue'),
            meta: { title: 'Choose a password' },
        },
        {
            path: '/',
            component: () => import('@/layouts/AppLayout.vue'),
            children: [
                {
                    path: '',
                    name: 'dashboard',
                    component: () => import('@/pages/DashboardPage.vue'),
                    meta: { title: 'Dashboard' },
                },
                {
                    path: 'today',
                    name: 'today',
                    component: () => import('@/pages/TodayPage.vue'),
                    meta: { title: 'Today' },
                },
                {
                    path: 'tasks',
                    name: 'tasks',
                    component: () => import('@/pages/TasksPage.vue'),
                    meta: { title: 'Tasks' },
                },
                {
                    path: 'goals',
                    name: 'goals',
                    component: () => import('@/pages/GoalsPage.vue'),
                    meta: { title: 'Life goals' },
                },
                {
                    path: 'tasks/:id(\\d+)',
                    name: 'task-detail',
                    component: () => import('@/pages/TaskDetailPage.vue'),
                    meta: { title: 'Task' },
                },
                {
                    path: 'goals/:id(\\d+)',
                    name: 'goal-detail',
                    component: () => import('@/pages/GoalDetailPage.vue'),
                    meta: { title: 'Goal' },
                },
                {
                    path: 'schedules',
                    name: 'schedules',
                    component: () => import('@/pages/SchedulesPage.vue'),
                    meta: { title: 'Schedules' },
                },
                {
                    path: 'suggestions',
                    name: 'suggestions',
                    component: () => import('@/pages/SuggestionsPage.vue'),
                    meta: { title: 'Suggestions' },
                },
                {
                    path: 'types',
                    name: 'types',
                    component: () => import('@/pages/TaskTypesPage.vue'),
                    meta: { title: 'Types' },
                },
                {
                    path: 'blockers',
                    name: 'blockers',
                    component: () => import('@/pages/BlockersPage.vue'),
                    meta: { title: 'Blockers' },
                },
                {
                    path: 'achievements',
                    name: 'achievements',
                    component: () => import('@/pages/AchievementsPage.vue'),
                    meta: { title: 'Achievements' },
                },
                {
                    path: 'chat',
                    name: 'chat',
                    component: () => import('@/pages/ChatPage.vue'),
                    meta: { title: 'Chat' },
                },
                {
                    path: 'time',
                    name: 'time',
                    component: () => import('@/pages/TimePage.vue'),
                    meta: { title: 'Time' },
                },
                {
                    path: 'habits',
                    name: 'habits',
                    component: () => import('@/pages/HabitsPage.vue'),
                    meta: { title: 'Habits' },
                },
                {
                    path: 'books',
                    name: 'books',
                    component: () => import('@/pages/BooksPage.vue'),
                    props: { kind: 'book' },
                    meta: { title: 'Books' },
                },
                {
                    path: 'podcasts',
                    name: 'podcasts',
                    component: () => import('@/pages/BooksPage.vue'),
                    props: { kind: 'podcast' },
                    meta: { title: 'Podcasts' },
                },
                {
                    path: 'podcasts/:id(\\d+)',
                    name: 'podcast-detail',
                    component: () => import('@/pages/BookDetailPage.vue'),
                    meta: { title: 'Podcast' },
                },
                {
                    path: 'books/:id(\\d+)',
                    name: 'book-detail',
                    component: () => import('@/pages/BookDetailPage.vue'),
                    meta: { title: 'Book' },
                },
                {
                    path: 'roadmap',
                    name: 'roadmap',
                    component: () => import('@/pages/RoadmapPage.vue'),
                    meta: { title: 'Money roadmap' },
                },
                {
                    path: 'metrics',
                    name: 'metrics',
                    component: () => import('@/pages/MetricsPage.vue'),
                    meta: { title: 'Metrics' },
                },
                {
                    path: 'reports',
                    name: 'reports',
                    component: () => import('@/pages/ReportsPage.vue'),
                    meta: { title: 'Reports' },
                },
                {
                    path: 'reports/:date(\\d{4}-\\d{2}-\\d{2})',
                    name: 'report-detail',
                    component: () => import('@/pages/ReportDetailPage.vue'),
                    meta: { title: 'Report' },
                },
                {
                    path: 'review/:period(month|year)?/:start(\\d{4}-\\d{2}-\\d{2})?',
                    name: 'review',
                    component: () => import('@/pages/ReviewPage.vue'),
                    meta: { title: 'Review' },
                },
                {
                    path: 'money',
                    name: 'accounting',
                    component: () => import('@/pages/MoneyOverviewPage.vue'),
                    meta: { title: 'Money' },
                },
                {
                    path: 'money/transactions',
                    name: 'transactions',
                    component: () => import('@/pages/MoneyTransactionsPage.vue'),
                    meta: { title: 'Transactions' },
                },
                {
                    path: 'money/accounts/:id(\\d+)',
                    name: 'financial-account-detail',
                    component: () => import('@/pages/MoneyAccountDetailPage.vue'),
                    meta: { title: 'Account' },
                },
                {
                    path: 'money/accounts',
                    name: 'financial-accounts',
                    component: () => import('@/pages/MoneyAccountsPage.vue'),
                    meta: { title: 'Accounts' },
                },
                {
                    path: 'money/budgets',
                    name: 'budgets',
                    component: () => import('@/pages/MoneyBudgetsPage.vue'),
                    meta: { title: 'Budgets' },
                },
                {
                    path: 'money/goals',
                    name: 'money-goals',
                    component: () => import('@/pages/MoneyGoalsPage.vue'),
                    meta: { title: 'Savings goals' },
                },
                {
                    path: 'money/rules',
                    name: 'money-rules',
                    component: () => import('@/pages/MoneyRulesPage.vue'),
                    meta: { title: 'Rules' },
                },
                {
                    path: 'money/recurring',
                    name: 'recurring',
                    component: () => import('@/pages/MoneyRecurringPage.vue'),
                    meta: { title: 'Recurring' },
                },
                {
                    path: 'money/reports',
                    name: 'financial-reports',
                    component: () => import('@/pages/MoneyReportsPage.vue'),
                    meta: { title: 'Statements' },
                },
                {
                    path: 'journal',
                    name: 'journal',
                    component: () => import('@/pages/JournalPage.vue'),
                    meta: { title: 'Journal' },
                },
                {
                    path: 'account',
                    name: 'account',
                    redirect: (to) => ({
                        name: 'dashboard',
                        query: { settings: typeof to.query.tab === 'string' ? to.query.tab : 'account' },
                    }),
                },
                {
                    path: 'users',
                    name: 'users',
                    component: () => import('@/pages/UsersPage.vue'),
                    meta: { title: 'Users' },
                },
                {
                    path: 'users/:id(\\d+)',
                    name: 'user-detail',
                    component: () => import('@/pages/UserDetailPage.vue'),
                    meta: { title: 'User' },
                },
                {
                    path: 'roles',
                    name: 'roles',
                    component: () => import('@/pages/RolesPage.vue'),
                    meta: { title: 'Roles' },
                },
                {
                    path: 'activity',
                    name: 'activity',
                    component: () => import('@/pages/ActivityPage.vue'),
                    meta: { title: 'Activity' },
                },
                {
                    path: 'resource-use',
                    name: 'resource-use',
                    component: () => import('@/pages/ResourceUsePage.vue'),
                    meta: { title: 'Resource use' },
                },
                {
                    path: 'no-access',
                    name: 'no-access',
                    component: () => import('@/pages/NoAccessPage.vue'),
                    meta: { title: 'No access' },
                },
            ],
        },
        {
            path: '/focus',
            name: 'focus',
            component: () => import('@/pages/FocusClockPage.vue'),
            meta: { title: 'Focus clock' },
        },
        {
            path: '/unavailable',
            name: 'unavailable',
            component: UnavailablePage,
            meta: { title: 'Can’t reach LovinceTracker' },
        },
        {
            path: '/:pathMatch(.*)*',
            name: 'not-found',
            component: () => import('@/pages/NotFoundPage.vue'),
            meta: { title: 'Not found' },
        },
    ],
    scrollBehavior: (to, from, saved) => saved ?? (to.path === from.path ? false : { top: 0 }),
});

const PUBLIC_ROUTES = new Set(['not-found', 'unavailable']);

router.beforeEach(async (to, from) => {
    if (to.name === 'unavailable') return true;

    const auth = useAuthStore();
    try {
        await auth.resolve();
    } catch (error) {
        // The API answered with an error or not at all: explain it instead of a blank page.
        return { name: 'unavailable', query: { reason: errorKind(error), redirect: to.fullPath } };
    }

    const startPage = homePage(usePreferencesStore().prefs.startPage, auth.opens);
    if (to.meta.guest) return auth.isAuthenticated ? { name: startPage } : true;
    if (!PUBLIC_ROUTES.has(String(to.name)) && !auth.isAuthenticated) {
        return { name: 'login', query: to.fullPath !== '/' ? { redirect: to.fullPath } : {} };
    }
    if (auth.isAuthenticated && auth.mustChangePassword !== (to.name === 'new-password')) {
        if (auth.mustChangePassword) return { name: 'new-password', query: { redirect: to.fullPath } };
        return { name: startPage };
    }
    if (
        to.name === 'dashboard' &&
        (from === START_LOCATION ||
            from.name === 'login' ||
            from.name === 'register' ||
            from.name === 'new-password') &&
        startPage !== 'dashboard'
    ) {
        return { name: startPage };
    }
    if (auth.isAuthenticated && !auth.opens(String(to.name))) {
        return to.name === 'dashboard' ? { name: startPage } : { name: 'no-access' };
    }
    return true;
});

router.onError((error, to) => {
    if (import.meta.env.DEV) console.error('[router]', error);
    if (to.name === 'unavailable') return;
    if (isChunkLoadError(error) && reloadOnce(to.fullPath)) return;
    void router.replace({ name: 'unavailable', query: { reason: errorKind(error), redirect: to.fullPath } });
});

router.afterEach((to) => {
    if (to.name !== 'unavailable') clearReloadGuard();
    const title = to.meta.title ? `${to.meta.title} · LovinceTracker` : 'LovinceTracker';
    useTimerStore().baseTitle = title;
    document.title = title;
});

const changesPage = (to: RouteLocationNormalized, from: RouteLocationNormalized) =>
    from !== START_LOCATION && to.path !== from.path;

let finishTransition: (() => void) | null = null;
const settleTransition = () => {
    finishTransition?.();
    finishTransition = null;
};

router.beforeResolve((to, from) => {
    settleTransition();
    if (!changesPage(to, from) || !canTransitionRoutes()) return;
    return new Promise<void>((proceed) => {
        void viewTransition(
            () =>
                new Promise<void>((finished) => {
                    finishTransition = finished;
                    proceed();
                }),
            { direction: routeDirection(to, from) },
        ).catch(() => proceed());
    });
});

router.afterEach(async (to, from, failure) => {
    await nextTick();
    settleTransition();
    if (!failure && changesPage(to, from) && to.name !== 'unavailable') {
        document.getElementById('main')?.focus({ preventScroll: true });
    }
});
