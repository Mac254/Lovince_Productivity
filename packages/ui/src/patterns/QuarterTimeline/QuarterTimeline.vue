<script setup lang="ts">
import { computed, useId } from 'vue';
import { RouterLink } from 'vue-router';
import Badge from '../../components/Badge/Badge.vue';
import Card from '../../components/Card/Card.vue';
import IconButton from '../../components/IconButton/IconButton.vue';
import Heading from '../../primitives/Heading/Heading.vue';
import Text from '../../primitives/Text/Text.vue';
import { QUARTERS, quarterOf, yearOf } from './quarters';
import type { QuarterTimelineRow } from './types';

const props = defineProps<{ rows: QuarterTimelineRow[]; today: string; nameLabel: string }>();
const year = defineModel<number>('year', { required: true });

const headingId = useId();
const currentQuarter = computed(() => (yearOf(props.today) === year.value ? quarterOf(props.today) : -1));
</script>

<template>
    <section :aria-labelledby="headingId" class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <Heading :id="headingId" :level="2" role="title">{{ year }} timeline</Heading>
            <div class="flex items-center gap-2" role="group" aria-label="Year">
                <IconButton icon="chevron-left" label="Previous year" size="sm" @click="year--" />
                <p class="min-w-16 text-center text-label font-semibold tabular" aria-live="polite">{{ year }}</p>
                <IconButton icon="chevron-right" label="Next year" size="sm" @click="year++" />
            </div>
        </div>

        <slot v-if="$slots.status" name="status" />
        <Card v-else class="gap-0 p-0">
            <div class="hidden grid-cols-5 gap-2 border-b border-border p-4 sm:grid">
                <Text as="span" role="label" tone="muted">{{ nameLabel }}</Text>
                <div v-for="(quarter, index) in QUARTERS" :key="quarter.label" class="flex items-baseline gap-2">
                    <Text as="span" role="label" class="font-semibold">{{ quarter.label }}</Text>
                    <Text as="span" role="label" tone="muted">{{ quarter.months }}</Text>
                    <Badge v-if="index === currentQuarter" tone="accent">Now</Badge>
                </div>
            </div>
            <ol class="divide-y divide-border">
                <li v-for="row in rows" :key="row.id" class="grid grid-cols-1 gap-2 p-4 sm:grid-cols-5">
                    <div class="flex min-w-0 flex-col gap-1 pb-2 sm:pr-2 sm:pb-0">
                        <span class="flex items-center gap-2">
                            <span
                                aria-hidden="true"
                                :class="['inline-block size-2 shrink-0 rounded-full', row.markClass]"
                            />
                            <RouterLink
                                v-if="row.to"
                                :to="row.to"
                                class="min-w-0 text-label font-semibold break-words underline-offset-4 hover:underline"
                                >{{ row.title }}</RouterLink
                            >
                            <span v-else class="min-w-0 text-label font-semibold break-words">{{ row.title }}</span>
                        </span>
                        <Text role="label" tone="muted" tabular>{{ row.summary }}</Text>
                    </div>
                    <div
                        v-for="(items, index) in row.items"
                        :key="index"
                        :class="[
                            'flex flex-col gap-2 rounded-md p-3',
                            row.active[index] && row.tintClass,
                            !row.active[index] && !items.length && 'max-sm:hidden',
                        ]"
                    >
                        <span
                            v-if="row.active[index]"
                            aria-hidden="true"
                            :class="['h-1 rounded-full', row.markClass]"
                        />
                        <Text as="span" role="label" class="font-semibold sm:hidden">{{ QUARTERS[index]?.label }}</Text>
                        <ul v-if="items.length" class="flex flex-col gap-2">
                            <li v-for="item in items" :key="item.id" class="flex flex-col">
                                <Text as="span" role="label" tone="muted" tabular>{{ item.when }}</Text>
                                <component
                                    :is="item.to ? RouterLink : 'span'"
                                    :to="item.to"
                                    :class="[
                                        'text-label break-words',
                                        item.to && 'underline-offset-4 hover:underline',
                                        item.done && 'text-fg-muted line-through',
                                    ]"
                                    >{{ item.title }}</component
                                >
                            </li>
                        </ul>
                    </div>
                </li>
            </ol>
        </Card>
    </section>
</template>
