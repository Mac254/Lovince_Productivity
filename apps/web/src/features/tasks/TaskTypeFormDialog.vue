<script setup lang="ts">
import { errorMessage, isApiError } from '@focus/api-client';
import { GOAL_TONES, LIMITS, type GoalTone, type TaskType } from '@focus/types';

/** Adds a task type, or renames and recolours one when `type` is given. */
const props = defineProps<{ type?: TaskType | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ saved: [type: TaskType] }>();

const store = useTaskTypesStore();
const toast = useToast();
const form = reactive({ name: '', tone: GOAL_TONES[0] as GoalTone });
const error = ref('');
const saving = ref(false);
const isEdit = computed(() => !!props.type);

watch(open, (value) => {
    if (!value) return;
    Object.assign(form, {
        name: props.type?.name ?? '',
        tone: props.type?.tone ?? GOAL_TONES[store.types.length % GOAL_TONES.length] ?? 'blue',
    });
    error.value = '';
});

async function submit(): Promise<void> {
    const name = form.name.trim();
    if (!name) {
        error.value = 'Give the type a name.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        const saved = props.type
            ? await store.update(props.type.id, { name, tone: form.tone })
            : await store.create({ name, tone: form.tone });
        toast.success(isEdit.value ? 'Type updated' : `“${saved.name}” added`);
        open.value = false;
        emit('saved', saved);
    } catch (e) {
        error.value =
            isApiError(e) && e.isValidation
                ? (Object.values(e.fieldErrors())[0] ?? '')
                : errorMessage(e, 'Could not save the type.');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Dialog
        v-model:open="open"
        :title="isEdit ? 'Edit type' : 'New type'"
        description="Pick it in any task form, next to General, Development and Integration."
        size="sm"
        :busy="saving"
    >
        <form id="task-type-form" class="flex flex-col gap-6" novalidate @submit.prevent="submit">
            <Input
                id="task-type-name"
                v-model="form.name"
                label="Name"
                :maxlength="LIMITS.taskType.name"
                required
                autocomplete="off"
                placeholder="e.g. Study, Personal or Review"
                :error="error"
                autofocus
            />
            <TonePicker v-model="form.tone" label="Colour" />
        </form>
        <template #footer>
            <Button variant="outline" :disabled="saving" @click="open = false">Cancel</Button>
            <Button type="submit" form="task-type-form" :loading="saving">{{
                isEdit ? 'Save changes' : 'Add type'
            }}</Button>
        </template>
    </Dialog>
</template>
