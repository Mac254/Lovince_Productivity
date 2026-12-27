<script setup lang="ts">
import { api } from '@focus/api-client';
import { LIMITS } from '@focus/types';
import { formatDate } from '@/lib/dates';

const props = defineProps<{ user?: number }>();

const { data, loading, error, run } = useAsync((signal) =>
    api.access.usage(
        {
            page: page.value,
            ...(props.user && { user: props.user }),
            ...(search.value.trim() && { search: search.value.trim() }),
        },
        { signal },
    ),
);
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
</script>

<template>
    <div class="flex flex-col gap-6">
        <SearchField
            id="usage-search"
            v-model="search"
            label="Search resource use"
            placeholder="Search by person, area, address or device"
            :maxlength="LIMITS.search"
            class="w-full sm:w-96"
        />
        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-64" />
        <template v-else-if="data.data.length">
            <Card :class="loading && 'opacity-60'">
                <Table caption="Resource use" label="Resource use">
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-full">Resource</TableHead>
                            <TableHead class="hidden md:table-cell">Address and device</TableHead>
                            <TableHead align="end">Loads</TableHead>
                            <TableHead align="end">Changes</TableHead>
                            <TableHead align="end" class="hidden md:table-cell">Last used</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in data.data" :key="row.id">
                            <TableCell>
                                <div class="flex min-w-0 flex-col">
                                    <span class="font-medium">{{ row.area }}</span>
                                    <Text v-if="!props.user" as="span" role="caption" tone="muted" class="break-all">{{
                                        row.user.email
                                    }}</Text>
                                    <Text as="span" role="caption" tone="muted" class="break-words md:hidden"
                                        >{{ row.ip }} · {{ row.device }} · {{ when(row.last_used_at) }}</Text
                                    >
                                </div>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap md:table-cell">
                                <div class="flex flex-col">
                                    <span class="tabular-nums">{{ row.ip }}</span>
                                    <Text as="span" role="caption" tone="muted">{{ row.device }}</Text>
                                </div>
                            </TableCell>
                            <TableCell align="end" class="tabular-nums">{{ row.views }}</TableCell>
                            <TableCell align="end" class="tabular-nums">{{ row.changes }}</TableCell>
                            <TableCell align="end" class="hidden whitespace-nowrap text-fg-muted md:table-cell">{{
                                when(row.last_used_at)
                            }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>
            <Pagination v-if="data.meta.last_page > 1" v-model:page="page" :last-page="data.meta.last_page" />
        </template>
        <EmptyState
            v-else
            icon="metrics"
            :title="search ? 'Nothing matches' : 'Nothing used yet'"
            message="Each part of the app someone opens is counted here."
        />
    </div>
</template>
