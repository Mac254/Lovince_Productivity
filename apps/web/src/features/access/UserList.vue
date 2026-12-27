<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import { ACCOUNT_STATUSES, LIMITS, type AccountStatus, type ManagedUser, type UserWithPassword } from '@focus/types';
import type { MenuItem } from '@focus/ui';
import { formatDate } from '@/lib/dates';
import { accountStatusLabels, accountStatusTones } from './labels';

const auth = useAuthStore();
const router = useRouter();
const toast = useToast();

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
const statusOptions = ACCOUNT_STATUSES.map((value) => ({ value, label: accountStatusLabels[value] }));
const roleOptions = computed(() => (roles.data.value?.roles ?? []).map(({ id, name }) => ({ value: id, label: name })));

const formOpen = ref(false);
const editing = ref<ManagedUser | null>(null);
const suspending = ref<ManagedUser | null>(null);
const resetting = ref<ManagedUser | null>(null);
const deleting = ref<ManagedUser | null>(null);
const issued = ref<UserWithPassword | null>(null);
const busy = ref(false);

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

function edit(user: ManagedUser | null): void {
    editing.value = user;
    formOpen.value = true;
}

async function act(work: () => Promise<unknown>, done?: string): Promise<void> {
    busy.value = true;
    try {
        await work();
        if (done) toast.success(done);
    } catch (e) {
        toast.error(errorMessage(e));
    } finally {
        busy.value = false;
        suspending.value = null;
        resetting.value = null;
        void run();
    }
}

const approve = (user: ManagedUser) =>
    act(() => api.access.setStatus(user.id, 'active'), `${user.name} can sign in now`);
const restore = (user: ManagedUser) =>
    act(() => api.access.setStatus(user.id, 'active'), `${user.name} has access again`);
const suspend = (user: ManagedUser) =>
    act(() => api.access.setStatus(user.id, 'suspended'), `${user.name} is suspended`);
const signOutUser = (user: ManagedUser) =>
    act(() => api.access.signOutUser(user.id), `${user.name} is signed out everywhere`);
const resetPassword = (user: ManagedUser) =>
    act(async () => {
        issued.value = await api.access.resetPassword(user.id);
    });

function menu(user: ManagedUser): MenuItem[] {
    const view = {
        label: 'View',
        icon: 'eye' as const,
        onSelect: () => void router.push({ name: 'user-detail', params: { id: user.id } }),
    };
    if (!user.manageable) return [view];
    const items: (MenuItem & { needs: string; when?: boolean })[] = [
        { label: 'Edit', icon: 'edit', needs: 'access.update_users', onSelect: () => edit(user) },
        {
            label: 'Reset password',
            icon: 'key',
            needs: 'access.reset_passwords',
            when: user.status !== 'pending',
            onSelect: () => (resetting.value = user),
        },
        {
            label: 'Sign out everywhere',
            icon: 'logout',
            needs: 'access.suspend_users',
            when: user.status === 'active',
            onSelect: () => void signOutUser(user),
        },
        {
            label: 'Suspend',
            icon: 'forbidden',
            needs: 'access.suspend_users',
            when: user.status === 'active',
            onSelect: () => (suspending.value = user),
        },
        {
            label: 'Restore access',
            icon: 'undo',
            needs: 'access.suspend_users',
            when: user.status === 'suspended',
            onSelect: () => void restore(user),
        },
        {
            label: 'Delete account',
            icon: 'trash',
            destructive: true,
            needs: 'access.delete_users',
            onSelect: () => (deleting.value = user),
        },
    ];
    return [view, ...items.filter((item) => auth.can(item.needs) && item.when !== false)];
}

const lastSeen = (user: ManagedUser) =>
    user.last_login_at ? formatDate(user.last_login_at, { dateStyle: 'medium' }) : 'Never';
</script>

