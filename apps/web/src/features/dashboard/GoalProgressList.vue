<script setup lang="ts">
import type { Goal } from '@focus/types';
import { toneSubtle } from '@/lib/tones';

/** Active goals as tinted rows: title, tasks done and a progress bar, each opening the goal. */
defineProps<{ goals: Goal[] }>();

const summary = (goal: Goal) =>
    goal.tasks_count === 0
        ? 'No tasks yet'
        : `${goal.completed_tasks_count} of ${goal.tasks_count} ${goal.tasks_count === 1 ? 'task' : 'tasks'}`;
</script>

<template>
    <ul class="flex flex-col gap-3">
        <li v-for="goal in goals" :key="goal.id">
            <RouterLink
                :to="{ name: 'goal-detail', params: { id: goal.id } }"
                :class="[
                    'flex flex-col gap-3 rounded-md p-4 text-fg transition-shadow duration-(--duration-instant) hover:ring-1 hover:ring-border-hover',
                    toneSubtle[goal.tone],
                ]"
            >
                <span class="flex items-center gap-3">
                    <span
                        class="inline-flex size-(--control-sm) shrink-0 items-center justify-center rounded-md bg-surface"
                    >
                        <ToneDot :tone="goal.tone" />
                    </span>
                    <span class="min-w-0 flex-1 truncate font-semibold">{{ goal.title }}</span>
                </span>
                <span class="flex items-baseline justify-between gap-2 text-label">
                    <span class="truncate text-fg-muted tabular">{{ summary(goal) }}</span>
                    <span class="shrink-0 font-semibold tabular">{{ goal.progress }}%</span>
                </span>
                <ProgressBar
                    :value="goal.progress"
                    :label="`${goal.title} progress`"
                    :tone="goal.progress === 100 ? 'highlight' : 'accent'"
                />
            </RouterLink>
        </li>
    </ul>
</template>
