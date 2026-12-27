<script setup lang="ts">
import type { UserWithPassword } from '@focus/types';

const issued = defineModel<UserWithPassword | null>({ required: true });
const copied = ref(false);
const toast = useToast();

watch(issued, () => (copied.value = false));

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(issued.value?.temporaryPassword ?? '');
        copied.value = true;
    } catch {
        toast.error('Could not copy it. Select the password and copy it yourself.');
    }
}
</script>

<template>
    <Dialog
        :open="issued !== null"
        title="Temporary password"
        :description="`Give this to ${issued?.user.name}. They choose their own when they first sign in.`"
        size="sm"
        @update:open="(value: boolean) => !value && (issued = null)"
    >
        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between gap-3 rounded-md border border-border bg-surface px-4 py-3">
                <code class="text-body font-semibold break-all select-all">{{ issued?.temporaryPassword }}</code>
                <Button variant="outline" size="sm" :icon-start="copied ? 'check' : 'copy'" @click="copy">{{
                    copied ? 'Copied' : 'Copy'
                }}</Button>
            </div>
            <Text role="label" tone="muted">It’s shown only once. If it gets lost, reset the password again.</Text>
        </div>
        <template #footer><Button @click="issued = null">Done</Button></template>
    </Dialog>
</template>