<template>
    <div class="flex flex-col gap-6">
        <section aria-label="Filters" class="flex flex-wrap items-center gap-2">
            <SearchField
                id="user-search"
                v-model="search"
                label="Search people"
                placeholder="Search by name or email"
                :maxlength="LIMITS.search"
                class="w-full sm:w-96"
            />
            <FacetFilter v-model="status" label="Status" :options="statusOptions" />
            <FacetFilter v-model="role" label="Role" :options="roleOptions" />
            <Button v-if="filtered" variant="ghost" size="sm" icon-start="close" @click="clear">Clear</Button>
            <Button v-if="auth.can('access.create_users')" icon-start="user-add" class="sm:ml-auto" @click="edit(null)"
                >Add person</Button
            >
        </section>

        <Alert v-if="data?.meta.counts.pending && status !== 'pending'" tone="warning" icon="hourglass">
            {{ data.meta.counts.pending }}
            {{ data.meta.counts.pending === 1 ? 'person is' : 'people are' }} waiting for approval.
        </Alert>

        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-64" />
        <template v-else-if="data.data.length">
            <Card :class="loading && 'opacity-60'">
                <Table caption="People" label="People">
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-full">Person</TableHead>
                            <TableHead class="hidden md:table-cell">Role</TableHead>
                            <TableHead class="hidden md:table-cell">Status</TableHead>
                            <TableHead class="hidden lg:table-cell">Last sign-in</TableHead>
                            <TableHead align="end"><VisuallyHidden>Actions</VisuallyHidden></TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="user in data.data" :key="user.id">
                            <TableCell>
                                <div class="flex min-w-0 items-center gap-3">
                                    <Avatar :name="user.name" size="sm" class="max-sm:hidden" />
                                    <div class="flex min-w-0 flex-col items-start gap-1">
                                        <RouterLink
                                            :to="{ name: 'user-detail', params: { id: user.id } }"
                                            class="font-medium break-words underline-offset-4 hover:underline"
                                        >
                                            {{ user.name }}<template v-if="user.is_you"> (you)</template>
                                        </RouterLink>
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
                            <TableCell class="hidden whitespace-nowrap md:table-cell">{{
                                user.role?.name ?? 'No role'
                            }}</TableCell>
                            <TableCell class="hidden whitespace-nowrap md:table-cell">
                                <Badge dot :tone="accountStatusTones[user.status]">{{
                                    accountStatusLabels[user.status]
                                }}</Badge>
                            </TableCell>
                            <TableCell class="hidden whitespace-nowrap text-fg-muted lg:table-cell">{{
                                lastSeen(user)
                            }}</TableCell>
                            <TableCell align="end">
                                <div class="flex items-center justify-end gap-2">
                                    <Button
                                        v-if="
                                            user.status === 'pending' &&
                                            user.manageable &&
                                            auth.can('access.suspend_users')
                                        "
                                        size="sm"
                                        icon-start="check"
                                        :disabled="busy"
                                        :aria-label="`Approve ${user.name}`"
                                        @click="approve(user)"
                                        >Approve</Button
                                    >
                                    <DropdownMenu
                                        v-if="menu(user).length"
                                        :items="menu(user)"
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

        <UserFormDialog
            v-model:open="formOpen"
            :user="editing"
            :roles="roles.data.value?.roles ?? []"
            @saved="run"
            @created="issued = $event"
        />
        <TemporaryPasswordDialog v-model="issued" />
        <DeleteUserDialog v-model="deleting" @deleted="run" />
        <ConfirmDialog
            :open="suspending !== null"
            :title="`Suspend ${suspending?.name}?`"
            message="They’re signed out on every device and can’t sign in until you restore them. Nothing they’ve written is deleted."
            confirm-label="Suspend"
            :loading="busy"
            @update:open="(value: boolean) => !value && (suspending = null)"
            @confirm="suspending && suspend(suspending)"
        />
        <ConfirmDialog
            :open="resetting !== null"
            :title="`Reset ${resetting?.name}’s password?`"
            message="Their current password stops working and they’re signed out everywhere. You get a temporary password to pass on."
            confirm-label="Reset password"
            :loading="busy"
            @update:open="(value: boolean) => !value && (resetting = null)"
            @confirm="resetting && resetPassword(resetting)"
        />
    </div>
</template>
