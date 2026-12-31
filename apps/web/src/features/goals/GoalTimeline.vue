<script setup lang="ts">
import { api } from '@focus/api-client';
import type { Goal, Task } from '@focus/types';
import { formatDate, todayIso } from '@/lib/dates';
import { toneDot, toneSubtle } from '@/lib/tones';
import { QUARTERS, planningYear, quarterOf, timelineRows } from './timeline';

const props = defineProps<{ goals: Goal[] }>();

const today = todayIso();
const year = ref(planningYear(today));
const currentQuarter = computed(() => (Number(today.slice(0, 4)) === year.value ? quarterOf(today) : -1));

const { data, loading, error, run } = useAsync(async (signal): Promise<Task[]> => {
    const found: Task[] = [];
    for (let page = 1; ; page++) {
        const result = await api.tasks.list(
            { year: year.value, has_goal: true, sort: 'due_date', direction: 'asc', per_page: 100, page },
            { signal },
        );
        found.push(...result.data);
        if (page >= result.meta.last_page) return found;
    }
});
watch(year, run, { immediate: true });

const rows = computed(() => timelineRows(props.goals, data.value ?? [], year.value));
</script>

<template>
    <section aria-labelledby="goal-timeline-title" class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading id="goal-timeline-title" :level="2" role="title">{{ year }} timeline</Heading>
            <div class="flex items-center gap-2" role="group" aria-label="Year">
                <IconButton icon="chevron-left" label="Previous year" size="sm" @click="year--" />
                <p class="min-w-16 text-center text-label font-semibold tabular" aria-live="polite">{{ year }}</p>
                <IconButton icon="chevron-right" label="Next year" size="sm" @click="year++" />
            </div>
        </div>

        <ErrorState v-if="error" :message="error" @retry="run" />
        <Card v-else-if="loading && !data" class="flex flex-col gap-3" aria-hidden="true">
            <Skeleton v-for="n in 5" :key="n" class="h-16" />
        </Card>
        <EmptyState
            v-else-if="!rows.length"
            icon="calendar-range"
            :title="`No goals in ${year}`"
            message="Give a goal start and target dates, or steps due this year, to see it here."
        />
        <Card v-else class="gap-0 p-0">
            <div class="hidden grid-cols-5 gap-2 border-b border-border p-4 sm:grid">
                <Text as="span" role="label" tone="muted">Goal</Text>
                <div v-for="(quarter, index) in QUARTERS" :key="quarter.label" class="flex items-baseline gap-2">
                    <Text as="span" role="label" class="font-semibold">{{ quarter.label }}</Text>
                    <Text as="span" role="label" tone="muted">{{ quarter.months }}</Text>
                    <Badge v-if="index === currentQuarter" tone="accent">Now</Badge>
                </div>
            </div>
            <ol class="divide-y divide-border">
                <li v-for="row in rows" :key="row.goal.id" class="grid grid-cols-1 gap-2 p-4 sm:grid-cols-5">
                    <div class="flex min-w-0 flex-col gap-1 pb-2 sm:pr-2 sm:pb-0">
                        <span class="flex items-center gap-2">
                            <ToneDot :tone="row.goal.tone" />
                            <RouterLink
                                :to="{ name: 'goal-detail', params: { id: row.goal.id } }"
                                class="min-w-0 text-label font-semibold break-words underline-offset-4 hover:underline"
                                >{{ row.goal.title }}</RouterLink
                            >
                        </span>
                        <Text role="label" tone="muted" tabular>
                            {{ row.total ? `${row.done} of ${row.total} steps done` : 'No steps this year' }}
                        </Text>
                    </div>
                    <div
                        v-for="(steps, index) in row.steps"
                        :key="index"
                        :class="[
                            'flex flex-col gap-2 rounded-md p-3',
                            row.active[index] && toneSubtle[row.goal.tone],
                            !row.active[index] && !steps.length && 'max-sm:hidden',
                        ]"
                    >
                        <span
                            v-if="row.active[index]"
                            aria-hidden="true"
                            :class="['h-1 rounded-full', toneDot[row.goal.tone]]"
                        />
                        <Text as="span" role="label" class="font-semibold sm:hidden">{{ QUARTERS[index]?.label }}</Text>
                        <ul v-if="steps.length" class="flex flex-col gap-2">
                            <li v-for="step in steps" :key="step.id" class="flex flex-col">
                                <Text as="span" role="label" tone="muted" tabular>{{ formatDate(step.due_date) }}</Text>
                                <RouterLink
                                    :to="{ name: 'task-detail', params: { id: step.id } }"
                                    :class="[
                                        'text-label break-words underline-offset-4 hover:underline',
                                        step.status === 'completed' && 'text-fg-muted line-through',
                                    ]"
                                    >{{ step.title }}</RouterLink
                                >
                            </li>
                        </ul>
                    </div>
                </li>
            </ol>
        </Card>
    </section>
</template>
