<script setup lang="ts">
import { todayIso } from '@/lib/dates';

const auth = useAuthStore();
const dashboard = useDashboard();
const goals = useGoalsStore();
const router = useRouter();
const route = useRoute();
const settingsLink = computed(() => ({ query: { ...route.query, settings: 'account' } }));
const toast = useToast();
const timer = useTimerStore();
const preferences = usePreferencesStore();
const outbox = useOutboxStore();
const live = useLiveStore();
const nextTheme = computed(() => (preferences.resolved === 'dark' ? 'light' : 'dark'));
const themeOptions = [
    { value: 'dark' as const, label: 'Dark theme', icon: 'moon' as const },
    { value: 'light' as const, label: 'Light theme', icon: 'sun' as const },
    { value: 'system' as const, label: 'Match your device', icon: 'monitor' as const },
];
const streak = computed(() => dashboard.data?.streak ?? null);
const streakLabel = computed(() => {
    if (!streak.value) return '';
    const days = `${streak.value.current}-day streak`;
    if (!streak.value.current) return 'No streak yet. Finish a task, log work or focus to start one';
    return streak.value.active_today ? `${days}, active today` : `${days}. Do something today to keep it`;
});

const SIDEBAR_KEY = 'focus.sidebar-collapsed';
const sidebarCollapsed = ref(readSidebarCollapsed());
function readSidebarCollapsed(): boolean {
    try {
        return localStorage.getItem(SIDEBAR_KEY) === '1';
    } catch {
        return false;
    }
}
watch(sidebarCollapsed, (collapsed) => {
    try {
        localStorage.setItem(SIDEBAR_KEY, collapsed ? '1' : '0');
    } catch {
        /* The sidebar still toggles; it just won't be remembered. */
    }
});

const drawerOpen = ref(false);
const quickTaskOpen = ref(false);
const paletteOpen = ref(false);
const shortcut = typeof navigator !== 'undefined' && /mac/i.test(navigator.platform) ? '⌘K' : 'Ctrl+K';

function onShortcut(event: KeyboardEvent): void {
    if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 'k') return;
    event.preventDefault();
    paletteOpen.value = !paletteOpen.value;
}

let dayCheck: number | undefined;
function refreshOnNewDay(): void {
    if (dashboard.data && dashboard.data.date !== todayIso() && !dashboard.loading) void dashboard.invalidate();
}

onMounted(() => {
    window.addEventListener('keydown', onShortcut);
    dayCheck = window.setInterval(refreshOnNewDay, 60_000);
    void live.start();
    void syncOutbox().then((synced) => {
        if (synced) void dashboard.invalidate();
    });
});
onUnmounted(() => {
    window.removeEventListener('keydown', onShortcut);
    window.clearInterval(dayCheck);
    live.stop();
});
useReminders();
async function syncOutbox(): Promise<number> {
    if (!outbox.pending.length) return 0;
    const synced = await outbox.flush();
    if (synced) toast.success(synced === 1 ? 'Synced 1 change' : `Synced ${synced} changes`);
    const stale = outbox.takeConflicts();
    if (stale.length) {
        toast.info(
            stale.length === 1
                ? `“${stale[0]}” was changed elsewhere, so your offline change was not applied.`
                : `${stale.length} tasks were changed elsewhere, so your offline changes to them were not applied.`,
        );
    }
    return synced;
}

const online = useOnline(() => {
    void timer.flush();
    void syncOutbox().finally(() => dashboard.invalidate());
    toast.success('Back online');
});

const signOutOpen = ref(false);

function requestSignOut(): void {
    if (outbox.pending.length) signOutOpen.value = true;
    else void signOut();
}

async function signOut(): Promise<void> {
    signOutOpen.value = false;
    try {
        await auth.logout();
    } catch {
        toast.error('Sign-out could not reach the server; your local session was cleared.');
    }
    dashboard.reset();
    goals.reset();
    outbox.clear();
    await router.replace({ name: 'login' });
}

