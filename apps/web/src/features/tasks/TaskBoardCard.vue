<script setup lang="ts">
import type { Task } from '@focus/types';
import { dueLabel } from '@/lib/dates';
import { taskPriorityLabels, taskPriorityTones } from '@/lib/labels';

defineProps<{ task: Task; showGoal?: boolean }>();
</script>

<template>
    <div class="flex flex-col gap-2">
        <RouterLink
            :to="{ name: 'task-detail', params: { id: task.id } }"
            :class="[
                'text-label font-semibold break-words underline-offset-4 hover:underline',
                task.status === 'completed' && 'text-fg-muted line-through',
            ]"
            >{{ task.title }}</RouterLink
        >
        <div class="flex flex-wrap items-center gap-2">
            <Text
                v-if="task.due_date && task.status !== 'completed'"
                as="span"
                role="caption"
                :tone="task.is_overdue ? 'danger' : 'muted'"
                tabular
                >{{ dueLabel(task.due_date) }}</Text
            >
            <Badge
                v-if="task.priority === 'high' || task.priority === 'urgent'"
                :tone="taskPriorityTones[task.priority]"
                >{{ taskPriorityLabels[task.priority] }}</Badge
            >
        </div>
        <Text v-if="showGoal && task.goal" as="span" role="caption" tone="muted" class="flex items-center gap-2">
            <ToneDot v-if="task.goal.tone" :tone="task.goal.tone" />
            <span class="truncate">{{ task.goal.title }}</span>
        </Text>
    </div>
</template>
