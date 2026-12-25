<script setup lang="ts">
import { useShakeOnError } from '@focus/motion';
import { LvFieldLabel, LvFieldRoot } from '@lovince/ui-vue';
import { computed, useTemplateRef } from 'vue';
import type { ControlSurface } from './controlClasses';

const props = defineProps<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    optional?: boolean;
    surface?: ControlSurface;
}>();

const root = useTemplateRef<{ $el: HTMLElement }>('root');
useShakeOnError(
    computed(() => root.value?.$el ?? null),
    () => props.error,
);
</script>

<template>
    <LvFieldRoot :id="id" ref="root" :invalid="!!error" class="flex flex-col gap-2">
        <LvFieldLabel :class="['text-label font-semibold', surface === 'chrome' ? 'text-chrome-fg' : 'text-fg']">
            {{ label }}
            <span v-if="optional" class="font-medium text-fg-muted">(optional)</span>
        </LvFieldLabel>
        <slot :described-by="error ? `${id}-error` : hint ? `${id}-hint` : undefined" :invalid="!!error" />
        <p v-if="error" :id="`${id}-error`" class="text-label text-danger-fg">{{ error }}</p>
        <p v-else-if="hint" :id="`${id}-hint`" class="text-label text-fg-muted">{{ hint }}</p>
    </LvFieldRoot>
</template>
