<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import Badge from '../../components/Badge/Badge.vue';
import Card from '../../components/Card/Card.vue';
import DropdownMenu from '../../components/DropdownMenu/DropdownMenu.vue';
import type { MenuItem } from '../../components/DropdownMenu/types';
import ProgressRing from '../../components/ProgressRing/ProgressRing.vue';
import type { IconName } from '../../icons/registry';
import Icon from '../../primitives/Icon/Icon.vue';
import Text from '../../primitives/Text/Text.vue';
import type { ProgressTileFact } from './types';

withDefaults(
    defineProps<{
        id: string;
        title: string;
        to?: RouteLocationRaw;
        caption: string;
        icon: IconName;
        iconClass?: string;
        percent: number;
        reached?: boolean;
        ringLabel: string;
        value: string;
        valueHint: string;
        facts: [ProgressTileFact, ProgressTileFact];
        menu: MenuItem[];
        muted?: boolean;
    }>(),
    { to: undefined, iconClass: 'text-highlight-fg', reached: false, muted: false },
);
</script>

<template>
    <Card as="article" class="flex flex-col gap-4" :class="muted && 'opacity-70'" :aria-labelledby="id">
        <div class="flex items-start justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                <span
                    :class="[
                        'inline-flex size-(--control-md) shrink-0 items-center justify-center rounded-md bg-surface-raised',
                        iconClass,
                    ]"
                >
                    <Icon :name="icon" size="md" motion="pop" />
                </span>
                <div class="min-w-0">
                    <RouterLink
                        v-if="to"
                        :id="id"
                        :to="to"
                        class="block truncate font-semibold underline-offset-4 hover:underline"
                        >{{ title }}</RouterLink
                    >
                    <p v-else :id="id" class="truncate font-semibold">{{ title }}</p>
                    <Text as="p" role="caption" tone="muted" truncate>{{ caption }}</Text>
                </div>
            </div>
            <DropdownMenu :items="menu" :label="`Actions for ${title}`" size="sm" />
        </div>

        <div class="flex items-center gap-4">
            <ProgressRing :value="percent" :tone="reached ? 'highlight' : 'accent'" :label="ringLabel" />
            <div class="flex min-w-0 flex-col gap-1">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-display text-title font-semibold tracking-tight tabular">{{ value }}</p>
                    <Badge v-if="reached" dot tone="success">Reached</Badge>
                </div>
                <Text as="p" role="caption" tone="muted" class="tabular">{{ valueHint }}</Text>
            </div>
        </div>

        <dl class="mt-auto grid grid-cols-2 gap-3 text-label">
            <div v-for="fact in facts" :key="fact.label" class="min-w-0">
                <dt class="truncate text-fg-muted">{{ fact.label }}</dt>
                <dd class="truncate font-semibold tabular">{{ fact.value }}</dd>
            </div>
        </dl>

        <slot />
    </Card>
</template>
