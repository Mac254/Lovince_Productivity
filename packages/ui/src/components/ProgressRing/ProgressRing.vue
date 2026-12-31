<script setup lang="ts">
import { LvCircularProgress } from '@lovince/ui-vue';
import { computed } from 'vue';

const props = withDefaults(defineProps<{ value: number; label: string; tone?: 'accent' | 'highlight' }>(), {
    tone: 'accent',
});

const clamped = computed(() => Math.round(Math.min(100, Math.max(0, props.value))));
</script>

<template>
    <div class="relative inline-grid size-(--ring-size) shrink-0 place-items-center">
        <LvCircularProgress
            :value="clamped"
            :label="label"
            :thickness="3"
            :class="['progress-ring absolute inset-0', tone === 'highlight' ? 'text-highlight' : 'text-accent']"
        />
        <span class="text-caption font-bold tabular" aria-hidden="true"
            ><slot>{{ clamped }}%</slot></span
        >
    </div>
</template>

<style scoped>
.progress-ring :deep(svg) {
    width: 100%;
    height: 100%;
}

.progress-ring :deep([data-track]) {
    color: var(--color-border);
}

.progress-ring :deep([data-indicator]) {
    transition: stroke-dashoffset var(--duration-slower) var(--ease-out);
}

@media (prefers-reduced-motion: reduce) {
    .progress-ring :deep([data-indicator]) {
        transition: none;
    }
}
</style>
