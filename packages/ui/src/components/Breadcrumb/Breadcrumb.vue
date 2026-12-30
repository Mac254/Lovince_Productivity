<script setup lang="ts">
import { RouterLink } from 'vue-router';
import Icon from '../../primitives/Icon/Icon.vue';
import type { Crumb } from './types';

defineProps<{ items: Crumb[] }>();
</script>

<template>
    <nav aria-label="Breadcrumb" class="min-w-0">
        <ol class="flex min-w-0 items-center gap-1 text-label text-fg-muted">
            <li v-for="(item, index) in items" :key="index" class="flex min-w-0 items-center gap-1">
                <Icon v-if="index > 0" name="chevron-right" class="shrink-0 text-fg-subtle" />
                <RouterLink
                    v-if="item.to && index < items.length - 1"
                    :to="item.to"
                    class="shrink-0 rounded-sm whitespace-nowrap transition-colors duration-(--duration-instant) hover:text-fg focus-visible:outline-2 focus-visible:outline-focus-ring"
                >
                    {{ item.label }}
                </RouterLink>
                <span
                    v-else
                    :aria-current="index === items.length - 1 ? 'page' : undefined"
                    class="truncate"
                    :class="index === items.length - 1 && 'text-fg'"
                >
                    {{ item.label }}
                </span>
            </li>
        </ol>
    </nav>
</template>
