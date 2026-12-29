<script setup lang="ts">
import { api } from '@focus/api-client';
import type { DashboardLayoutItem, DashboardTile, DashboardWidgetName, Task } from '@focus/types';
import type { IconName } from '@focus/ui';
import { formatMoney, monthOf } from '@/features/accounting/money';
import { formatDate, todayIso } from '@/lib/dates';
import {
    suggestionCategoryIcons,
    suggestionCategoryLabels,
    suggestionCategoryTones,
    taskPriorityRank,
} from '@/lib/labels';
import { allFacet, withoutAll } from '@/lib/facets';

const props = defineProps<{ item: DashboardLayoutItem; index: number; count: number; customising: boolean }>();
const emit = defineEmits<{
    move: [to: number];
    update: [patch: Partial<Omit<DashboardLayoutItem, 'id'>>];
    toggle: [task: Task];
    star: [task: Task];
    add: [];
    changed: [];
}>();

const meta: Record<DashboardTile, { title: string; icon: IconName; widget: DashboardWidgetName | null }> = {
    plan: { title: 'Today’s plan', icon: 'calendar-check', widget: 'plan' },
    money: { title: 'Spending this month', icon: 'wallet', widget: null },
    highlights: { title: 'Highlights', icon: 'star', widget: 'highlights' },
    upcoming: { title: 'Upcoming deadlines', icon: 'calendar-clock', widget: 'upcoming' },
    goals: { title: 'Active goals', icon: 'target', widget: 'goals' },
    activity: { title: 'Recent activity', icon: 'history', widget: 'activity' },
    types: { title: 'By type', icon: 'tag', widget: 'types' },
    integration: { title: 'Integration', icon: 'integration', widget: 'integration' },
    journal: { title: 'Journal', icon: 'journal', widget: 'journal' },
    achievements: { title: 'Achievements', icon: 'star', widget: 'achievements' },
    blockers: { title: 'Open blockers', icon: 'blocker', widget: 'blockers' },
    quote: { title: 'Quote', icon: 'quote', widget: 'quote' },
};

const info = meta[props.item.id];
const root = ref<HTMLElement | null>(null);
const store = useDashboardWidgetsStore();
const auth = useAuthStore();
const preferences = usePreferencesStore();

if (info.widget) useWhenVisible(root, () => void store.ensure(info.widget as DashboardWidgetName));
const data = computed(() => (info.widget ? store.data : {}));
const loading = computed(() => (info.widget ? !store.data[info.widget] && !store.errors[info.widget] : false));
const error = computed(() => (info.widget ? (store.errors[info.widget] ?? null) : null));
const retry = () => info.widget && store.load(info.widget);

const money = useAsync((signal) => api.accounting.dashboard(monthOf(todayIso()), { signal }));
if (props.item.id === 'money' && auth.can('accounting.view')) useWhenVisible(root, () => void money.run());

type Focus = 'all' | 'overdue' | 'high' | 'in_progress';
const focus = ref<Focus>('all');
const focusFacet = allFacet(focus);
const focusOptions: { value: Focus; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'high', label: 'High priority' },
    { value: 'in_progress', label: 'In progress' },
];

