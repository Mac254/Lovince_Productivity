<script setup lang="ts">
import type { FinancialGoal } from '@focus/types';
import { formatMoney, goalKindIcons, goalPercent } from './money';

defineProps<{ goal: FinancialGoal }>();
</script>

<template>
    <div class="flex flex-col gap-2">
        <span class="flex items-center gap-2">
            <Icon :name="goalKindIcons[goal.kind]" class="shrink-0 text-highlight-fg" />
            <span class="min-w-0 text-label font-semibold break-words">{{ goal.name }}</span>
        </span>
        <Meter
            :value="goal.saved"
            :max="goal.target_amount"
            :label="`${goal.name}: ${goalPercent(goal)}% of the target saved`"
            :value-text="`${goalPercent(goal)}%`"
            :tone="goal.achieved ? 'highlight' : 'accent'"
        />
        <Text as="span" role="caption" tone="muted" tabular>
            {{ formatMoney(goal.saved, goal.currency) }} of {{ formatMoney(goal.target_amount, goal.currency) }}
        </Text>
    </div>
</template>
