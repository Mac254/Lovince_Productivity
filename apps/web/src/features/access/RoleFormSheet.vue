<script setup lang="ts">
import { api, errorMessage, isApiError } from '@focus/api-client';
import { LIMITS, type PermissionGroup, type Role } from '@focus/types';
import { sectionsOf, togglePermission } from './permissions';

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

const sections = computed(() =>
    sectionsOf(
        props.groups
            .map((group) => ({
                ...group,
                permissions: group.permissions.filter(({ name }) =>
                    props.readonly ? chosen.value.includes(name) : auth.can(name),
                ),
            }))
            .filter((group) => group.permissions.length),
    ),
);

watch(open, (value) => {
    if (!value) return;
    errors.value = {};
    form.name = props.role?.name ?? '';
    form.description = props.role?.description ?? '';
    chosen.value = [...(props.role?.permissions ?? [])];
});

const held = (group: PermissionGroup) => group.permissions.filter(({ name }) => chosen.value.includes(name)).length;

function setGroup(group: PermissionGroup, on: boolean): void {
    const names = group.permissions.map(({ name }) => name);
    const rest = chosen.value.filter((name) => !names.includes(name));
    chosen.value = on ? [...rest, ...names] : rest;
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
    <Sheet
        v-model:open="open"
        :title="title"
        :description="
            readonly
                ? (role?.description ?? undefined)
                : 'Permissions apply to a person’s own data, never to someone else’s.'
        "
    >
        <form id="role-form" class="flex flex-col gap-8" novalidate @submit.prevent="save">
            <div v-if="!readonly" class="flex flex-col gap-4">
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
            </div>
            <Text v-if="readonly && !sections.length" tone="muted">This role has no permissions.</Text>
            <section
                v-for="section in sections"
                :key="section.label"
                class="flex flex-col gap-3"
                :aria-labelledby="`section-${section.label.replace(' ', '-')}`"
            >
                <h3
                    :id="`section-${section.label.replace(' ', '-')}`"
                    class="text-caption font-semibold tracking-wide text-fg-subtle uppercase"
                >
                    {{ section.label }}
                </h3>
                <ul class="flex flex-col divide-y divide-border rounded-md border border-border">
                    <li v-for="group in section.groups" :key="group.key" class="flex flex-col gap-3 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex min-w-0 flex-col">
                                <span :id="`group-${group.key}`" class="text-label font-semibold text-fg">{{
                                    group.label
                                }}</span>
                                <span v-if="!readonly" class="text-caption text-fg-muted tabular"
                                    >{{ held(group) }} of {{ group.permissions.length }}</span
                                >
                            </div>
                            <Switch
                                v-if="!readonly"
                                :label="`All ${group.label} permissions`"
                                :model-value="held(group) === group.permissions.length"
                                @update:model-value="(on: boolean) => setGroup(group, on)"
                            />
                        </div>
                        <div role="group" :aria-labelledby="`group-${group.key}`" class="flex flex-wrap gap-2">
                            <template v-for="permission in group.permissions" :key="permission.name">
                                <Badge v-if="readonly">{{ permission.label }}</Badge>
                                <button
                                    v-else
                                    type="button"
                                    :aria-pressed="chosen.includes(permission.name)"
                                    class="inline-flex h-(--control-sm) items-center gap-1 rounded-full border border-border-control px-3 text-label text-fg transition-colors duration-(--duration-instant) hover:border-border-strong focus-visible:outline-2 focus-visible:outline-focus-ring aria-pressed:border-transparent aria-pressed:bg-surface-inverse aria-pressed:text-fg-inverse"
                                    @click="
                                        chosen = togglePermission(
                                            chosen,
                                            group,
                                            permission.name,
                                            !chosen.includes(permission.name),
                                        )
                                    "
                                >
                                    <Icon v-if="chosen.includes(permission.name)" name="check" />
                                    {{ permission.label }}
                                </button>
                            </template>
                        </div>
                    </li>
                </ul>
            </section>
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
    </Sheet>
</template>
