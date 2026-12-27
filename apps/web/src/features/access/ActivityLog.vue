<script setup lang="ts">
import { api } from '@focus/api-client';
import { ACTIVITY_TYPES, LIMITS, type ActivityType } from '@focus/types';
import { formatDate } from '@/lib/dates';
import { actionLabel, activityTypeLabels, actionTone, eventDetail } from './labels';

const props = defineProps<{ user?: number }>();

const type = ref<ActivityType | ''>('');
const { data, loading, error, run } = useAsync((signal) =>
    api.access.activity(
        {
            page: page.value,
            ...(props.user && { user: props.user }),
            ...(search.value.trim() && { search: search.value.trim() }),
            ...(type.value && { type: type.value }),
        },
        { signal },
    ),
);
const typeOptions = ACTIVITY_TYPES.map((value) => ({ value, label: activityTypeLabels[value] }));
const search = ref('');
const page = ref(1);
let debounce: number | undefined;
function refilter(): void {
    if (page.value === 1) void run();
    else page.value = 1;
}
watch(search, () => {
    window.clearTimeout(debounce);
    debounce = window.setTimeout(refilter, 250);
});
watch(page, run);
onMounted(run);
onBeforeUnmount(() => window.clearTimeout(debounce));
const when = (value: string) => formatDate(value, { dateStyle: 'medium', timeStyle: 'short' });
watch(type, refilter);
</script>

<template>
    <div class="flex flex-col gap-6">
        <section aria-label="Filters" class="flex flex-wrap items-center gap-2">
            <SearchField
                id="activity-search"
                v-model="search"
                label="Search activity"
                placeholder="Search by email, address or device"
                :maxlength="LIMITS.search"
                class="w-full sm:w-96"
            />
            <FacetFilter v-model="type" label="Type" :options="typeOptions" />
        </section>
        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-64" />
        <template v-else-if="data.data.length">
            <Card :class="loading && 'opacity-60'">
                <Table caption="Activity" label="Activity">
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-full">What happened</TableHead>
                            <TableHead class="hidden md:table-cell">By</TableHead>
                            <TableHead class="hidden whitespace-nowrap md:table-cell">Address and device</TableHead>
                            <TableHead align="end">When</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="event in data.data" :key="event.id">
                            <TableCell>
                                <div class="flex min-w-0 flex-col items-start gap-1">
                                    <Badge dot :tone="actionTone(event.action)">{{ actionLabel(event.action) }}</Badge>
                                    <Text as="span" role="caption" tone="muted" class="break-words">{{
                                        [event.subject, eventDetail(event)].filter(Boolean).join(' · ')
                                    }}</Text>
                                    <Text as="span" role="caption" tone="muted" class="break-all md:hidden">{{
                                        [event.actor && `By ${event.actor}`, event.ip, event.device]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}</Text>
                                </div>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap md:table-cell">
                                <div class="flex flex-col">
                                    <span>{{ event.actor ?? 'Nobody signed in' }}</span>
                                    <Text v-if="event.actor_role" as="span" role="caption" tone="muted">{{
                                        event.actor_role
                                    }}</Text>
                                </div>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap md:table-cell">
                                <div class="flex flex-col">
                                    <span class="tabular-nums">{{ event.ip ?? 'No address' }}</span>
                                    <Text as="span" role="caption" tone="muted">{{
                                        event.device ?? 'Not recorded'
                                    }}</Text>
                                </div>
                            </TableCell>
                            <TableCell align="end" class="whitespace-nowrap text-fg-muted">{{
                                when(event.created_at)
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>
            <Pagination v-if="data.meta.last_page > 1" v-model:page="page" :last-page="data.meta.last_page" />
        </template>
        <EmptyState
            v-else
            icon="history"
            :title="search || type ? 'Nothing matches' : 'Nothing yet'"
            message="Sign-ins, account and role changes show up here."
        />
    </div>
</template>
