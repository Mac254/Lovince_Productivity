<script setup lang="ts">
import { LvMeter } from '@lovince/ui-vue';
import { computed } from 'vue';

const props = defineProps<{
    value: number;
    max: number;
    label: string;
    valueText?: string;
    tone?: 'accent' | 'highlight' | 'warning' | 'danger';
}>();

const limit = computed(() => (props.max > 0 ? props.max : 1));
const over = computed(() => props.value > limit.value);
</script>

<template>
    <LvMeter
        :value="Math.max(0, Math.min(value, limit))"
        :max="limit"
        :low="limit * 0.8"
        :high="limit"
        :optimum="0"
        :label="label"
        :value-text="valueText"
        :data-over="over || undefined"
        :data-tone="tone"
        class="meter h-2 w-full overflow-hidden rounded-full bg-border"
    />
</template>

<style scoped>
.meter :deep([data-meter-indicator]) {
    height: 100%;
    border-radius: inherit;
    background: var(--color-accent);
    transition:
        width var(--duration-slower) var(--ease-out),
        background-color var(--duration-fast) var(--ease-out);
}

.meter[data-level='suboptimum'] :deep([data-meter-indicator]) {
    background: var(--color-warning-fg);
}

.meter[data-over] :deep([data-meter-indicator]) {
    background: var(--color-danger);
}

.meter[data-tone='accent'] :deep([data-meter-indicator]) {
    background: var(--color-accent);
}

.meter[data-tone='highlight'] :deep([data-meter-indicator]) {
    background: var(--color-highlight);
}

.meter[data-tone='warning'] :deep([data-meter-indicator]) {
    background: var(--color-warning-fg);
}

.meter[data-tone='danger'] :deep([data-meter-indicator]) {
    background: var(--color-danger);
}

@starting-style {
    .meter :deep([data-meter-indicator]) {
        width: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .meter :deep([data-meter-indicator]) {
        transition: none;
    }
}
</style>
