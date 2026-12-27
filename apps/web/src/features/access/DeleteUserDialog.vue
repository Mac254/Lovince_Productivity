<script setup lang="ts">
import { api, errorMessage, isApiError } from '@focus/api-client';
import type { ManagedUser } from '@focus/types';

const user = defineModel<ManagedUser | null>({ required: true });
const emit = defineEmits<{ deleted: [] }>();

const toast = useToast();
const typed = ref('');
const error = ref<string>();
const busy = ref(false);
const matches = computed(() => typed.value.trim().toLowerCase() === user.value?.email);

watch(user, () => {
    typed.value = '';
    error.value = undefined;
});

async function remove(): Promise<void> {
    if (!user.value || !matches.value) return;
    busy.value = true;
    try {
        const { id, name } = user.value;
        await api.access.deleteUser(id, typed.value);
        user.value = null;
        toast.success(`${name}’s account is deleted`);
        emit('deleted');
    } catch (e) {
        if (isApiError(e) && e.isValidation) error.value = e.fieldErrors().email;
        else toast.error(errorMessage(e));
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Dialog
        :open="user !== null"
        :title="`Delete ${user?.name}’s account?`"
        description="This also deletes every task, goal, journal entry, transaction, chat and file they have. It can’t be undone."
        size="sm"
        alert
        :busy="busy"
        @update:open="(value: boolean) => !value && (user = null)"
    >
        <form class="flex flex-col gap-4" novalidate @submit.prevent="remove">
            <Input
                id="delete-email"
                v-model="typed"
                :label="`Type ${user?.email} to confirm`"
                autocomplete="off"
                :error="error"
            />
            <div class="flex justify-end gap-2">
                <Button variant="outline" :disabled="busy" @click="user = null">Cancel</Button>
                <Button type="submit" variant="destructive" :disabled="!matches" :loading="busy">Delete account</Button>
            </div>
        </form>
    </Dialog>
</template>
