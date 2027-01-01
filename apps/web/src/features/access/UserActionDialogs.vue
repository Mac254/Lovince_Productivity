<script setup lang="ts">
import type { Role } from '@focus/types';
import type { UserActions } from './useUserActions';

const props = defineProps<{ actions: UserActions; roles: Role[] }>();
const emit = defineEmits<{ saved: []; deleted: [] }>();
const actions = props.actions;
</script>

<template>
    <UserFormDialog
        v-model:open="actions.formOpen"
        :user="actions.editing"
        :roles="roles"
        @saved="emit('saved')"
        @created="actions.issued = $event"
    />
    <TemporaryPasswordDialog v-model="actions.issued" />
    <DeleteUserDialog v-model="actions.deleting" @deleted="emit('deleted')" />
    <ConfirmDialog
        :open="actions.suspending !== null"
        :title="`Suspend ${actions.suspending?.name}?`"
        message="They’re signed out on every device and can’t sign in until you restore them. Nothing they’ve written is deleted."
        confirm-label="Suspend"
        :loading="actions.busy"
        @update:open="(value: boolean) => !value && (actions.suspending = null)"
        @confirm="actions.suspending && actions.suspend(actions.suspending)"
    />
    <ConfirmDialog
        :open="actions.resetting !== null"
        :title="`Reset ${actions.resetting?.name}’s password?`"
        message="Their current password stops working and they’re signed out everywhere. You get a temporary password to pass on."
        confirm-label="Reset password"
        :loading="actions.busy"
        @update:open="(value: boolean) => !value && (actions.resetting = null)"
        @confirm="actions.resetting && actions.resetPassword(actions.resetting)"
    />
</template>
