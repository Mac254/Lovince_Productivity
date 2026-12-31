<script setup lang="ts">
import type { Goal } from '@focus/types';
import type { MenuItem, ProgressTileFact } from '@focus/ui';
import { formatDate } from '@/lib/dates';
import { goalStatusLabels, goalTimeframeLabels } from '@/lib/labels';
import { toneText } from '@/lib/tones';
import { quarterSpan } from '@focus/ui';

const props = defineProps<{ goal: Goal }>();
const emit = defineEmits<{ edit: [goal: Goal]; delete: [goal: Goal] }>();

const menu = computed<MenuItem[]>(() => [
    { label: 'Edit goal', icon: 'edit', onSelect: () => emit('edit', props.goal) },
    { label: 'Delete goal', icon: 'trash', destructive: true, onSelect: () => emit('delete', props.goal) },
]);

const caption = computed(() =>
    [goalTimeframeLabels[props.goal.timeframe], props.goal.status !== 'active' && goalStatusLabels[props.goal.status]]
        .filter(Boolean)
        .join(' · '),
);

const facts = computed<[ProgressTileFact, ProgressTileFact]>(() => {
    const { tasks_count: total, completed_tasks_count: done, target_date: target } = props.goal;
    return [
        { label: 'Steps left', value: total ? String(total - done) : '—' },
        {
            label: target ? `By ${formatDate(target, { day: 'numeric', month: 'short', year: 'numeric' })}` : 'No date',
            value: quarterSpan(props.goal.start_date, props.goal.target_date) ?? '—',
        },
    ];
});
</script>

<template>
    <ProgressTile
        :id="`goal-${goal.id}`"
        :title="goal.title"
        :to="{ name: 'goal-detail', params: { id: goal.id } }"
        :caption="caption"
        icon="target"
        :icon-class="toneText[goal.tone]"
        :percent="goal.progress"
        :reached="goal.status === 'completed'"
        :ring-label="`${goal.title}: ${goal.progress}% of its steps done`"
        :value="goal.tasks_count ? `${goal.completed_tasks_count} of ${goal.tasks_count}` : 'No steps yet'"
        :value-hint="
            goal.tasks_count ? (goal.tasks_count === 1 ? 'step done' : 'steps done') : 'Add tasks to this goal'
        "
        :facts="facts"
        :menu="menu"
        :muted="goal.status === 'cancelled'"
    >
        <Button variant="ghost" size="sm" icon-end="arrow-right" :to="{ name: 'goal-detail', params: { id: goal.id } }"
            >Open goal</Button
        >
    </ProgressTile>
</template>
