<script setup lang="ts">
import { api } from '@focus/api-client';
import type { Task } from '@focus/types';
import { focusSummary } from '@/features/clock/focusSummary';
import { useTaskEditing } from '@/features/tasks/useTaskEditing';
import {
    suggestionCategoryIcons,
    suggestionCategoryLabels,
    suggestionCategoryTones,
    taskPriorityRank,
} from '@/lib/labels';
import { dayProgress, dayProgressLabel } from '@/lib/progress';
import { allFacet, withoutAll } from '@/lib/facets';
import { formatDate, todayIso } from '@/lib/dates';
import { formatMoney, monthOf } from '@/features/accounting/money';

const dashboard = useDashboard();
const goalsStore = useGoalsStore();
const preferences = usePreferencesStore();

const refresh = () => {
    goalsStore.reset();
    return dashboard.invalidate();
};
const { actions, dialogOpen, current, defaults, deleting, deletingBusy, create, confirmDelete } =
    useTaskEditing(refresh);
const auth = useAuthStore();
const goalDialog = ref(false);

const greeting = computed(() => {
    const first = auth.user?.name.split(' ')[0];
    return first ? `Welcome back, ${first}` : 'Welcome back';
});
const todayLabel = new Intl.DateTimeFormat(undefined, {
    weekday: 'short',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
}).format(new Date());

type Focus = 'all' | 'overdue' | 'high' | 'in_progress';
const focus = ref<Focus>('all');
const focusFacet = allFacet(focus);
const focusOptions: { value: Focus; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'high', label: 'High priority' },
    { value: 'in_progress', label: 'In progress' },
];

const data = computed(() => dashboard.data);
const stats = computed(() => dashboard.data?.stats);
const focusToday = computed(() => focusSummary(dashboard.data?.focus));

const focusTasks = computed<Task[]>(() => {
    if (!data.value) return [];
    const seen = new Set<number>();
    return [...data.value.overdue_tasks, ...data.value.planned_tasks]
        .filter((task) => !seen.has(task.id) && !!seen.add(task.id))
        .sort(
            (a, b) =>
                Number(b.is_overdue) - Number(a.is_overdue) ||
                taskPriorityRank[b.priority] - taskPriorityRank[a.priority],
        )
        .filter((task) => {
            if (focus.value === 'overdue') return task.is_overdue;
            if (focus.value === 'high') return taskPriorityRank[task.priority] >= 3;
            if (focus.value === 'in_progress') return task.status === 'in_progress';
            return true;
        });
});

const streakHint = computed(() => {
    const streak = data.value?.streak;
    if (!streak?.current) return 'Finish, log or focus today to start a streak';
    return `${streak.active_today ? 'Active today' : 'Do something today to keep it'} · best ${streak.best} ${streak.best === 1 ? 'day' : 'days'}`;
});

const glance = computed(() => {
    const s = stats.value;
    if (!s) return [];
    return [
        {
            label: 'Due this week',
            value: s.weekly_completion_rate === null ? '—' : `${s.weekly_completion_rate}%`,
            hint: `${s.week_due_completed} of ${s.week_due_total} done`,
        },
        { label: 'Planned today', value: `${s.planned_today}`, hint: `${s.completed_today} done today` },
    ];
});

const goalsShown = 5;

const day = computed(() => (stats.value ? dayProgress(stats.value) : null));
const dayPercent = useAnimatedNumber(() => day.value?.percent ?? 0);
const integration = {
    developed: useAnimatedNumber(() => data.value?.integration.development_completed ?? 0),
    pending: useAnimatedNumber(() => data.value?.integration.integration_pending.length ?? 0),
    integrated: useAnimatedNumber(() => data.value?.integration.integration_completed ?? 0),
};

const content = ref<HTMLElement | null>(null);
useStaggerIn(content, { selector: '[data-stagger], article', when: () => dashboard.data });

