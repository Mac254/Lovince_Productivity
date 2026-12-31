<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import type { Currency, FinancialGoal } from '@focus/types';
import type { MenuItem, ProgressTileFact } from '@focus/ui';
import { planningYear } from '@focus/ui';
import { daysUntil, formatDate, todayIso } from '@/lib/dates';
import { savingsBoardColumns, type SavingsBoardItem } from '@/features/accounting/savingsBoard';
import { savingsTimelineRows } from '@/features/accounting/savingsTimeline';
import { useAccountingLists } from '@/features/accounting/useAccounting';
import { formatMoney, goalKindIcons, goalKindLabels, goalPercent } from '@/features/accounting/money';

const toast = useToast();
const lists = useAccountingLists();
const showArchived = ref(false);
const { data, loading, error, run } = useAsync((signal) => api.accounting.goals.list({ archived: true }, { signal }));

const layout = useViewMode('money-goals');
const layoutOptions = viewModeOptions
    .filter((option) => option.value === 'grid')
    .concat(
        { value: 'timeline', label: 'Timeline view', icon: 'calendar-range' },
        { value: 'board', label: 'Board view', icon: 'dashboard' },
    );
const boardColumns = computed(() => savingsBoardColumns(data.value ?? []));

function moveOnBoard({ goal }: SavingsBoardItem, column: string): void {
    if (column === 'archived') void setArchived(goal, true);
    else if (goal.archived) void setArchived(goal, false);
    else toast.info(`“${goal.name}” has reached its target, so it stays in Reached.`);
}
const today = todayIso();
const year = ref(planningYear(today));
const timelineRows = computed(() => savingsTimelineRows(data.value ?? [], year.value, today));
const goals = computed(() => (data.value ?? []).filter((g) => showArchived.value || !g.archived));
const archivedCount = computed(() => (data.value ?? []).filter((g) => g.archived).length);
const currencies = computed(() => [...new Set(lists.accounts.value.map((a) => a.currency))].sort() as Currency[]);

const totals = computed(() => {
    const open = (data.value ?? []).filter((g) => !g.archived);
    const currency = open[0]?.currency ?? currencies.value[0] ?? 'KES';
    const same = open.filter((g) => g.currency === currency);
    return {
        currency,
        mixed: same.length !== open.length,
        count: open.length,
        reached: open.filter((g) => g.achieved).length,
        saved: same.reduce((sum, g) => sum + Math.max(0, Math.min(g.saved, g.target_amount)), 0),
        target: same.reduce((sum, g) => sum + g.target_amount, 0),
        monthly: same.reduce((sum, g) => sum + (g.monthly_needed ?? 0), 0),
    };
});

const formOpen = ref(false);
const editing = ref<FinancialGoal | null>(null);
const contributing = ref<FinancialGoal | null>(null);
const contributionOpen = ref(false);
const archiving = ref<FinancialGoal | null>(null);
const deleting = ref<FinancialGoal | null>(null);
const busy = ref(false);

function open(goal: FinancialGoal | null): void {
    editing.value = goal;
    formOpen.value = true;
}

function contribute(goal: FinancialGoal): void {
    contributing.value = goal;
    contributionOpen.value = true;
}

function deadline(goal: FinancialGoal): string | null {
    if (!goal.target_date) return null;
    const days = daysUntil(goal.target_date);
    const date = formatDate(goal.target_date, { day: 'numeric', month: 'short', year: 'numeric' });
    if (goal.achieved) return `Target ${date}`;
    if (days < 0) return `Was due ${date}`;
    return days === 0 ? 'Due today' : `By ${date}`;
}

function caption(goal: FinancialGoal): string {
    return [goalKindLabels[goal.kind], goal.account?.name, goal.archived && 'archived'].filter(Boolean).join(' · ');
}

function facts(goal: FinancialGoal): [ProgressTileFact, ProgressTileFact] {
    return [
        {
            label: goal.achieved ? 'Target' : 'Still to save',
            value: formatMoney(goal.achieved ? goal.target_amount : goal.remaining, goal.currency),
        },
        {
            label: deadline(goal) ?? 'No date',
            value: goal.monthly_needed === null ? '—' : `${formatMoney(goal.monthly_needed, goal.currency)} a month`,
        },
    ];
}

function menu(goal: FinancialGoal): MenuItem[] {
    return [
        { label: 'Edit', icon: 'edit', onSelect: () => open(goal) },
        ...(!goal.account && !goal.archived
            ? [{ label: 'Add or take out money', icon: 'add' as const, onSelect: () => contribute(goal) }]
            : []),
        goal.archived
            ? { label: 'Restore', icon: 'undo', onSelect: () => setArchived(goal, false) }
            : { label: 'Archive', icon: 'lock', onSelect: () => (archiving.value = goal) },
        { label: 'Delete', icon: 'trash', destructive: true, onSelect: () => (deleting.value = goal) },
    ];
}

async function act(work: () => Promise<unknown>, success: string, failure: string): Promise<void> {
    busy.value = true;
    try {
        await work();
        toast.success(success);
        archiving.value = null;
        deleting.value = null;
        await run();
    } catch (e) {
        toast.error(errorMessage(e, failure));
    } finally {
        busy.value = false;
    }
}

const setArchived = (goal: FinancialGoal, archived: boolean) =>
    act(
        () => api.accounting.goals.update(goal.id, { archived }),
        archived ? 'Goal archived' : 'Goal restored',
        'Could not update the goal.',
    );
