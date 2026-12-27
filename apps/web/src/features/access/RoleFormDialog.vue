<script setup lang="ts">
import { api, errorMessage, isApiError } from '@focus/api-client';
import { LIMITS, type PermissionGroup, type Role } from '@focus/types';
import { togglePermission } from './permissions';

const props = defineProps<{ role: Role | null; groups: PermissionGroup[]; readonly: boolean }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [] }>();

const auth = useAuthStore();
const toast = useToast();
const form = reactive({ name: '', description: '' });
const chosen = ref<string[]>([]);
const errors = ref<Record<string, string>>({});
const saving = ref(false);
const title = computed(() => (props.readonly ? props.role?.name : props.role ? 'Edit role' : 'New role') ?? '');

const offered = computed(() =>
    props.groups
        .map((group) => ({
            ...group,
            permissions: group.permissions.filter(({ name }) =>
                props.readonly ? chosen.value.includes(name) : auth.can(name),
            ),
        }))
        .filter((group) => group.permissions.length)
        .sort((a, b) => Number(a.key === 'access') - Number(b.key === 'access')),
);

watch(open, (value) => {
    if (!value) return;
    errors.value = {};
    form.name = props.role?.name ?? '';
    form.description = props.role?.description ?? '';
    chosen.value = [...(props.role?.permissions ?? [])];
});

const hasAll = (group: PermissionGroup) => group.permissions.every(({ name }) => chosen.value.includes(name));

function toggleGroup(group: PermissionGroup): void {
    const names = group.permissions.map(({ name }) => name);
    const rest = chosen.value.filter((name) => !names.includes(name));
    chosen.value = hasAll(group) ? rest : [...rest, ...names];
}

async function save(): Promise<void> {
    errors.value = form.name.trim() ? {} : { name: 'Enter a name.' };
    if (errors.value.name) return;
    const input = {
        name: form.name.trim(),
        description: form.description.trim() || null,
        permissions: chosen.value,
    };
    saving.value = true;
    try {
        if (props.role) await api.access.updateRole(props.role.id, input);
        else await api.access.createRole(input);
        toast.success(props.role ? 'Role updated' : 'Role created');
        open.value = false;
        emit('saved');
    } catch (e) {
        if (isApiError(e) && e.isValidation) errors.value = e.fieldErrors();
        else toast.error(errorMessage(e));
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Dialog
        v-model:open="open"
        :title="title"
        :description="
            readonly
                ? (role?.description ?? undefined)
                : 'Permissions apply to a person’s own data, never to someone else’s.'
        "
        size="lg"
        :busy="saving"
    >
        <form id="role-form" class="flex flex-col gap-6" novalidate @submit.prevent="save">
            <template v-if="!readonly">
                <Input
                    id="role-name"
                    v-model="form.name"
                    label="Name"
                    autocomplete="off"
                    required
                    :maxlength="LIMITS.roleName"
                    :error="errors.name"
                />
                <Input
                    id="role-description"
                    v-model="form.description"
                    label="Description"
                    autocomplete="off"
                    optional
                    :maxlength="LIMITS.roleDescription"
                    :error="errors.description"
                />
            </template>
            <div class="grid gap-6 sm:grid-cols-2">
                <fieldset v-for="group in offered" :key="group.key" class="flex min-w-0 flex-col items-start gap-1">
                    <legend class="contents">
                        <span class="flex w-full items-center justify-between gap-2 text-label font-semibold text-fg">
                            {{ group.label }}
                            <Button
                                v-if="!readonly"
                                variant="ghost"
                                size="sm"
                                :aria-label="`${hasAll(group) ? 'Clear' : 'Choose'} all ${group.label} permissions`"
                                @click="toggleGroup(group)"
                                >{{ hasAll(group) ? 'None' : 'All' }}</Button
                            >
                        </span>
                    </legend>
                    <template v-for="permission in group.permissions" :key="permission.name">
                        <Text v-if="readonly" role="label" tone="muted">{{ permission.label }}</Text>
                        <Checkbox
                            v-else
                            :id="`permission-${permission.name.replace('.', '-')}`"
                            :label="permission.label"
                            :model-value="chosen.includes(permission.name)"
                            @update:model-value="
                                (on: boolean) => (chosen = togglePermission(chosen, group, permission.name, on))
                            "
                        />
                    </template>
                </fieldset>
            </div>
        </form>
        <template #footer>
            <Button v-if="readonly" @click="open = false">Close</Button>
            <template v-else>
                <Button variant="ghost" :disabled="saving" @click="open = false">Cancel</Button>
                <Button type="submit" form="role-form" :loading="saving">{{
                    role ? 'Save role' : 'Create role'
                }}</Button>
            </template>
        </template>
    </Dialog>
</template>
