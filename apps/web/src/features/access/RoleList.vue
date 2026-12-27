<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import type { Role } from '@focus/types';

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
        <div class="flex flex-wrap items-center justify-between gap-3">
            <Text tone="muted"
                >Everyone has one role. It decides which pages and actions they get for their own data.</Text
            >
            <Button v-if="auth.can('access.manage_roles')" icon-start="add" @click="open(null)">New role</Button>
        </div>
        <ErrorState v-if="error" :message="error" @retry="run" />
        <div v-else-if="!data" class="grid gap-6 md:grid-cols-2"><Skeleton v-for="n in 3" :key="n" class="h-40" /></div>
        <ul v-else class="grid gap-6 md:grid-cols-2" :class="loading && 'opacity-60'">
            <li v-for="role in data.roles" :key="role.id">
                <Card class="flex h-full flex-col gap-4">
                    <CardHeader :title="role.name" icon="shield-user" :subtitle="role.description ?? undefined" />
                    <div class="flex flex-wrap items-center gap-2">
                        <Badge>{{ role.users_count }} {{ role.users_count === 1 ? 'person' : 'people' }}</Badge>
                        <Badge>{{ role.permissions.length }} of {{ total }} permissions</Badge>
                        <Badge v-if="role.key" variant="outline">Built in</Badge>
                    </div>
                    <div class="mt-auto flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            :icon-start="editable(role) ? 'edit' : 'eye'"
                            :aria-label="`${editable(role) ? 'Edit' : 'View'} ${role.name}`"
                            @click="open(role)"
                            >{{ editable(role) ? 'Edit' : 'View' }}</Button
                        >
                        <Button
                            v-if="editable(role) && !role.key"
                            variant="ghost"
                            size="sm"
                            icon-start="trash"
                            :aria-label="`Delete ${role.name}`"
                            @click="deleting = role"
                            >Delete</Button
                        >
                    </div>
                </Card>
            </li>
        </ul>

        <RoleFormDialog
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
