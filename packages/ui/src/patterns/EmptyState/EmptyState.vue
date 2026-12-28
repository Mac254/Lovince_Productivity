<script setup lang="ts">
import { LvEmptyState } from '@lovince/ui-vue';
import type { IconName } from '../../icons/registry';
import Icon from '../../primitives/Icon/Icon.vue';

withDefaults(defineProps<{ icon: IconName; title: string; message?: string; size?: 'md' | 'sm' }>(), {
    size: 'md',
});
</script>

<template>
    <LvEmptyState
        v-if="size === 'sm'"
        class="flex flex-col items-start gap-3 rounded-lg border border-dashed border-border-control p-4 sm:flex-row sm:items-center"
    >
        <template #icon>
            <span
                class="inline-flex size-(--control-md) shrink-0 items-center justify-center rounded-full bg-surface-raised text-highlight-fg"
            >
                <Icon :name="icon" size="sm" />
            </span>
        </template>
        <div class="flex min-w-0 flex-col gap-1">
            <h3 class="text-label font-semibold">{{ title }}</h3>
            <p v-if="message" class="text-label text-fg-muted">{{ message }}</p>
        </div>
        <template v-if="$slots.default" #actions>
            <div class="shrink-0 sm:ml-auto"><slot /></div>
        </template>
    </LvEmptyState>
    <LvEmptyState
        v-else
        class="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border-control px-6 py-12 text-center"
    >
        <template #icon>
            <span
                class="mb-2 inline-flex size-(--control-lg) items-center justify-center rounded-full bg-surface-raised text-highlight-fg"
            >
                <Icon :name="icon" size="md" />
            </span>
        </template>
        <template #title>
            <span class="font-display text-lead font-medium">{{ title }}</span>
        </template>
        <template v-if="message" #description>
            <span class="block max-w-form text-label text-fg-muted">{{ message }}</span>
        </template>
        <template v-if="$slots.default" #actions>
            <div class="mt-4"><slot /></div>
        </template>
    </LvEmptyState>
</template>
