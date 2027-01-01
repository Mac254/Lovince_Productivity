<script setup lang="ts">
import { api } from '@focus/api-client';
import { accountStatusLabels, accountStatusTones } from '@/features/access/labels';
import { useUserActions } from '@/features/access/useUserActions';
import { formatDate, relativeTime } from '@/lib/dates';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const id = computed(() => Number(route.params.id));
const profile = useAsync((signal) => api.access.user(id.value, { signal }));
const roles = useAsync((signal) => api.access.roles({ signal }));
const { data, error, run } = profile;
const actions = useUserActions(() => void run(), { withView: false });

const full = (value: string | null) =>
    value ? formatDate(value, { dateStyle: 'medium', timeStyle: 'short' }) : 'Never';
const ago = (value: string | null) => (value ? relativeTime(value) : 'Never');

const facts = computed(() => {
    const user = data.value?.user;
    if (!user) return [];
    return [
        { label: 'Role', value: user.role?.name ?? 'No role' },
        { label: 'Joined', value: user.created_at ? formatDate(user.created_at, { dateStyle: 'medium' }) : '—' },
        { label: 'Last sign-in', value: ago(user.last_login_at), title: full(user.last_login_at) },
        { label: 'Password', value: user.must_change_password ? 'Temporary, not replaced yet' : 'Chosen by them' },
    ];
});

const access = computed(() => {
    const granted = new Set(data.value?.permissions ?? []);
    const groups = (roles.data.value?.groups ?? []).map((group) => ({
        key: group.key,
        label: group.label,
        total: group.permissions.length,
        granted: group.permissions.filter((item) => granted.has(item.name)).map((item) => item.label),
    }));
    return {
        total: groups.length,
        full: groups.filter((group) => group.granted.length === group.total),
        partial: groups.filter((group) => group.granted.length && group.granted.length < group.total),
        none: groups.filter((group) => !group.granted.length),
    };
});
const reachable = computed(() => access.value.full.length + access.value.partial.length);
const accessSummary = computed(() =>
    reachable.value === access.value.total && !access.value.partial.length
        ? `Full access to all ${access.value.total} areas`
        : `Access to ${reachable.value} of ${access.value.total} areas`,
);