const money = useAsync((signal) => api.accounting.dashboard(monthOf(todayIso()), { signal }));
onMounted(money.run);
const spentThisMonth = computed(() =>
    money.data.value ? formatMoney(money.data.value.expenses, money.data.value.currency) : '',
);
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            :title="greeting"
            title-id="page-title"
            description="What needs your attention today, and how the week is going."
        >
            <template #actions>
                <span
                    class="inline-flex h-(--control-md) items-center gap-2 rounded-md px-3 text-label font-medium ring-1 ring-border"
                >
                    <Icon name="calendar" />
                    <time :datetime="todayIso()">{{ todayLabel }}</time>
                </span>
                <Button icon-start="target" @click="goalDialog = true">New goal</Button>
            </template>
        </PageHeader>

        <ErrorState v-if="dashboard.error && !data" :message="dashboard.error" @retry="dashboard.load()" />

        <div v-if="data && stats && day" ref="content" class="flex flex-col gap-6">
            <Card
                v-if="data.review?.due && !data.review.done"
                as="section"
                data-stagger
                aria-labelledby="review-heading"
                class="group flex-row flex-wrap items-center justify-between gap-4"
            >
                <CardHeader
                    title="Time for your weekly review"
                    title-id="review-heading"
                    icon="calendar-range"
                    subtitle="Look back at the week, move what’s left and set next week’s focus."
                />
                <Button :to="{ name: 'review' }" icon-end="arrow-right">Start review</Button>
            </Card>

            <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard
                    data-stagger
                    label="Day streak"
                    icon="flame"
                    motion="lift"
                    :value="data.streak.current"
                    :suffix="data.streak.current === 1 ? ' day' : ' days'"
                    :hint="streakHint"
                />
                <StatCard
                    data-stagger
                    label="Focus today"
                    icon="clock"
                    :value="focusToday.value"
                    :suffix="focusToday.suffix"
                    :hint="focusToday.hint"
                    :progress="focusToday.progress"
                />
                <StatCard
                    data-stagger
                    label="Done this week"
                    icon="checklist"
                    :value="stats.completed_this_week"
                    :suffix="stats.completed_this_week === 1 ? ' task' : ' tasks'"
                    :hint="`${stats.completed_today} today · ${stats.completed_total} in all`"
                />
                <StatCard
                    data-stagger
                    label="Overdue"
                    icon="calendar-clock"
                    :value="stats.overdue"
                    :suffix="stats.overdue === 1 ? ' task' : ' tasks'"
                    :hint="`${stats.open_blockers} open ${stats.open_blockers === 1 ? 'blocker' : 'blockers'}`"
                />
            </div>

            <div class="grid items-start gap-6 lg:grid-cols-3">
                <div class="flex min-w-0 flex-col gap-6 lg:col-span-2">
                    <Card as="section" data-stagger aria-labelledby="today-heading" class="group">
                        <CardHeader
                            title="Today’s plan"
                            title-id="today-heading"
                            icon="calendar-check"
                            :subtitle="`${stats.planned_today} planned · ${stats.overdue} overdue`"
                        >
                            <Button variant="ghost" size="sm" icon-start="add" @click="create()">Add</Button>
                        </CardHeader>
                        <div class="mb-3 flex flex-wrap gap-2">
                            <FacetFilter v-model="focusFacet" label="Show" :options="withoutAll(focusOptions)" />
                        </div>
                        <TransitionGroup
                            v-if="focusTasks.length"
                            tag="ul"
                            name="list"
                            class="relative -mx-2 flex flex-col"
                        >
                            <TaskRow
                                v-for="task in focusTasks"
                                :key="task.id"
                                :task="task"
                                @toggle="actions.toggleComplete"
                                @star="actions.toggleHighlight"
                            />
                        </TransitionGroup>
                        <EmptyState
                            v-else
                            icon="checklist"
                            :title="focus === 'all' ? 'Nothing planned for today' : 'No tasks match this filter'"
                            :message="
                                focus === 'all'
                                    ? 'Star a task or give it today’s due date to plan your day.'
                                    : undefined
                            "
                        />
                    </Card>

                    <Card
                        v-if="money.data.value?.accounts_count"
                        as="section"
                        data-stagger
                        aria-labelledby="spending-heading"
                        class="group gap-2"
                    >
                        <CardHeader title="Spending this month" title-id="spending-heading" icon="metrics" class="mb-0">
                            <Button variant="ghost" size="sm" :to="{ name: 'financial-reports' }" icon-end="arrow-right"
                                >Statements</Button
                            >
                        </CardHeader>
                        <p class="font-display text-display-sm font-semibold tabular">{{ spentThisMonth }}</p>
                        <SpendingChart :days="money.data.value.daily_spending" :currency="money.data.value.currency" />
                    </Card>

                    <div class="grid gap-6 md:grid-cols-2">
                        <Card as="section" data-stagger aria-labelledby="highlights-heading" class="group">
                            <CardHeader
                                title="Highlights"
                                title-id="highlights-heading"
                                icon="star"
                                subtitle="Tasks you starred"
                            />
                            <TransitionGroup
                                v-if="data.highlighted_tasks.length"
                                tag="ul"
                                name="list"
                                class="relative -mx-2 flex flex-col"
                            >
                                <TaskRow
                                    v-for="task in data.highlighted_tasks"
                                    :key="task.id"
                                    :task="task"
                                    @toggle="actions.toggleComplete"
                                    @star="actions.toggleHighlight"
                                />
                            </TransitionGroup>
                            <Text v-else role="label" tone="muted" class="py-4">Star a task to keep it here.</Text>
                        </Card>
                        <TaskListPanel
                            title="Upcoming deadlines"
                            icon="calendar-clock"
                            :tasks="data.upcoming_tasks"
                            empty="No deadlines in the next two weeks."
                        />
                    </div>

                    <TaskListPanel
                        title="Recent activity"
                        icon="history"
                        :tasks="data.recent_activity"
                        mode="activity"
                        empty="Activity will appear here as you work."
                    />

                    <div class="grid gap-6 md:grid-cols-2">
                        <Card as="section" data-stagger aria-labelledby="types-heading" class="group">
                            <CardHeader
                                title="By type"
                                title-id="types-heading"
                                icon="tag"
                                subtitle="Open now · done this week"
                            >
                                <Button variant="ghost" size="sm" :to="{ name: 'types' }" icon-end="arrow-right"
                                    >Types</Button
                                >
                            </CardHeader>
                            <TypeBreakdownList
                                v-if="data.by_type.length"
                                :rows="data.by_type"
                                open-label="open"
                                completed-label="done"
                            />
                            <Text v-else role="label" tone="muted" class="py-4">No open or recent work yet.</Text>
                        </Card>
                        <TaskListPanel
                            title="Integration"
                            icon="integration"
                            :tasks="data.integration.integration_pending"
                            empty="No integration work pending."
                        >
                            <template #lead>
                                <dl class="mb-4 grid grid-cols-3 gap-2 text-center">
                                    <div class="flex flex-col gap-1 rounded-md bg-surface-raised px-2 py-3">
                                        <dd class="font-display text-heading font-semibold tabular">
                                            <span aria-hidden="true">{{ integration.developed }}</span>
                                            <span class="sr-only">{{ data.integration.development_completed }}</span>
                                        </dd>
                                        <Text as="dt" role="caption" tone="muted">Dev done</Text>
                                    </div>
                                    <div
                                        class="flex flex-col gap-1 rounded-md bg-highlight px-2 py-3 text-highlight-ink"
                                    >
                                        <dd class="font-display text-heading font-semibold tabular">
                                            <span aria-hidden="true">{{ integration.pending }}</span>
                                            <span class="sr-only">{{
                                                data.integration.integration_pending.length
                                            }}</span>
                                        </dd>
                                        <dt class="text-caption">To integrate</dt>
                                    </div>
                                    <div class="flex flex-col gap-1 rounded-md bg-surface-raised px-2 py-3">
                                        <dd class="font-display text-heading font-semibold tabular">
                                            <span aria-hidden="true">{{ integration.integrated }}</span>
                                            <span class="sr-only">{{ data.integration.integration_completed }}</span>
                                        </dd>
                                        <Text as="dt" role="caption" tone="muted">Integrated</Text>
                                    </div>
                                </dl>
                            </template>
                        </TaskListPanel>
                    </div>
                </div>

                <aside class="flex min-w-0 flex-col gap-6" aria-label="Progress and overview">
                    <Card as="section" data-stagger aria-labelledby="progress-heading" class="group gap-6">
                        <CardHeader title="Today’s progress" title-id="progress-heading" icon="flame" class="mb-0" />
                        <div class="flex flex-col gap-1">
                            <p class="font-display text-display-sm font-semibold tabular">
                                <span aria-hidden="true">{{ dayPercent }}%</span>
                                <span class="sr-only">{{ day.percent }}%</span>
                            </p>
                            <Text role="label" tone="muted" tabular>{{
                                day.total ? dayProgressLabel(day) : 'Nothing planned yet'
                            }}</Text>
                        </div>
                        <PlanProgress :day="day" />
                        <dl class="grid grid-cols-2 gap-3">
                            <div
                                v-for="tile in glance"
                                :key="tile.label"
                                class="flex flex-col gap-1 rounded-md bg-surface-raised p-3"
                            >
                                <Text as="dt" role="caption" tone="muted">{{ tile.label }}</Text>
                                <dd class="font-display text-heading font-semibold tabular">{{ tile.value }}</dd>
                                <Text as="dd" role="caption" tone="muted" tabular truncate>{{ tile.hint }}</Text>
                            </div>
                        </dl>
                        <Text v-if="data.planned_tasks[0]" role="label" tone="muted" truncate
                            >Next: {{ data.planned_tasks[0].title }}</Text
                        >
                        <div class="grid grid-cols-2 gap-3">
                            <Button icon-start="add" class="w-full" @click="create()">Add task</Button>
                            <Button variant="outline" icon-start="calendar-check" class="w-full" :to="{ name: 'today' }"
                                >Plan my day</Button
                            >
                        </div>
                    </Card>

                    <Card as="section" data-stagger aria-labelledby="goals-heading" class="group">
                        <CardHeader
                            title="Active goals"
                            title-id="goals-heading"
                            icon="target"
                            :subtitle="`${data.active_goals.length} in progress`"
                        >
                            <Button variant="ghost" size="sm" :to="{ name: 'goals' }" icon-end="arrow-right"
                                >All</Button
                            >
                        </CardHeader>
                        <GoalProgressList
                            v-if="data.active_goals.length"
                            :goals="data.active_goals.slice(0, goalsShown)"
                        />
                        <EmptyState
                            v-else
                            icon="target"
                            title="No active goals"
                            message="Group related tasks under a goal to see measurable progress."
                        />
                    </Card>

                    <MoneySnapshot :data="money.data.value" :error="money.error.value" />

                    <Card as="section" data-stagger aria-labelledby="journal-heading" class="group gap-4">
                        <CardHeader title="Journal" title-id="journal-heading" icon="journal" class="mb-0">
                            <Button
                                :variant="data.journal.written_today ? 'ghost' : 'primary'"
                                size="sm"
                                icon-start="journal"
                                :to="{ name: 'journal' }"
                                >{{ data.journal.written_today ? 'Open' : 'Write' }}</Button
                            >
                        </CardHeader>
                        <div>
                            <p class="font-display text-title font-semibold tabular">
                                {{ data.journal.this_week }} of 7 days
                            </p>
                            <Text role="caption" tone="muted">{{
                                data.journal.written_today
                                    ? 'Written this week · today’s entry is in'
                                    : 'Written this week · a few lines about today help the review'
                            }}</Text>
                        </div>
                    </Card>

                    <Card as="section" data-stagger aria-labelledby="wins-heading" class="group gap-4">
                        <CardHeader title="Achievements" title-id="wins-heading" icon="star" class="mb-0">
                            <Button variant="ghost" size="sm" :to="{ name: 'achievements' }" icon-end="arrow-right"
                                >All</Button
                            >
                        </CardHeader>
                        <div>
                            <p class="font-display text-title font-semibold tabular">
                                {{ data.achievements.this_week }} this week
                            </p>
                            <Text role="caption" tone="muted">{{ data.achievements.total }} recorded in all</Text>
                        </div>
                        <ul v-if="data.achievements.latest.length" class="flex flex-col gap-2">
                            <li
                                v-for="win in data.achievements.latest"
                                :key="win.id"
                                class="flex items-center justify-between gap-3"
                            >
                                <span class="min-w-0">
                                    <span class="block truncate text-label font-semibold">{{ win.title }}</span>
                                    <Text as="span" role="caption" tone="muted">{{ formatDate(win.achieved_on) }}</Text>
                                </span>
                                <Badge
                                    v-if="win.category"
                                    :tone="suggestionCategoryTones[win.category]"
                                    :icon="suggestionCategoryIcons[win.category]"
                                    >{{ suggestionCategoryLabels[win.category] }}</Badge
                                >
                            </li>
                        </ul>
                        <Text v-else role="label" tone="muted">Record a win, big or small, to look back on.</Text>
                    </Card>

                    <Card as="section" data-stagger aria-labelledby="blockers-heading" class="group">
                        <CardHeader title="Open blockers" title-id="blockers-heading" icon="blocker">
                            <Button variant="ghost" size="sm" :to="{ name: 'blockers' }" icon-end="arrow-right"
                                >All</Button
                            >
                        </CardHeader>
                        <BlockerList
                            v-if="data.open_blockers.length"
                            :blockers="data.open_blockers"
                            show-task
                            @changed="refresh"
                        />
                        <Text v-else role="label" tone="muted" class="py-4">Nothing is blocking you.</Text>
                    </Card>

                    <QuoteCard v-if="preferences.prefs.showQuotes" data-stagger :initial="data.quote" />
                </aside>
            </div>
        </div>

        <div
            v-else-if="dashboard.loading"
            class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4"
            aria-busy="true"
            aria-label="Loading dashboard"
        >
            <Skeleton v-for="n in 8" :key="n" class="h-36" />
        </div>

        <TaskFormDialog v-model:open="dialogOpen" :task="current" :defaults="defaults" @saved="refresh" />
        <GoalFormDialog v-model:open="goalDialog" :goal="null" @saved="refresh" />
        <ConfirmDialog
            :open="!!deleting"
            title="Delete task?"
            :message="`“${deleting?.title}” will be permanently deleted.`"
            :loading="deletingBusy"
            @update:open="!$event && (deleting = null)"
            @confirm="confirmDelete"
        />
    </div>
</template>
