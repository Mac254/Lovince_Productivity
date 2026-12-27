<script setup lang="ts">
import { api } from '@focus/api-client';
import { accountStatusLabels, accountStatusTones } from '@/features/access/labels';
import { formatDate } from '@/lib/dates';

const route = useRoute();
const auth = useAuthStore();
const id = computed(() => Number(route.params.id));
const profile = useAsync((signal) => api.access.user(id.value, { signal }));
const roles = useAsync((signal) => api.access.roles({ signal }));
const { data, error, run } = profile;
const when = (value: string | null) =>
    value ? formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }) : 'Never';
const facts = computed(() =>
    data.value
        ? [
              { label: 'Role', value: data.value.user.role?.name ?? 'No role' },
              { label: 'Joined', value: when(data.value.user.created_at) },
              { label: 'Last sign-in', value: when(data.value.user.last_login_at) },
              {
                  label: 'Password',
                  value: data.value.user.must_change_password ? 'Temporary, not replaced yet' : 'Chosen by them',
              },
          ]
        : [],
);
const groups = computed(() =>
    (roles.data.value?.groups ?? [])
        .map((group) => ({
            ...group,
            granted: group.permissions.filter((item) => data.value?.permissions.includes(item.name)),
        }))
        .filter((group) => group.granted.length),
);

watch(id, (value) => value && void run());
onMounted(() => {
    void run();
    void roles.run();
});
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader :title="data?.user.name ?? 'User'" title-id="page-title" :description="data?.user.email">
            <template #actions>
                <Button variant="outline" icon-start="users" :to="{ name: 'users' }">All users</Button>
            </template>
        </PageHeader>
        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-64" />
        <template v-else>
            <Card class="flex flex-col gap-4">
                <CardHeader title="Account" icon="user">
                    <Badge dot :tone="accountStatusTones[data.user.status]">{{
                        accountStatusLabels[data.user.status]
                    }}</Badge>
                </CardHeader>
                <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div v-for="fact in facts" :key="fact.label" class="flex min-w-0 flex-col gap-1">
                        <dt class="text-caption text-fg-muted">{{ fact.label }}</dt>
                        <dd class="text-body font-medium break-words">{{ fact.value }}</dd>
                    </div>
                </dl>
            </Card>

            <Card v-if="data.sessions" class="flex flex-col gap-4">
                <CardHeader title="Signed in now" icon="monitor" subtitle="Where this account is open." />
                <Text v-if="!data.sessions.length" tone="muted">Not signed in anywhere.</Text>
                <ul v-else class="flex flex-col gap-3">
                    <li
                        v-for="(session, index) in data.sessions"
                        :key="index"
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <div class="flex min-w-0 flex-col">
                            <span class="font-medium"
                                >{{ session.device }}<template v-if="session.is_this_one"> (this one)</template></span
                            >
                            <Text as="span" role="caption" tone="muted">{{ session.ip ?? 'No address' }}</Text>
                        </div>
                        <Text as="span" role="caption" tone="muted">Active {{ when(session.last_active_at) }}</Text>
                    </li>
                </ul>
            </Card>

            <Card class="flex flex-col gap-4">
                <CardHeader
                    title="What they can do"
                    icon="shield-user"
                    subtitle="With their own data, from their role."
                />
                <Skeleton v-if="!roles.data.value && !roles.error.value" class="h-32" />
                <dl v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div v-for="group in groups" :key="group.key" class="flex min-w-0 flex-col gap-1">
                        <dt class="text-label">{{ group.label }}</dt>
                        <dd class="text-caption text-fg-muted">
                            {{
                                group.granted.length === group.permissions.length
                                    ? 'Everything'
                                    : group.granted.map((item) => item.label).join(', ')
                            }}
                        </dd>
                    </div>
                </dl>
            </Card>

            <template v-if="auth.can('access.view_activity')">
                <section class="flex flex-col gap-4" aria-labelledby="user-use">
                    <h2 id="user-use" class="font-display text-title font-semibold tracking-tight">Resource use</h2>
                    <ResourceUseList :key="id" :user="id" />
                </section>
                <section class="flex flex-col gap-4" aria-labelledby="user-activity">
                    <h2 id="user-activity" class="font-display text-title font-semibold tracking-tight">Activity</h2>
                    <ActivityLog :key="id" :user="id" />
                </section>
            </template>
        </template>
    </div>
</template>
