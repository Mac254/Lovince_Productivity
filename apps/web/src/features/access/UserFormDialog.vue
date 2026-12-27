<script setup lang="ts">
import { api, errorMessage, isApiError } from '@focus/api-client';
import { LIMITS, type ManagedUser, type Role, type UserWithPassword } from '@focus/types';

const props = defineProps<{ user: ManagedUser | null; roles: Role[] }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: []; created: [created: UserWithPassword] }>();

const auth = useAuthStore();
const toast = useToast();
const form = reactive<{ name: string; email: string; role_id: number | '' }>({ name: '', email: '', role_id: '' });
const errors = ref<Record<string, string>>({});
const saving = ref(false);
const roleOptions = computed(() =>
    props.roles.filter((role) => role.grantable).map(({ id, name }) => ({ value: id, label: name })),
);

watch(open, (value) => {
    if (!value) return;
    errors.value = {};
    Object.assign(form, {
        name: props.user?.name ?? '',
        email: props.user?.email ?? '',
        role_id: props.user?.role?.id ?? props.roles.find((role) => role.key === 'member')?.id ?? '',
    });
});

async function save(): Promise<void> {
    errors.value = {};
    if (!form.name.trim()) errors.value.name = 'Enter their name.';
    if (!form.email.trim()) errors.value.email = 'Enter their email address.';
    if (Object.keys(errors.value).length) return;

    const input = {
        name: form.name.trim(),
        email: form.email.trim(),
        ...(auth.can('access.assign_roles') && form.role_id && { role_id: form.role_id }),
    };
    saving.value = true;
    try {
        if (props.user) {
            await api.access.updateUser(props.user.id, input);
            toast.success('Account updated');
        } else emit('created', await api.access.createUser(input));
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
        :title="user ? 'Edit account' : 'Add a person'"
        :description="
            user ? 'Changing the email signs them out everywhere.' : 'You get a temporary password to pass on to them.'
        "
        size="sm"
        :busy="saving"
    >
        <form class="flex flex-col gap-4" novalidate @submit.prevent="save">
            <Input
                id="user-name"
                v-model="form.name"
                label="Name"
                autocomplete="off"
                required
                :maxlength="LIMITS.profileName"
                :error="errors.name"
            />
            <Input
                id="user-email"
                v-model="form.email"
                type="email"
                label="Email"
                autocomplete="off"
                inputmode="email"
                required
                :error="errors.email"
            />
            <Select
                v-if="auth.can('access.assign_roles')"
                id="user-role"
                v-model="form.role_id"
                label="Role"
                :options="roleOptions"
                :error="errors.role_id"
            />
            <div class="flex justify-end gap-2">
                <Button variant="ghost" :disabled="saving" @click="open = false">Cancel</Button>
                <Button type="submit" :loading="saving">{{ user ? 'Save' : 'Create account' }}</Button>
            </div>
        </form>
    </Dialog>
</template>
