<script setup lang="ts">
import type { IconMotion, IconName } from '@focus/ui';

const props = withDefaults(
    defineProps<{
        label: string;
        value: number | string | null;
        icon: IconName;
        motion?: IconMotion;
        suffix?: string;
        hint?: string;
        emphasis?: boolean;
        progress?: number;
    }>(),
    { motion: 'pop' },
);

const text = computed(() => typeof props.value === 'string');
const animated = useAnimatedNumber(() => (typeof props.value === 'number' ? props.value : 0));
const display = computed(() => {
    if (props.value === null) return '—';
    if (typeof props.value === 'string') return props.value;
    return `${animated.value}${props.suffix ?? ''}`;
});
const spoken = computed(() => {
    if (props.value === null) return 'Not available';
    return typeof props.value === 'string' ? props.value : `${props.value}${props.suffix ?? ''}`;
});
</script>

<template>
    <Card as="div" :tone="emphasis ? 'highlight' : 'default'" class="group min-w-0 flex-1 basis-60 gap-4">
        <div class="flex items-center justify-between gap-3">
            <p class="text-label font-semibold" :class="emphasis ? 'text-highlight-ink' : 'text-fg-muted'">
                {{ label }}
            </p>
            <span
                :class="[
                    'inline-flex size-(--control-md) shrink-0 items-center justify-center rounded-md',
                    emphasis ? 'bg-highlight-ink text-highlight' : 'bg-surface-raised text-highlight-fg',
                ]"
            >
                <Icon :name="icon" size="md" :motion="motion" class="motion-enter" />
            </span>
        </div>
        <div>
            <p
                class="font-display font-semibold tracking-tight tabular"
                :class="text ? 'text-title' : 'text-display-sm'"
            >
                <span aria-hidden="true">{{ display }}</span>
                <span class="sr-only">{{ spoken }}</span>
            </p>
            <p v-if="hint" class="mt-1 text-label" :class="emphasis ? 'text-highlight-ink' : 'text-fg-muted'">
                {{ hint }}
            </p>
            <ProgressBar
                v-if="progress !== undefined"
                :value="progress"
                :label="`${label} progress`"
                tone="highlight"
                class="mt-3"
            />
        </div>
    </Card>
</template>
