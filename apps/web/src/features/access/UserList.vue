<script setup lang="ts">
import { api } from '@focus/api-client';
import { ACCOUNT_STATUSES, LIMITS, type AccountStatus, type ManagedUser } from '@focus/types';
import { formatDate, relativeTime } from '@/lib/dates';
import { accountStatusLabels, accountStatusTones } from './labels';
import { useUserActions } from './useUserActions';

const auth = useAuthStore();

const search = ref('');
const status = ref<AccountStatus | ''>('');
const role = ref<number | ''>('');
const page = ref(1);
const filtered = computed(() => Boolean(search.value.trim() || status.value || role.value));

const users = useAsync((signal) =>
    api.access.users(
        {
            page: page.value,
            ...(search.value.trim() && { search: search.value.trim() }),
            ...(status.value && { status: status.value }),
            ...(role.value && { role: role.value }),
        },
        { signal },
    ),
);
const { data, loading, error, run } = users;
const roles = useAsync((signal) => api.access.roles({ signal }));
const roleOptions = computed(() => (roles.data.value?.roles ?? []).map(({ id, name }) => ({ value: id, label: name })));

const actions = useUserActions(() => void run());

const counts = computed(() => data.value?.meta.counts ?? { active: 0, pending: 0, suspended: 0 });
const total = computed(() => ACCOUNT_STATUSES.reduce((sum, value) => sum + counts.value[value], 0));
const statusTabs = computed(() => [
    { value: '' as const, label: 'All' },
    ...ACCOUNT_STATUSES.map((value) => ({
        value,
        label: `${value === 'pending' ? 'Waiting' : accountStatusLabels[value]} ${counts.value[value]}`,
    })),
]);

let debounce: number | undefined;
function refilter(): void {
    if (page.value === 1) void run();
    else page.value = 1;
}
watch(search, () => {
    window.clearTimeout(debounce);
    debounce = window.setTimeout(refilter, 250);
});
watch([status, role], refilter);
watch(page, run);
onMounted(() => {
    void run();
    void roles.run();
});
onBeforeUnmount(() => window.clearTimeout(debounce));

function clear(): void {
    search.value = '';
    status.value = '';
    role.value = '';
}

const lastSeen = (user: ManagedUser) => (user.last_login_at ? relativeTime(user.last_login_at) : 'Never');
const lastSeenFull = (user: ManagedUser) =>
    user.last_login_at ? formatDate(user.last_login_at, { dateStyle: 'medium', timeStyle: 'short' }) : undefined;
const joined = (user: ManagedUser) => (user.created_at ? formatDate(user.created_at, { dateStyle: 'medium' }) : '—');
</script>

