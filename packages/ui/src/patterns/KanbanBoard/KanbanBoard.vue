<script setup lang="ts" generic="T extends { id: string | number; title: string }">
import { shallowRef } from 'vue';
import Badge from '../../components/Badge/Badge.vue';
import DropdownMenu from '../../components/DropdownMenu/DropdownMenu.vue';
import type { MenuItem } from '../../components/DropdownMenu/types';
import Text from '../../primitives/Text/Text.vue';
import type { KanbanColumn } from './types';

const props = defineProps<{ columns: KanbanColumn<T>[]; label: string; empty?: string }>();
const emit = defineEmits<{ move: [item: T, column: string] }>();
defineSlots<{ card(props: { item: T; column: KanbanColumn<T> }): unknown }>();

const dragging = shallowRef<{ item: T; from: string } | null>(null);
const over = shallowRef<string | null>(null);

function start(event: DragEvent, item: T, from: string): void {
    dragging.value = { item, from };
    event.dataTransfer?.setData('text/plain', String(item.id));
    if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
}

function end(): void {
    dragging.value = null;
    over.value = null;
}

const locked = (column: string) => props.columns.find((entry) => entry.id === column)?.locked ?? false;

function enter(event: DragEvent, column: string): void {
    if (!dragging.value || locked(column)) return;
    event.preventDefault();
    over.value = column;
}

function drop(column: string): void {
    const moving = dragging.value;
    end();
    if (moving && moving.from !== column && !locked(column)) emit('move', moving.item, column);
}

function moveMenu(item: T, from: string): MenuItem[] {
    return props.columns
        .filter((column) => column.id !== from && !column.locked)
        .map((column) => ({ label: `Move to ${column.title}`, onSelect: () => emit('move', item, column.id) }));
}
</script>

<template>
    <div role="region" :aria-label="label" class="-mx-4 flex snap-x gap-4 overflow-x-auto px-4 pb-2 sm:mx-0 sm:px-0">
        <section
            v-for="column in columns"
            :key="column.id"
            :aria-labelledby="`kanban-${column.id}`"
            :class="[
                'flex min-w-(--kanban-column) flex-1 snap-start flex-col gap-3 rounded-lg bg-surface-raised p-3 transition-colors duration-(--duration-fast)',
                over === column.id && dragging?.from !== column.id && 'bg-surface-sunken ring-2 ring-focus-ring',
            ]"
            @dragenter="enter($event, column.id)"
            @dragover="enter($event, column.id)"
            @dragleave.self="over = over === column.id ? null : over"
            @drop.prevent="drop(column.id)"
        >
            <header class="flex items-center gap-2 px-1">
                <Text :id="`kanban-${column.id}`" as="h3" role="label" weight="bold">{{ column.title }}</Text>
                <Badge :tone="column.tone ?? 'neutral'">{{ column.items.length }}</Badge>
            </header>
            <ul class="flex flex-col gap-2">
                <li
                    v-for="item in column.items"
                    :key="item.id"
                    draggable="true"
                    :class="[
                        'flex cursor-grab items-start gap-2 rounded-md border border-border bg-surface p-3 active:cursor-grabbing',
                        dragging?.item.id === item.id && 'opacity-50',
                    ]"
                    @dragstart="start($event, item, column.id)"
                    @dragend="end"
                >
                    <div class="min-w-0 flex-1"><slot name="card" :item="item" :column="column" /></div>
                    <DropdownMenu
                        v-if="moveMenu(item, column.id).length"
                        :items="moveMenu(item, column.id)"
                        :label="`Move ${item.title}`"
                        size="sm"
                    />
                </li>
            </ul>
            <Text v-if="!column.items.length" role="caption" tone="muted" class="px-1 py-4 text-center">
                {{ empty ?? 'Nothing here' }}
            </Text>
            <Text v-if="column.more" role="caption" tone="muted" class="px-1">{{ column.more }}</Text>
        </section>
    </div>
</template>