const confirmDelete = () =>
    deleting.value &&
    act(() => api.accounting.goals.remove(deleting.value!.id), 'Goal deleted', 'Could not delete the goal.');

onMounted(() => Promise.all([run(), lists.load()]));
</script>

<template>
    <div class="flex flex-col gap-8">
        <PageHeader
            title="Savings goals"
            title-id="page-title"
            description="Savings, an emergency fund or an investment: set a target and watch it fill up."
        >
            <template #actions>
                <Button icon-start="add" @click="open(null)">New savings goal</Button>
            </template>
        </PageHeader>

        <ErrorState v-if="error" :message="error" @retry="run" />
        <div v-else-if="loading && !data" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-hidden="true">
            <Skeleton v-for="n in 3" :key="n" class="h-48" />
        </div>
        <EmptyState
            v-else-if="data && !data.length"
            icon="target"
            title="No savings goals yet"
            message="Start with an emergency fund, or save towards something specific. Link the account you keep the money in, or record what you put aside."
        >
            <Button icon-start="add" @click="open(null)">New savings goal</Button>
        </EmptyState>
        <template v-else-if="data">
            <StatGrid label="Savings goals in numbers">
                <StatCard
                    label="Saved"
                    :value="formatMoney(totals.saved, totals.currency)"
                    icon="wallet"
                    emphasis
                    :hint="`of ${formatMoney(totals.target, totals.currency)}${totals.mixed ? ` in ${totals.currency}` : ''}`"
                />
                <StatCard
                    label="Goals"
                    :value="String(totals.count)"
                    icon="target"
                    motion="pop"
                    :hint="totals.reached ? `${totals.reached} reached` : 'None reached yet'"
                />
                <StatCard
                    label="Each month"
                    :value="formatMoney(totals.monthly, totals.currency)"
                    icon="calendar-clock"
                    motion="nudge"
                    hint="To reach every dated goal on time"
                />
            </StatGrid>

            <div class="flex justify-end">
                <SegmentedControl v-model="layout" label="Layout" :options="layoutOptions" icon-only size="sm" />
            </div>

            <QuarterTimeline
                v-if="layout === 'timeline'"
                v-model:year="year"
                :rows="timelineRows"
                :today="today"
                name-label="Savings goal"
            >
                <template v-if="!timelineRows.length" #status>
                    <EmptyState
                        icon="calendar-range"
                        :title="`No savings goals in ${year}`"
                        message="Give a savings goal a target date to plan it across the year."
                    />
                </template>
            </QuarterTimeline>
            <KanbanBoard
                v-else-if="layout === 'board'"
                :columns="boardColumns"
                label="Savings goals by state"
                empty="No goals"
                @move="moveOnBoard"
            >
                <template #card="{ item }"><SavingsGoalBoardCard :goal="item.goal" /></template>
            </KanbanBoard>
            <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <ProgressTile
                    v-for="goal in goals"
                    :id="`goal-${goal.id}`"
                    :key="goal.id"
                    :title="goal.name"
                    :caption="caption(goal)"
                    :icon="goalKindIcons[goal.kind]"
                    :percent="goalPercent(goal)"
                    :reached="goal.achieved"
                    :ring-label="`${goal.name}: ${goalPercent(goal)}% of the target saved`"
                    :value="formatMoney(goal.saved, goal.currency)"
                    :value-hint="`of ${formatMoney(goal.target_amount, goal.currency)}`"
                    :facts="facts(goal)"
                    :menu="menu(goal)"
                    :muted="goal.archived"
                >
                    <Button
                        v-if="!goal.account && !goal.archived"
                        variant="outline"
                        size="sm"
                        icon-start="add"
                        @click="contribute(goal)"
                        >Add money</Button
                    >
                    <Button
                        v-else-if="goal.account"
                        variant="ghost"
                        size="sm"
                        icon-end="arrow-right"
                        :to="{ name: 'transactions', query: { account: goal.account.id } }"
                        >{{ goal.account.name }} transactions</Button
                    >
                </ProgressTile>
            </div>
            <div v-if="archivedCount && layout !== 'board'" class="flex items-center gap-3">
                <Switch v-model="showArchived" label="Show archived goals" />
                <Text as="span" tone="muted">Show {{ archivedCount }} archived</Text>
            </div>
        </template>

        <FinancialGoalFormDialog
            v-model:open="formOpen"
            :goal="editing"
            :accounts="lists.accounts.value"
            :currencies="currencies.length ? currencies : ['KES']"
            @saved="run"
        />
        <GoalContributionDialog v-model:open="contributionOpen" :goal="contributing" @changed="run" />
        <ConfirmDialog
            :open="!!archiving"
            title="Archive goal?"
            :message="`“${archiving?.name}” moves out of your goals list. You can restore it any time.`"
            confirm-label="Archive"
            :loading="busy"
            @update:open="!$event && (archiving = null)"
            @confirm="archiving && setArchived(archiving, true)"
        />
        <ConfirmDialog
            :open="!!deleting"
            title="Delete goal?"
            :message="
                deleting?.account
                    ? `“${deleting?.name}” goes. ${deleting?.account.name} and its transactions stay as they are.`
                    : `“${deleting?.name}” and the money recorded against it go for good.`
            "
            :loading="busy"
            @update:open="!$event && (deleting = null)"
            @confirm="confirmDelete"
        />
    </div>
</template>