<template>
    <div class="flex flex-col gap-6">
        <StatGrid v-if="data" label="People in numbers" class="max-md:hidden">
            <StatCard label="People" :value="total" icon="users" emphasis hint="With an account" />
            <StatCard
                label="Active"
                :value="counts.active"
                icon="check"
                :hint="counts.active === total ? 'Everyone can sign in' : 'Can sign in'"
            />
            <StatCard
                label="Waiting"
                :value="counts.pending"
                icon="hourglass"
                :hint="counts.pending ? 'Need your approval' : 'Nobody to approve'"
            />
            <StatCard
                label="Suspended"
                :value="counts.suspended"
                icon="forbidden"
                :hint="counts.suspended ? 'Can’t sign in' : 'Nobody suspended'"
            />
        </StatGrid>

        <Alert v-if="counts.pending && status !== 'pending'" tone="warning" icon="hourglass">
            <span class="flex flex-wrap items-center justify-between gap-3">
                <span
                    >{{ counts.pending }} {{ counts.pending === 1 ? 'person is' : 'people are' }} waiting for
                    approval.</span
                >
                <Button size="sm" variant="outline" @click="status = 'pending'">Review</Button>
            </span>
        </Alert>

        <section aria-label="Filters" class="flex flex-col gap-3">
            <div class="flex items-center gap-2">
                <SearchField
                    id="user-search"
                    v-model="search"
                    label="Search people"
                    placeholder="Search people"
                    :maxlength="LIMITS.search"
                    class="min-w-0 flex-1 sm:w-96 sm:flex-none"
                />
                <Button
                    v-if="auth.can('access.create_users')"
                    icon-start="user-add"
                    class="shrink-0 sm:ml-auto"
                    @click="actions.edit(null)"
                    ><span class="max-sm:sr-only">Add person</span></Button
                >
            </div>
            <div class="flex min-w-0 items-center gap-2">
                <FacetFilter v-model="role" label="Role" :options="roleOptions" class="shrink-0" />
                <ChipGroup v-model="status" label="Status" :options="statusTabs" scroll />
                <Button v-if="filtered" variant="ghost" size="sm" icon-start="close" class="shrink-0" @click="clear"
                    >Clear</Button
                >
            </div>
        </section>

        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-64" />
        <template v-else-if="data.data.length">
            <Card :class="loading && 'opacity-60'">
                <Table caption="People" label="People">
                    <TableHeader class="max-md:hidden">
                        <TableRow>
                            <TableHead class="w-full">Person</TableHead>
                            <TableHead class="hidden md:table-cell">Role</TableHead>
                            <TableHead class="hidden md:table-cell">Status</TableHead>
                            <TableHead class="hidden lg:table-cell">Last sign-in</TableHead>
                            <TableHead class="hidden xl:table-cell">Joined</TableHead>
                            <TableHead align="end"><VisuallyHidden>Actions</VisuallyHidden></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="user in data.data" :key="user.id">
                            <TableCell>
                                <div class="flex min-w-0 items-center gap-3">
                                    <Avatar :name="user.name" class="max-sm:hidden" />
                                    <div class="flex min-w-0 flex-col items-start gap-1">
                                        <span class="flex flex-wrap items-center gap-2">
                                            <RouterLink
                                                :to="{ name: 'user-detail', params: { id: user.id } }"
                                                class="font-semibold break-words underline-offset-4 hover:underline"
                                                >{{ user.name }}</RouterLink
                                            >
                                            <Badge v-if="user.is_you" tone="info">You</Badge>
                                        </span>
                                        <Text as="span" role="caption" tone="muted" class="break-all">{{
                                            user.email
                                        }}</Text>
                                        <span class="flex flex-wrap items-center gap-2 md:hidden">
                                            <Badge dot :tone="accountStatusTones[user.status]">{{
                                                accountStatusLabels[user.status]
                                            }}</Badge>
                                            <Text as="span" role="caption" tone="muted">{{
                                                user.role?.name ?? 'No role'
                                            }}</Text>
                                        </span>
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap md:table-cell">
                                <span class="inline-flex items-center gap-2">
                                    <Icon name="shield-user" class="text-fg-muted" />{{ user.role?.name ?? 'No role' }}
                                </span>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap md:table-cell">
                                <Badge dot :tone="accountStatusTones[user.status]">{{
                                    accountStatusLabels[user.status]
                                }}</Badge>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap text-fg-muted lg:table-cell">
                                <time :datetime="user.last_login_at ?? undefined" :title="lastSeenFull(user)">{{
                                    lastSeen(user)
                                }}</time>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap text-fg-muted xl:table-cell">{{
                                joined(user)
                            }}</TableCell>
                            <TableCell align="end">
                                <div class="flex items-center justify-end gap-2">
                                    <Button
                                        v-if="actions.canApprove(user)"
                                        size="sm"
                                        icon-start="check"
                                        :disabled="actions.busy"
                                        :aria-label="`Approve ${user.name}`"
                                        @click="actions.approve(user)"
                                        >Approve</Button
                                    >
                                    <DropdownMenu
                                        v-if="actions.menu(user).length"
                                        :items="actions.menu(user)"
                                        :label="`Actions for ${user.name}`"
                                        size="sm"
                                    />
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </Card>
            <Pagination
                v-if="data.meta.last_page > 1"
                v-model:page="page"
                :last-page="data.meta.last_page"
                :total="data.meta.total"
                :per-page="data.meta.per_page"
                noun="people"
            />
        </template>
        <EmptyState v-else icon="users" title="Nobody matches">
            <Button variant="outline" @click="clear">Clear filters</Button>
        </EmptyState>

        <UserActionDialogs :actions="actions" :roles="roles.data.value?.roles ?? []" @saved="run" @deleted="run" />
    </div>
</template>
