<script setup lang="ts">
import type { Goal } from '@focus/types';
import { quarterSpan } from '@focus/ui';
import { goalTimeframeLabels } from '@/lib/labels';

defineProps<{ goal: Goal }>();
</script>

<template>
    <div class="flex flex-col gap-2">
        <span class="flex items-center gap-2">
            <ToneDot :tone="goal.tone" />
            <RouterLink
                :to="{ name: 'goal-detail', params: { id: goal.id } }"
                class="min-w-0 text-label font-semibold break-words underline-offset-4 hover:underline"
                >{{ goal.title }}</RouterLink
            >
        </span>
        <Meter
            :value="goal.completed_tasks_count"
            :max="goal.tasks_count"
            :label="`${goal.title}: ${goal.progress}% of its steps done`"
            :value-text="`${goal.progress}%`"
            tone="accent"
        />
        <Text as="span" role="caption" tone="muted" tabular>
            {{ goal.tasks_count ? `${goal.completed_tasks_count} of ${goal.tasks_count} steps` : 'No steps yet' }}
            · {{ quarterSpan(goal.start_date, goal.target_date) ?? goalTimeframeLabels[goal.timeframe] }}
        </Text>
    </div>
</template>
