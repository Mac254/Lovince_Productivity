<script setup lang="ts">
import { api } from '@focus/api-client';
import type { IsoDate } from '@focus/types';
import { formatMinutes, relativeTime } from '@/lib/dates';

const props = defineProps<{ from: IsoDate; to: IsoDate }>();

const { data, loading, error, run } = useAsync((signal) => api.trackedTime.get(props.from, props.to, { signal }));
watch(
    () => [props.from, props.to],
    () => void run(),
);
onMounted(run);

const groups = computed(() =>
    data.value
        ? [
              { key: 'work', title: 'Work', items: data.value.work },
              { key: 'reading', title: 'Reading', items: data.value.reading },
              { key: 'listening', title: 'Listening', items: data.value.listening },
          ].filter((group) => group.items.length)
        : [],
);
</script>

<template>
    <Card as="section" aria-labelledby="tracked-heading" :class="['gap-6', loading && data && 'opacity-60']">
        <CardHeader title="On this computer" title-id="tracked-heading" icon="monitor" />

        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-32" />
        <EmptyState
            v-else-if="!groups.length"
            icon="monitor"
            title="Nothing recorded"
            message="Projects, reading and listening recorded on this computer show up here."
        />
        <template v-else>
            <dl class="grid grid-cols-2 gap-4">
                <div class="flex flex-col-reverse gap-1">
                    <dt class="text-caption text-fg-muted">At the computer</dt>
                    <dd class="text-lead font-semibold tabular">{{ formatMinutes(data.total) || '0m' }}</dd>
                </div>
                <div class="flex flex-col-reverse gap-1">
                    <dt class="text-caption text-fg-muted">Listening alongside</dt>
                    <dd class="text-lead font-semibold tabular">{{ formatMinutes(data.listening_total) || '0m' }}</dd>
                </div>
            </dl>
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <section
                    v-for="group in groups"
                    :key="group.key"
                    :aria-labelledby="`tracked-${group.key}`"
                    class="min-w-0"
                >
                    <h3 :id="`tracked-${group.key}`" class="text-caption text-fg-muted">{{ group.title }}</h3>
                    <ul class="flex flex-col divide-y divide-border">
                        <li
                            v-for="item in group.items.slice(0, 8)"
                            :key="`${item.kind}-${item.name}`"
                            class="flex items-center justify-between gap-3 py-3"
                        >
                            <span class="flex min-w-0 flex-col">
                                <span class="truncate text-label font-semibold">{{ item.name }}</span>
                                <span v-if="item.detail || item.logged" class="truncate text-caption text-fg-muted">
                                    {{ [item.detail, item.logged && 'added to your log'].filter(Boolean).join(' · ') }}
                                </span>
                            </span>
                            <span class="shrink-0 text-label tabular">{{ formatMinutes(item.minutes) }}</span>
                        </li>
                    </ul>
                </section>
            </div>
            <Text v-if="data.synced_at" role="caption" tone="muted">Updated {{ relativeTime(data.synced_at) }}</Text>
        </template>
    </Card>
</template>
