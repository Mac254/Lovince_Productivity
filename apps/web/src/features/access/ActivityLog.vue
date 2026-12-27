<script setup lang="ts">
import { api } from '@focus/api-client';
import { formatDate } from '@/lib/dates';
import { actionLabel, eventDetail } from './labels';

const page = ref(1);
const { data, loading, error, run } = useAsync((signal) => api.access.activity(page.value, { signal }));

watch(page, run);
onMounted(run);
</script>

<template>
    <div class="flex flex-col gap-6">
        <Text tone="muted"
            >Changes to accounts, roles and sign-ups. What people do with their own data isn’t logged.</Text
        >
        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-64" />
        <template v-else-if="data.data.length">
            <Card :class="loading && 'opacity-60'">
                <Table caption="Activity" label="Activity">
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-full">What happened</TableHead>
                            <TableHead class="hidden md:table-cell">By</TableHead>
                            <TableHead align="end">When</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="event in data.data" :key="event.id">
                            <TableCell>
                                <div class="flex min-w-0 flex-col">
                                    <span class="font-medium">{{ actionLabel(event.action) }}</span>
                                    <Text as="span" role="caption" tone="muted" class="break-words">{{
                                        [event.subject, eventDetail(event)].filter(Boolean).join(' · ')
                                    }}</Text>
                                    <Text
                                        v-if="event.actor"
                                        as="span"
                                        role="caption"
                                        tone="muted"
                                        class="break-all md:hidden"
                                        >By {{ event.actor }}</Text
                                    >
                                </div>
                            </TableCell>
                            <TableCell class="hidden text-fg-muted md:table-cell">{{ event.actor ?? '—' }}</TableCell>
                            <TableCell align="end" class="whitespace-nowrap text-fg-muted">{{
                                formatDate(event.created_at, { dateStyle: 'medium', timeStyle: 'short' })
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>
            <Pagination v-if="data.meta.last_page > 1" v-model:page="page" :last-page="data.meta.last_page" />
        </template>
        <EmptyState v-else icon="history" title="Nothing yet" message="Account and role changes show up here." />
    </div>
</template>