const planTasks = computed<Task[]>(() => {
    const plan = data.value.plan;
    if (!plan) return [];
    const seen = new Set<number>();
    return [...plan.overdue_tasks, ...plan.planned_tasks]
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

const dragging = ref(false);
function onDragStart(event: DragEvent): void {
    if (!props.customising || !event.dataTransfer) return;
    dragging.value = true;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', props.item.id);
}
</script>

<template>
    <div
        ref="root"
        :data-tile="item.id"
        :draggable="customising"
        class="flex min-w-0 flex-col gap-2"
        :class="[item.size === 'full' ? 'lg:col-span-2' : '', dragging ? 'opacity-50' : '']"
        @dragstart="onDragStart"
        @dragend="dragging = false"
    >
        <div
            v-if="customising"
            class="flex items-center gap-2 rounded-md border border-dashed border-border-control bg-surface-raised px-2 py-1"
        >
            <Icon name="grid" size="sm" class="cursor-grab text-fg-muted" aria-hidden="true" />
            <span class="min-w-0 flex-1 truncate text-label font-semibold">{{ info.title }}</span>
            <IconButton
                icon="chevron-up"
                size="sm"
                variant="ghost"
                :label="`Move ${info.title} up`"
                :disabled="index === 0"
                @click="emit('move', index - 1)"
            />
            <IconButton
                icon="chevron-down"
                size="sm"
                variant="ghost"
                :label="`Move ${info.title} down`"
                :disabled="index === count - 1"
                @click="emit('move', index + 1)"
            />
            <IconButton
                :icon="item.size === 'full' ? 'exit-fullscreen' : 'fullscreen'"
                size="sm"
                variant="ghost"
                :label="item.size === 'full' ? `Make ${info.title} half width` : `Make ${info.title} full width`"
                @click="emit('update', { size: item.size === 'full' ? 'half' : 'full' })"
            />
            <IconButton
                icon="eye"
                size="sm"
                variant="ghost"
                :label="`Hide ${info.title}`"
                @click="emit('update', { hidden: true })"
            />
        </div>

        <MoneySnapshot
            v-if="item.id === 'money' && !money.data.value"
            class="flex-1"
            :data="null"
            :error="money.error.value"
        />

        <QuoteCard
            class="flex-1"
            v-else-if="item.id === 'quote' && data.quote && preferences.prefs.showQuotes"
            :initial="data.quote.quote"
        />

        <Card
            v-else
            as="section"
            class="group flex-1"
            :aria-label="info.title"
            :class="customising ? 'pointer-events-none select-none' : ''"
        >
            <CardHeader :title="info.title" :icon="info.icon">
                <Button v-if="item.id === 'plan'" variant="ghost" size="sm" icon-start="add" @click="emit('add')"
                    >Add</Button
                >
                <Button
                    v-else-if="item.id === 'money'"
                    variant="ghost"
                    size="sm"
                    :to="{ name: 'financial-reports' }"
                    icon-end="arrow-right"
                    >Statements</Button
                >
                <Button
                    v-else-if="item.id === 'goals'"
                    variant="ghost"
                    size="sm"
                    :to="{ name: 'goals' }"
                    icon-end="arrow-right"
                    >All</Button
                >
                <Button
                    v-else-if="item.id === 'types'"
                    variant="ghost"
                    size="sm"
                    :to="{ name: 'types' }"
                    icon-end="arrow-right"
                    >Types</Button
                >
                <Button
                    v-else-if="item.id === 'achievements'"
                    variant="ghost"
                    size="sm"
                    :to="{ name: 'achievements' }"
                    icon-end="arrow-right"
                    >All</Button
                >
                <Button
                    v-else-if="item.id === 'blockers'"
                    variant="ghost"
                    size="sm"
                    :to="{ name: 'blockers' }"
                    icon-end="arrow-right"
                    >All</Button
                >
                <Button
                    v-else-if="item.id === 'journal' && data.journal"
                    :variant="data.journal.journal.written_today ? 'ghost' : 'primary'"
                    size="sm"
                    icon-start="journal"
                    :to="{ name: 'journal' }"
                    >{{ data.journal.journal.written_today ? 'Open' : 'Write' }}</Button
                >
            </CardHeader>

            <div v-if="loading" class="flex flex-col gap-2" aria-busy="true" :aria-label="`Loading ${info.title}`">
                <Skeleton v-for="n in 3" :key="n" class="h-10" />
            </div>
            <Alert v-else-if="error" tone="danger">
                {{ error }}
                <Button variant="ghost" size="sm" icon-start="retry" @click="retry">Retry</Button>
            </Alert>

            <template v-else-if="item.id === 'plan' && data.plan">
                <div class="mb-3 flex flex-wrap gap-2">
                    <FacetFilter v-model="focusFacet" label="Show" :options="withoutAll(focusOptions)" />
                </div>
                <TransitionGroup v-if="planTasks.length" tag="ul" name="list" class="relative -mx-2 flex flex-col">
                    <TaskRow
                        v-for="task in planTasks"
                        :key="task.id"
                        :task="task"
                        @toggle="emit('toggle', $event)"
                        @star="emit('star', $event)"
                    />
                </TransitionGroup>
                <EmptyState
                    v-else
                    size="sm"
                    icon="checklist"
                    :title="focus === 'all' ? 'Nothing planned for today' : 'No tasks match this filter'"
                    :message="focus === 'all' ? 'Star a task or give it today’s due date to plan your day.' : undefined"
                />
            </template>

            <template v-else-if="item.id === 'money' && money.data.value">
                <p class="font-display text-display-sm font-semibold tabular">
                    {{ formatMoney(money.data.value.expenses, money.data.value.currency) }}
                </p>
                <SpendingChart :days="money.data.value.daily_spending" :currency="money.data.value.currency" />
            </template>

            <template v-else-if="item.id === 'highlights' && data.highlights">
                <TransitionGroup
                    v-if="data.highlights.highlighted_tasks.length"
                    tag="ul"
                    name="list"
                    class="relative -mx-2 flex flex-col"
                >
                    <TaskRow
                        v-for="task in data.highlights.highlighted_tasks"
                        :key="task.id"
                        :task="task"
                        @toggle="emit('toggle', $event)"
                        @star="emit('star', $event)"
                    />
                </TransitionGroup>
                <EmptyState
                    v-else
                    size="sm"
                    icon="star"
                    title="Nothing starred"
                    message="Star a task to keep it here."
                />
            </template>

            <template v-else-if="item.id === 'upcoming' && data.upcoming">
                <ul v-if="data.upcoming.upcoming_tasks.length" class="relative -mx-2 flex flex-col">
                    <TaskRow
                        v-for="task in data.upcoming.upcoming_tasks"
                        :key="task.id"
                        :task="task"
                        @toggle="emit('toggle', $event)"
                        @star="emit('star', $event)"
                    />
                </ul>
                <EmptyState
                    v-else
                    size="sm"
                    icon="calendar-clock"
                    title="No deadlines soon"
                    message="Nothing is due in the next two weeks."
                />
            </template>

            <template v-else-if="item.id === 'activity' && data.activity">
                <ul v-if="data.activity.recent_activity.length" class="relative -mx-2 flex flex-col">
                    <TaskRow
                        v-for="task in data.activity.recent_activity"
                        :key="task.id"
                        :task="task"
                        @toggle="emit('toggle', $event)"
                        @star="emit('star', $event)"
                    />
                </ul>
                <EmptyState
                    v-else
                    size="sm"
                    icon="history"
                    title="No activity yet"
                    message="Activity appears here as you work."
                />
            </template>

            <template v-else-if="item.id === 'goals' && data.goals">
                <GoalProgressList v-if="data.goals.active_goals.length" :goals="data.goals.active_goals" />
                <EmptyState
                    v-else
                    size="sm"
                    icon="target"
                    title="No active goals"
                    message="Group related tasks under a goal to see progress."
                />
            </template>

            <template v-else-if="item.id === 'types' && data.types">
                <TypeBreakdownList
                    v-if="data.types.by_type.length"
                    :rows="data.types.by_type"
                    open-label="open"
                    completed-label="done"
                />
                <EmptyState
                    v-else
                    size="sm"
                    icon="tag"
                    title="No work by type yet"
                    message="Give tasks a type to see the split here."
                />
            </template>

            <template v-else-if="item.id === 'integration' && data.integration">
                <dl class="mb-4 grid grid-cols-3 gap-2 text-center">
                    <div class="flex flex-col gap-1 rounded-md bg-surface-raised px-2 py-3">
                        <dd class="font-display text-heading font-semibold tabular">
                            {{ data.integration.integration.development_completed }}
                        </dd>
                        <Text as="dt" role="caption" tone="muted">Dev done</Text>
                    </div>
                    <div class="flex flex-col gap-1 rounded-md bg-highlight px-2 py-3 text-highlight-ink">
                        <dd class="font-display text-heading font-semibold tabular">
                            {{ data.integration.integration.integration_pending.length }}
                        </dd>
                        <dt class="text-caption">To integrate</dt>
                    </div>
                    <div class="flex flex-col gap-1 rounded-md bg-surface-raised px-2 py-3">
                        <dd class="font-display text-heading font-semibold tabular">
                            {{ data.integration.integration.integration_completed }}
                        </dd>
                        <Text as="dt" role="caption" tone="muted">Integrated</Text>
                    </div>
                </dl>
                <ul v-if="data.integration.integration.integration_pending.length" class="relative -mx-2 flex flex-col">
                    <TaskRow
                        v-for="task in data.integration.integration.integration_pending"
                        :key="task.id"
                        :task="task"
                        @toggle="emit('toggle', $event)"
                        @star="emit('star', $event)"
                    />
                </ul>
            </template>

            <template v-else-if="item.id === 'journal' && data.journal">
                <p class="font-display text-title font-semibold tabular">
                    {{ data.journal.journal.this_week }} of 7 days
                </p>
                <Text role="caption" tone="muted">{{
                    data.journal.journal.written_today
                        ? 'Written this week · today’s entry is in'
                        : 'Tonight’s draft fills itself in from what you record'
                }}</Text>
            </template>

            <template v-else-if="item.id === 'achievements' && data.achievements">
                <p class="font-display text-title font-semibold tabular">
                    {{ data.achievements.achievements.this_week }} this week
                </p>
                <Text role="caption" tone="muted">{{ data.achievements.achievements.total }} recorded in all</Text>
                <ul v-if="data.achievements.achievements.latest.length" class="mt-4 flex flex-col gap-2">
                    <li
                        v-for="win in data.achievements.achievements.latest"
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
            </template>

            <template v-else-if="item.id === 'blockers' && data.blockers">
                <BlockerList
                    v-if="data.blockers.open_blockers.length"
                    :blockers="data.blockers.open_blockers"
                    show-task
                    @changed="emit('changed')"
                />
                <EmptyState
                    v-else
                    size="sm"
                    icon="blocker"
                    title="Nothing is blocking you"
                    message="Blockers you raise on tasks show up here."
                />
            </template>

            <template v-else-if="item.id === 'quote' && !preferences.prefs.showQuotes">
                <EmptyState
                    size="sm"
                    icon="quote"
                    title="Quotes are off"
                    message="Turn on the daily quote in Settings to see one here."
                />
            </template>
        </Card>
    </div>
</template>
