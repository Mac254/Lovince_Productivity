<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import type { Goal } from '@focus/types';
import { goalBoardColumns, isGoalBoardStatus } from '@/features/goals/board';
import { allFacet, withoutAll } from '@/lib/facets';
import { goalStatusLabels } from '@/lib/labels';

type View = 'active' | 'weekly' | 'long_term' | 'completed' | 'all';

const store = useGoalsStore();
const dashboard = useDashboardStore();
const toast = useToast();
const outbox = useOutboxStore();
const { loading, error, run } = useAsync(() => store.load(true));

const view = ref<View>('active');
const layout = useViewMode('goals');
const layoutOptions = [
    ...viewModeOptions,
    { value: 'timeline' as const, label: 'Timeline view', icon: 'calendar-range' as const },
    { value: 'board' as const, label: 'Board view', icon: 'dashboard' as const },
];
const viewFacet = allFacet(view);
const viewOptions: { value: View; label: string }[] = [
    { value: 'active', label: 'Active' },
    { value: 'weekly', label: 'Weekly' },
    { value: 'long_term', label: 'Long-term' },
    { value: 'completed', label: 'Completed' },
    { value: 'all', label: 'All' },
];

const visible = computed(() =>
    store.goals.filter((goal) => {
        if (view.value === 'active') return goal.status === 'active';
        if (view.value === 'completed') return goal.status === 'completed';
        if (view.value === 'all') return true;
        return goal.timeframe === view.value && goal.status !== 'cancelled';
    }),
);
const goalsPage = usePagedList(visible, 20);
const boardColumns = computed(() =>
    goalBoardColumns(
        store.goals.filter(
            (goal) => (view.value !== 'weekly' && view.value !== 'long_term') || goal.timeframe === view.value,
        ),
    ),
);

async function moveGoal(goal: Goal, column: string): Promise<void> {
    if (!isGoalBoardStatus(column)) return;
    try {
        await api.goals.update(goal.id, { status: column });
        toast.success(`Moved “${goal.title}” to ${goalStatusLabels[column].toLowerCase()}`);
        await saved();
    } catch (e) {
        toast.error(errorMessage(e, 'Could not move the goal.'));
    }
}
const totals = computed(() => {
    const active = store.goals.filter((goal) => goal.status === 'active');
    const steps = active.reduce((sum, goal) => sum + goal.tasks_count, 0);
    const done = active.reduce((sum, goal) => sum + goal.completed_tasks_count, 0);
    return {
        count: active.length,
        reached: store.goals.filter((goal) => goal.status === 'completed').length,
        steps,
        done,
        percent: steps ? Math.round((done / steps) * 100) : 0,
    };
});
watch(view, () => (goalsPage.page = 1));

const dialogOpen = ref(false);
const editing = ref<Goal | null>(null);
const deleting = ref<Goal | null>(null);
const deletingBusy = ref(false);

function open(goal: Goal | null): void {
    editing.value = goal;
    dialogOpen.value = true;
}

async function saved(): Promise<void> {
    void dashboard.invalidate();
    await run();
}

async function confirmDelete(): Promise<void> {
    if (!deleting.value) return;
    deletingBusy.value = true;
    try {
        await api.goals.remove(deleting.value.id);
        toast.success('Goal deleted');
        deleting.value = null;
        await saved();
    } catch (e) {
        if (isOffline(e) && deleting.value) {
            outbox.queueRemove('goals', deleting.value);
            toast.info(`You’re offline. “${deleting.value.title}” will be deleted when you’re back.`);
            deleting.value = null;
        } else toast.error(errorMessage(e, 'Could not delete the goal.'));
    } finally {
        deletingBusy.value = false;
    }
}

onMounted(run);
</script>

<template>
    <div class="flex flex-col gap-8">
        <PageHeader
            title="Life goals"
            title-id="page-title"
            description="Weekly and long-term outcomes, broken into steps. Each goal’s tone colours its tasks."
        >
            <template #actions>
                <Button variant="secondary" icon-start="add" @click="open(null)">New goal</Button>
            </template>
        </PageHeader>

        <StatGrid v-if="store.loaded && totals.count" label="Life goals in numbers">
            <StatCard
                label="Progress"
                :value="`${totals.percent}%`"
                icon="target"
                emphasis
                :hint="`${totals.done} of ${totals.steps} steps done`"
            />
            <StatCard
                label="Active goals"
                :value="String(totals.count)"
                icon="star"
                motion="pop"
                :hint="totals.reached ? `${totals.reached} completed` : 'None completed yet'"
            />
            <StatCard
                label="Steps left"
                :value="String(totals.steps - totals.done)"
                icon="tasks"
                motion="nudge"
                hint="Across every active goal"
            />
        </StatGrid>

        <div class="flex flex-wrap items-center justify-between gap-4">
            <FacetFilter v-model="viewFacet" label="Goals" :options="withoutAll(viewOptions)" />
            <SegmentedControl v-model="layout" label="Layout" :options="layoutOptions" icon-only size="sm" />
        </div>

        <ErrorState v-if="error" :message="error" @retry="run" />
        <div v-else-if="loading && !store.loaded" aria-hidden="true">
            <div v-if="layout === 'grid'" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <Skeleton v-for="n in 3" :key="n" class="h-48" />
            </div>
            <Card v-else class="flex flex-col gap-3">
                <Skeleton v-for="n in 6" :key="n" class="h-10" />
            </Card>
        </div>
        <GoalTimeline v-else-if="layout === 'timeline'" :goals="visible" />
        <KanbanBoard
            v-else-if="layout === 'board'"
            :columns="boardColumns"
            label="Life goals by status"
            empty="No goals"
            @move="moveGoal"
        >
            <template #card="{ item }"><GoalBoardCard :goal="item" /></template>
        </KanbanBoard>
        <GoalTable
            v-else-if="visible.length && layout === 'table'"
            :goals="visible"
            @edit="open"
            @delete="deleting = $event"
        />
        <template v-else-if="visible.length">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <GoalCard
                    v-for="goal in goalsPage.visible"
                    :key="goal.id"
                    :goal="goal"
                    @edit="open"
                    @delete="deleting = $event"
                />
            </div>
            <Pagination v-model:page="goalsPage.page" :last-page="goalsPage.lastPage" />
        </template>
        <EmptyState
            v-else
            icon="target"
            :title="store.goals.length ? 'No goals in this view' : 'No goals yet'"
            :message="
                store.goals.length
                    ? undefined
                    : 'Create a weekly or long-term goal, then link tasks to it to track progress.'
            "
        >
            <Button v-if="!store.goals.length" icon-start="add" @click="open(null)">Create a goal</Button>
        </EmptyState>

        <GoalFormDialog v-model:open="dialogOpen" :goal="editing" @saved="saved" />
        <ConfirmDialog
            :open="!!deleting"
            title="Delete goal?"
            :message="`“${deleting?.title}” will be deleted. Its tasks are kept and simply unlinked from the goal.`"
            :loading="deletingBusy"
            @update:open="!$event && (deleting = null)"
            @confirm="confirmDelete"
        />
    </div>
</template>
