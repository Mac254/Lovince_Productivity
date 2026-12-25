<script setup lang="ts">
import { useSpotlight } from '@focus/motion';
import { LvCard } from '@lovince/ui-vue';
import { computed, useTemplateRef } from 'vue';
import { provideSurfaceTone } from '../../composables/useSurfaceTone';

const props = withDefaults(
    defineProps<{
        as?: string;
        tone?: 'default' | 'highlight' | 'accent';
        padding?: 'none' | 'md' | 'lg';
        interactive?: boolean;
    }>(),
    { as: 'article', tone: 'default', padding: 'md' },
);

provideSurfaceTone(props.tone);

const spotlit = computed(() => props.interactive && props.tone === 'default');
const card = useTemplateRef<{ $el: HTMLElement }>('card');
useSpotlight(computed(() => (spotlit.value ? (card.value?.$el ?? null) : null)));
</script>

<template>
    <LvCard
        ref="card"
        :as="as"
        :interactive="interactive"
        :class="[
            'relative flex min-w-0 flex-col rounded-lg transition-shadow duration-(--duration-fast)',
            { none: 'overflow-hidden', md: 'p-4 sm:p-6', lg: 'p-6 sm:p-8' }[padding],
            {
                default: 'bg-surface text-fg ring-1 ring-border',
                highlight: 'bg-highlight text-highlight-ink',
                accent: 'bg-accent-solid text-accent-ink',
            }[tone],
            interactive && tone === 'default' && 'hover:shadow-card hover:ring-border-hover',
        ]"
        :data-spotlight="spotlit ? '' : undefined"
    >
        <slot />
        <span v-if="spotlit" data-spotlight-clip aria-hidden="true"><span data-spotlight-light /></span>
    </LvCard>
</template>