watch(id, (value) => value && void run());
onMounted(() => {
    void run();
    void roles.run();
});
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            :title="data?.user.name ?? 'User'"
            title-id="page-title"
            :description="data?.user.email"
            :crumbs="[{ label: 'Users', to: { name: 'users' } }, { label: data?.user.name ?? 'User' }]"
        >
            <template v-if="data" #eyebrow>
                <Badge dot :tone="accountStatusTones[data.user.status]">{{
                    accountStatusLabels[data.user.status]
                }}</Badge>
                <Badge>{{ data.user.role?.name ?? 'No role' }}</Badge>
                <Badge v-if="data.user.is_you" tone="info">You</Badge>
            </template>
            <template v-if="data" #actions>
                <Button
                    v-if="actions.canApprove(data.user)"
                    icon-start="check"
                    :disabled="actions.busy"
                    @click="actions.approve(data.user)"
                    >Approve</Button
                >
                <Button
                    v-if="actions.canEdit(data.user)"
                    variant="outline"
                    icon-start="edit"
                    @click="actions.edit(data.user)"
                    >Edit</Button
                >
                <DropdownMenu
                    v-if="actions.menu(data.user).length"
                    :items="actions.menu(data.user)"
                    :label="`More actions for ${data.user.name}`"
                />
            </template>
        </PageHeader>

        <ErrorState v-if="error" :message="error" @retry="run" />
        <Skeleton v-else-if="!data" class="h-64" />
        <div v-else class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
            <div class="flex min-w-0 flex-col gap-6 lg:col-span-2">
                <Card class="flex flex-col gap-4">
                    <CardHeader
                        title="What they can do"
                        icon="shield-user"
                        subtitle="With their own data, from their role."
                    />
                    <Skeleton v-if="!roles.data.value && !roles.error.value" class="h-32" />
                    <template v-else>
                        <div class="flex flex-col gap-2">
                            <div class="flex items-baseline justify-between gap-4">
                                <Text as="span" role="label" weight="bold">{{ accessSummary }}</Text>
                                <Text as="span" role="caption" tone="muted" tabular
                                    >{{ reachable }} of {{ access.total }}</Text
                                >
                            </div>
                            <Meter
                                :value="reachable"
                                :max="access.total || 1"
                                :label="accessSummary"
                                :value-text="`${reachable} of ${access.total}`"
                                tone="accent"
                            />
                        </div>
                        <div v-if="access.full.length" class="flex flex-col gap-2">
                            <Text as="h3" role="label" weight="bold">Everything in</Text>
                            <ul class="flex flex-wrap gap-2">
                                <li v-for="group in access.full" :key="group.key">
                                    <Badge tone="success">{{ group.label }}</Badge>
                                </li>
                            </ul>
                        </div>
                        <div v-if="access.partial.length" class="flex flex-col gap-2">
                            <Text as="h3" role="label" weight="bold">Some of</Text>
                            <dl class="flex flex-col divide-y divide-border">
                                <div
                                    v-for="group in access.partial"
                                    :key="group.key"
                                    class="flex flex-col gap-1 py-2 sm:flex-row sm:gap-4"
                                >
                                    <dt class="text-label font-semibold sm:w-40 sm:shrink-0">{{ group.label }}</dt>
                                    <dd class="text-caption text-fg-muted">{{ group.granted.join(', ') }}</dd>
                                </div>
                            </dl>
                        </div>
                        <div v-if="access.none.length" class="flex flex-col gap-2">
                            <Text as="h3" role="label" weight="bold">No access to</Text>
                            <ul class="flex flex-wrap gap-2">
                                <li v-for="group in access.none" :key="group.key">
                                    <Badge>{{ group.label }}</Badge>
                                </li>
                            </ul>
                        </div>
                    </template>
                </Card>

                <template v-if="auth.can('access.view_activity')">
                    <section class="flex flex-col gap-4" aria-labelledby="user-use">
                        <h2 id="user-use" class="font-display text-title font-semibold tracking-tight">Resource use</h2>
                        <ResourceUseList :key="id" :user="id" />
                    </section>
                    <section class="flex flex-col gap-4" aria-labelledby="user-activity">
                        <h2 id="user-activity" class="font-display text-title font-semibold tracking-tight">
                            Activity
                        </h2>
                        <ActivityLog :key="id" :user="id" />
                    </section>
                </template>
            </div>

            <aside class="flex min-w-0 flex-col gap-6" aria-label="Account">
                <Card class="flex flex-col gap-4">
                    <div class="flex items-center gap-4">
                        <Avatar :name="data.user.name" size="lg" />
                        <div class="flex min-w-0 flex-col">
                            <Text as="span" weight="bold" class="break-words">{{ data.user.name }}</Text>
                            <Text as="span" role="caption" tone="muted" class="break-all">{{ data.user.email }}</Text>
                        </div>
                    </div>
                    <dl class="flex flex-col divide-y divide-border">
                        <div
                            v-for="fact in facts"
                            :key="fact.label"
                            class="flex items-baseline justify-between gap-4 py-2"
                        >
                            <dt class="text-caption text-fg-muted">{{ fact.label }}</dt>
                            <dd class="text-right text-label font-semibold break-words" :title="fact.title">
                                {{ fact.value }}
                            </dd>
                        </div>
                    </dl>
                </Card>

                <Card v-if="data.sessions" class="flex flex-col gap-4">
                    <CardHeader title="Signed in now" icon="monitor" subtitle="Where this account is open." />
                    <Text v-if="!data.sessions.length" role="caption" tone="muted">Not signed in anywhere.</Text>
                    <ul v-else class="flex flex-col divide-y divide-border">
                        <li v-for="(session, index) in data.sessions" :key="index" class="flex items-start gap-3 py-2">
                            <Icon name="monitor" class="mt-1 shrink-0 text-fg-muted" />
                            <div class="flex min-w-0 flex-1 flex-col">
                                <span class="flex flex-wrap items-center gap-2 font-semibold"
                                    >{{ session.device }}
                                    <Badge v-if="session.is_this_one" tone="info">This one</Badge></span
                                >
                                <Text as="span" role="caption" tone="muted">
                                    {{ session.ip ?? 'No address' }} · active
                                    <time
                                        :datetime="session.last_active_at ?? undefined"
                                        :title="full(session.last_active_at)"
                                        >{{ ago(session.last_active_at) }}</time
                                    >
                                </Text>
                            </div>
                        </li>
                    </ul>
                </Card>
            </aside>
        </div>

        <UserActionDialogs
            :actions="actions"
            :roles="roles.data.value?.roles ?? []"
            @saved="run"
            @deleted="router.push({ name: 'users' })"
        />
    </div>
</template>
