<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import type { Role } from '@focus/types';
import { areasOf } from './permissions';

const auth = useAuthStore();
const toast = useToast();
const { data, loading, error, run } = useAsync((signal) => api.access.roles({ signal }));
const total = computed(() => data.value?.groups.reduce((sum, group) => sum + group.permissions.length, 0) ?? 0);

const formOpen = ref(false);
const current = ref<Role | null>(null);
const deleting = ref<Role | null>(null);
const busy = ref(false);

const editable = (role: Role) => auth.can('access.manage_roles') && role.grantable && role.key !== 'super_admin';

function open(role: Role | null): void {
    current.value = role;
    formOpen.value = true;
}

async function remove(): Promise<void> {
    if (!deleting.value) return;
    busy.value = true;
    try {
        await api.access.deleteRole(deleting.value.id);
        toast.success(`${deleting.value.name} is deleted`);
    } catch (e) {
        toast.error(errorMessage(e));
    } finally {
        busy.value = false;
        deleting.value = null;
        void run();
    }
}

onMounted(run);
</script>

<template>
    <div class="flex flex-col gap-6">
        <Button v-if="auth.can('access.manage_roles')" icon-start="add" class="self-start" @click="open(null)"
            >New role</Button
        >
        <ErrorState v-if="error" :message="error" @retry="run" />
        <div v-else-if="!data" class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
            <Skeleton v-for="n in 3" :key="n" class="h-40" />
        </div>
        <ul v-else class="grid gap-6 md:grid-cols-2 xl:grid-cols-3" :class="loading && 'opacity-60'">
            <li v-for="role in data.roles" :key="role.id">
                <Card class="flex h-full flex-col gap-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 items-center gap-3">
                            <span
                                class="inline-flex size-(--control-md) shrink-0 items-center justify-center rounded-full bg-surface-raised text-highlight-fg"
                            >
                                <Icon name="shield-user" size="md" />
                            </span>
                            <div class="flex min-w-0 flex-col">
                                <h3 class="truncate font-display text-lead font-medium text-fg">{{ role.name }}</h3>
                                <span class="flex items-center gap-1 text-caption text-fg-muted">
                                    <Icon name="users" />
                                    {{ role.users_count }} {{ role.users_count === 1 ? 'person' : 'people' }}
                                </span>
                            </div>
                        </div>
                        <Badge v-if="role.key" variant="outline">Built in</Badge>
                    </div>
                    <Text v-if="role.description" tone="muted" class="line-clamp-2">{{ role.description }}</Text>
                    <div class="flex flex-col gap-2">
                        <div class="flex items-baseline justify-between gap-2 text-caption">
                            <span class="text-fg-muted">Permissions</span>
                            <span class="font-semibold text-fg tabular"
                                >{{ role.permissions.length }} of {{ total }}</span
                            >
                        </div>
                        <ProgressBar
                            :value="total ? (role.permissions.length / total) * 100 : 0"
                            :label="`${role.name}: ${role.permissions.length} of ${total} permissions`"
                        />
                    </div>
                    <ul
                        v-if="areasOf(role.permissions, data.groups).length"
                        class="flex flex-wrap gap-1"
                        aria-label="Areas"
                    >
                        <li v-for="area in areasOf(role.permissions, data.groups)" :key="area">
                            <Badge>{{ area }}</Badge>
                        </li>
                    </ul>
                    <div class="mt-auto flex flex-wrap justify-end gap-2 border-t border-border pt-4">
                        <Button
                            v-if="editable(role) && !role.key"
                            variant="ghost"
                            size="sm"
                            icon-start="trash"
                            :aria-label="`Delete ${role.name}`"
                            @click="deleting = role"
                            >Delete</Button
                        >
                        <Button
                            variant="outline"
                            size="sm"
                            :icon-start="editable(role) ? 'edit' : 'eye'"
                            :aria-label="`${editable(role) ? 'Edit' : 'View'} ${role.name}`"
                            @click="open(role)"
                            >{{ editable(role) ? 'Edit' : 'View' }}</Button
                        >
                    </div>
                </Card>
            </li>
        </ul>

        <RoleFormSheet
            v-model:open="formOpen"
            :role="current"
            :groups="data?.groups ?? []"
            :readonly="current !== null && !editable(current)"
            @saved="run"
        />
        <ConfirmDialog
            :open="deleting !== null"
            :title="`Delete the ${deleting?.name} role?`"
            message="A role can be deleted once nobody has it."
            confirm-label="Delete"
            :loading="busy"
            @update:open="(value: boolean) => !value && (deleting = null)"
            @confirm="remove"
        />
    </div>
</template>
