<script setup lang="ts">
import { errorMessage } from '@focus/api-client';
import type { TaskType } from '@focus/types';

/** The user's task types with their task counts; each opens its tasks, or can be edited or deleted. */
const emit = defineEmits<{ edit: [type: TaskType]; changed: [] }>();

const store = useTaskTypesStore();
const toast = useToast();

const deleting = ref<TaskType | null>(null);
const deletingBusy = ref(false);

async function confirmDelete(): Promise<void> {
    if (!deleting.value) return;
    deletingBusy.value = true;
    try {
        await store.remove(deleting.value.id);
        toast.success('Type deleted');
        deleting.value = null;
        emit('changed');
    } catch (e) {
        toast.error(errorMessage(e, 'Could not delete the type.'));
    } finally {
        deletingBusy.value = false;
    }
}
</script>

<template>
    <ul class="-mx-2 flex flex-col divide-y divide-border">
        <li
            v-for="type in store.types"
            :key="type.id"
            class="flex items-center gap-3 rounded-md px-2 py-2 transition-colors duration-(--duration-fast) hover:bg-surface-raised"
        >
            <ToneDot :tone="type.tone" />
            <RouterLink
                :to="{ name: 'tasks', query: { task_type_id: type.id, status: 'all' } }"
                class="min-w-0 flex-1 truncate font-semibold underline-offset-4 hover:underline"
            >
                {{ type.name }}
            </RouterLink>
            <Text role="caption" tone="muted" tabular>
                {{ type.tasks_count ?? 0 }} {{ type.tasks_count === 1 ? 'task' : 'tasks' }}
            </Text>
            <div class="flex items-center gap-1">
                <IconButton
                    icon="edit"
                    :label="`Edit ${type.name}`"
                    size="sm"
                    variant="ghost"
                    @click="emit('edit', type)"
                />
                <IconButton
                    icon="trash"
                    :label="`Delete ${type.name}`"
                    size="sm"
                    variant="ghost"
                    @click="deleting = type"
                />
            </div>
        </li>
    </ul>

    <ConfirmDialog
        :open="!!deleting"
        title="Delete type?"
        :message="`“${deleting?.name}” will be removed. Its ${deleting?.tasks_count ?? 0} tasks stay and become General.`"
        :loading="deletingBusy"
        @update:open="!$event && (deleting = null)"
        @confirm="confirmDelete"
    />
</template>
