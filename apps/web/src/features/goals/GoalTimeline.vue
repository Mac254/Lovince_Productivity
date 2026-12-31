<script setup lang="ts">
import { api } from '@focus/api-client';
import type { Goal, Task } from '@focus/types';
import { planningYear } from '@focus/ui';
import { todayIso } from '@/lib/dates';
import { timelineRows } from './timeline';

const props = defineProps<{ goals: Goal[] }>();

const today = todayIso();
const year = ref(planningYear(today));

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
    <QuarterTimeline v-model:year="year" :rows="rows" :today="today" name-label="Goal">
        <template v-if="error || (loading && !data) || !rows.length" #status>
            <ErrorState v-if="error" :message="error" @retry="run" />
            <Card v-else-if="loading && !data" class="flex flex-col gap-3" aria-hidden="true">
                <Skeleton v-for="n in 5" :key="n" class="h-16" />
            </Card>
            <EmptyState
                v-else
                icon="calendar-range"
                :title="`No goals in ${year}`"
                message="Give a goal start and target dates, or steps due this year, to see it here."
            />
        </template>
    </QuarterTimeline>
</template>