const accountMenu = [
    { label: 'Settings', icon: 'user' as const, onSelect: () => router.push(settingsLink.value) },
    {
        label: 'Focus timer',
        icon: 'clock' as const,
        onSelect: () => router.push({ name: 'focus', query: { mode: 'timer' } }),
    },
    { label: 'Sign out', icon: 'logout' as const, onSelect: requestSignOut },
];

function onQuickTaskSaved(): void {
    goals.reset();
    void dashboard.invalidate();
}

const plain = new Set(['chat', 'users', 'user-detail', 'roles', 'activity', 'resource-use']);
</script>

<template>
    <a
        href="#main"
        class="fixed top-3 left-3 z-(--z-skip) -translate-y-24 rounded-full bg-highlight px-4 py-2 font-semibold text-highlight-ink focus:translate-y-0"
    >
        Skip to content
    </a>

    <aside
        :class="[
            'fixed inset-y-0 left-0 z-(--z-nav) hidden flex-col gap-8 overflow-x-hidden overflow-y-auto border-r border-chrome-border bg-chrome py-6 lg:flex',
            sidebarCollapsed ? 'w-(--sidebar-collapsed-width) px-3' : 'w-(--sidebar-width) px-4',
        ]"
    >
        <div :class="['flex items-center gap-2', sidebarCollapsed ? 'flex-col' : 'justify-between']">
            <RouterLink
                :to="{ name: 'dashboard' }"
                :aria-label="sidebarCollapsed ? 'LovinceTracker' : undefined"
                class="group flex min-w-0 items-center gap-3 rounded-md text-chrome-fg"
            >
                <BrandMark />
                <span v-if="!sidebarCollapsed" class="truncate font-display text-title font-semibold tracking-tight"
                    >LovinceTracker</span
                >
            </RouterLink>
            <Tooltip :label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'" side="right">
                <button
                    type="button"
                    :aria-label="sidebarCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
                    :aria-expanded="!sidebarCollapsed"
                    class="group inline-flex size-(--control-sm) shrink-0 items-center justify-center rounded-md text-chrome-fg-muted transition-colors duration-(--duration-fast) hover:bg-chrome-hover hover:text-chrome-fg"
                    @click="sidebarCollapsed = !sidebarCollapsed"
                >
                    <Icon :name="sidebarCollapsed ? 'chevron-right' : 'chevron-left'" size="md" />
                </button>
            </Tooltip>
        </div>
        <SidebarNav :collapsed="sidebarCollapsed" />
        <div class="mt-auto flex flex-col gap-6">
            <div class="flex flex-col gap-1">
                <p
                    v-if="!sidebarCollapsed"
                    class="px-3 pb-1 text-caption font-semibold tracking-wide text-chrome-fg-muted uppercase"
                >
                    General
                </p>
                <Tooltip label="Settings" side="right" :disabled="!sidebarCollapsed">
                    <RouterLink
                        :to="settingsLink"
                        :aria-label="sidebarCollapsed ? 'Settings' : undefined"
                        :class="[
                            'group flex items-center gap-3 rounded-md px-3 py-2 text-label font-semibold text-chrome-fg transition-colors duration-(--duration-fast) hover:bg-chrome-hover',
                            sidebarCollapsed && 'justify-center',
                        ]"
                    >
                        <Icon name="settings" size="md" motion="spin" />
                        <span v-if="!sidebarCollapsed">Settings</span>
                    </RouterLink>
                </Tooltip>
                <Tooltip label="Sign out" side="right" :disabled="!sidebarCollapsed">
                    <button
                        type="button"
                        :aria-label="sidebarCollapsed ? 'Sign out' : undefined"
                        :class="[
                            'group flex items-center gap-3 rounded-md px-3 py-2 text-label font-semibold text-chrome-fg transition-colors duration-(--duration-fast) hover:bg-chrome-hover',
                            sidebarCollapsed && 'justify-center',
                        ]"
                        @click="requestSignOut"
                    >
                        <Icon name="logout" size="md" motion="nudge" />
                        <span v-if="!sidebarCollapsed">Sign out</span>
                    </button>
                </Tooltip>
            </div>
            <Tooltip
                v-if="sidebarCollapsed"
                :label="timer.active ? `Focus timer, ${timer.display}` : 'Focus timer'"
                side="right"
            >
                <RouterLink
                    :to="{ name: 'focus', query: { mode: 'timer' } }"
                    aria-label="Focus timer"
                    class="group flex justify-center rounded-md border border-chrome-border py-2 text-chrome-fg transition-colors hover:bg-chrome-hover"
                >
                    <Icon name="clock" size="md" motion="spin" :class="timer.active && 'text-highlight'" />
                </RouterLink>
            </Tooltip>
            <section
                v-else
                aria-labelledby="focus-card-heading"
                class="flex flex-col items-center gap-3 rounded-lg bg-chrome-hover p-4 text-center ring-1 ring-chrome-border"
            >
                <div class="flex flex-col gap-1">
                    <p id="focus-card-heading" class="font-display text-lead font-semibold text-chrome-fg">
                        {{ timer.active ? timer.display : 'Focus timer' }}
                    </p>
                    <p class="text-caption text-chrome-fg-muted">
                        {{
                            timer.active
                                ? `${timer.kind === 'focus' ? 'Focus' : 'Break'} ${timer.status === 'paused' ? 'paused' : 'running'}`
                                : 'Work in focused blocks with short breaks.'
                        }}
                    </p>
                </div>
                <RouterLink
                    :to="{ name: 'focus', query: { mode: 'timer' } }"
                    class="group inline-flex h-(--control-sm) w-full items-center justify-center gap-2 rounded-md bg-chrome-fg text-label font-semibold text-chrome transition-opacity duration-(--duration-fast) hover:opacity-90"
                >
                    <Icon name="clock" motion="spin" />
                    {{ timer.active ? 'Open timer' : 'Start focus' }}
                </RouterLink>
            </section>
        </div>
    </aside>

    <div :class="['min-h-dvh', sidebarCollapsed ? 'lg:pl-(--sidebar-collapsed-width)' : 'lg:pl-(--sidebar-width)']">
        <header class="sticky top-0 z-(--z-sticky) border-b border-border bg-canvas">
            <div class="flex h-(--topbar-height) w-full items-center gap-3 px-4 sm:px-6 lg:px-8">
                <IconButton
                    icon="menu"
                    label="Open navigation"
                    variant="ghost"
                    class="lg:hidden"
                    @click="drawerOpen = true"
                    ><AnimatedIcon kind="menu" :active="drawerOpen"
                /></IconButton>
                <button
                    type="button"
                    :aria-keyshortcuts="shortcut === '⌘K' ? 'Meta+K' : 'Control+K'"
                    class="group flex h-(--control-md) min-w-0 flex-1 items-center gap-3 rounded-md bg-surface px-3 text-label text-fg-muted ring-1 ring-border transition-shadow duration-(--duration-fast) hover:ring-border-hover sm:max-w-form"
                    @click="paletteOpen = true"
                >
                    <Icon name="search" size="md" motion="pop" />
                    <span class="truncate">Search or add…</span>
                    <kbd
                        class="ml-auto hidden rounded-sm bg-surface-raised px-2 py-1 font-sans text-caption font-semibold text-fg-muted sm:inline"
                        >{{ shortcut }}</kbd
                    >
                </button>
                <div class="flex-1 max-sm:hidden" />
                <Tooltip v-if="streak" :label="streakLabel">
                    <RouterLink
                        :to="{ name: 'metrics', query: { tab: 'focus' } }"
                        :aria-label="streakLabel"
                        :class="[
                            'group inline-flex h-(--control-sm) items-center gap-1 rounded-full px-3 text-label font-bold tabular ring-1 transition-colors duration-(--duration-fast)',
                            streak.active_today
                                ? 'bg-highlight text-highlight-ink ring-transparent'
                                : 'text-fg ring-border hover:ring-border-hover',
                        ]"
                    >
                        <Icon
                            name="flame"
                            size="sm"
                            motion="pop"
                            :class="!streak.active_today && streak.current && 'text-highlight-fg'"
                        />
                        <span aria-hidden="true">{{ streak.current }}</span>
                    </RouterLink>
                </Tooltip>
                <SegmentedControl
                    v-model="preferences.prefs.theme"
                    label="Theme"
                    :options="themeOptions"
                    icon-only
                    size="sm"
                    class="max-md:hidden"
                />
                <IconButton
                    :icon="nextTheme === 'light' ? 'sun' : 'moon'"
                    :label="`Switch to ${nextTheme} theme`"
                    variant="ghost"
                    motion="spin"
                    class="md:hidden"
                    @click="preferences.prefs.theme = nextTheme"
                    ><MorphIcon :name="preferences.resolved === 'dark' ? 'moon' : 'sun'"
                /></IconButton>
                <RouterLink
                    v-if="timer.active"
                    :to="{ name: 'focus', query: { mode: 'timer' } }"
                    class="group inline-flex h-(--control-sm) items-center gap-2 rounded-full bg-chrome px-3 text-label font-semibold text-chrome-fg"
                    :aria-label="`${timer.kind === 'focus' ? 'Focus' : 'Break'} timer: ${timer.display} left${timer.status === 'paused' ? ', paused' : ''}`"
                >
                    <span
                        :class="[
                            'size-2 rounded-full',
                            timer.status === 'running' ? 'animate-pulse bg-highlight' : 'bg-chrome-fg-muted',
                        ]"
                        aria-hidden="true"
                    />
                    <span class="tabular" aria-hidden="true">{{ timer.display }}</span>
                </RouterLink>
                <IconButton
                    v-else
                    icon="clock"
                    label="Open focus timer"
                    motion="spin"
                    class="max-sm:hidden"
                    :to="{ name: 'focus', query: { mode: 'timer' } }"
                />
                <Button
                    v-if="auth.can('tasks.create')"
                    icon-start="add"
                    size="sm"
                    class="max-sm:hidden"
                    @click="quickTaskOpen = true"
                    >New task</Button
                >
                <IconButton
                    v-if="auth.can('tasks.create')"
                    icon="add"
                    label="New task"
                    variant="primary"
                    class="sm:hidden"
                    @click="quickTaskOpen = true"
                />
                <DropdownMenu
                    :label="`Account menu for ${auth.user?.name ?? 'you'}`"
                    :items="accountMenu"
                    trigger-variant="ghost"
                >
                    <template #trigger
                        ><span class="inline-flex items-center gap-1"
                            ><Avatar :name="auth.user?.name ?? ''" :src="auth.user?.avatar_url" size="sm" /><Icon
                                name="chevron-down"
                                size="sm"
                                class="text-fg-muted max-sm:hidden" /></span
                    ></template>
                    <template #header>
                        <div class="mb-1 border-b border-border px-3 pt-2 pb-3">
                            <p class="truncate text-label font-semibold">{{ auth.user?.name }}</p>
                            <p class="truncate text-caption text-fg-muted">{{ auth.user?.email }}</p>
                        </div>
                    </template>
                </DropdownMenu>
            </div>
        </header>

        <Alert v-if="!online" tone="warning" icon="offline" banner>
            You’re offline. Focus sessions are kept and saved when you reconnect.
        </Alert>

        <main
            id="main"
            tabindex="-1"
            data-route-view
            class="w-full px-4 pt-6 pb-32 focus:outline-none sm:px-6 lg:px-8 lg:pt-8"
        >
            <RouterView />
        </main>
    </div>

    <Sheet v-model:open="drawerOpen" title="LovinceTracker" tone="chrome" side="left" size="nav">
        <SidebarNav @navigate="drawerOpen = false" />
    </Sheet>

    <FloatingActions v-if="!plain.has(String($route.name))" />
    <CommandPalette v-model:open="paletteOpen" @new-task="quickTaskOpen = true" @created="onQuickTaskSaved" />
    <CancelTaskDialog />
    <SettingsDialog />
    <TaskFormDialog v-model:open="quickTaskOpen" :defaults="{ due_date: todayIso() }" @saved="onQuickTaskSaved" />
    <ConfirmDialog
        v-model:open="signOutOpen"
        title="Sign out with unsent changes?"
        :message="`${outbox.pending.length === 1 ? '1 change made offline has' : `${outbox.pending.length} changes made offline have`} not reached the server yet. Signing out discards them.`"
        confirm-label="Sign out"
        @confirm="signOut"
    />
</template>
