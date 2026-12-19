<script setup lang="ts">
import { errorMessage } from '@focus/api-client';
import { LIMITS, type TaskType } from '@focus/types';

const store = useTaskTypesStore();

const loading = ref(false);
const error = ref('');
const formOpen = ref(false);
const editing = ref<TaskType | null>(null);
const atLimit = computed(() => store.types.length >= LIMITS.taskType.max);

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        await store.load(true);
    } catch (e) {
        error.value = errorMessage(e, 'Could not load your task types.');
    } finally {
        loading.value = false;
    }
}

function openForm(type: TaskType | null): void {
    editing.value = type;
    formOpen.value = true;
}

onMounted(load);
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            title="Types"
            title-id="page-title"
            description="Your own kinds of task. They sit alongside General, Development and Integration in every task form."
        >
            <template #actions>
                <Button icon-start="add" :disabled="atLimit" @click="openForm(null)">Add type</Button>
            </template>
        </PageHeader>

        <ErrorState v-if="error" :message="error" @retry="load" />
        <Card v-else as="section" aria-labelledby="types-heading" class="group">
            <CardHeader
                title="Your types"
                title-id="types-heading"
                icon="tag"
                :subtitle="
                    atLimit
                        ? `${store.types.length} of ${LIMITS.taskType.max}, the most you can have`
                        : `${store.types.length} of ${LIMITS.taskType.max}`
                "
            />
            <Skeleton v-if="loading && !store.loaded" class="h-40" />
            <TaskTypeList v-else-if="store.types.length" @edit="openForm" @changed="load" />
            <EmptyState
                v-else
                icon="tag"
                title="No types yet"
                message="Add one, e.g. Study, Personal or Review, then pick it when you create a task."
            >
                <Button icon-start="add" @click="openForm(null)">Add type</Button>
            </EmptyState>
        </Card>

        <TaskTypeFormDialog v-model:open="formOpen" :type="editing" @saved="load" />
    </div>
</template>
