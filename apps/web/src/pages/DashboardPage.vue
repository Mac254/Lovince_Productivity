<script setup lang="ts">
import type { DashboardTile as TileId } from '@focus/types';
import { useTaskEditing } from '@/features/tasks/useTaskEditing';
import { useDashboardLayout } from '@/features/dashboard/useDashboardLayout';
import DashboardHero from '@/features/dashboard/DashboardHero.vue';
import DashboardTile from '@/features/dashboard/DashboardTile.vue';

const widgets = useDashboardWidgetsStore();
const dashboard = useDashboardStore();
const goalsStore = useGoalsStore();
const layout = useDashboardLayout();

let detach: (() => void) | undefined;
onMounted(() => (detach = widgets.attach()));
onBeforeUnmount(() => detach?.());

const refresh = () => {
    goalsStore.reset();
    return dashboard.invalidate();
};
const { actions, dialogOpen, current, defaults, deleting, deletingBusy, create, confirmDelete } =
    useTaskEditing(refresh);
const goalDialog = ref(false);
const customising = ref(false);

const titles: Record<TileId, string> = {
    plan: 'Today’s plan',
    money: 'Spending',
    highlights: 'Highlights',
    upcoming: 'Upcoming',
    goals: 'Goals',
    activity: 'Activity',
    types: 'By type',
    integration: 'Integration',
    journal: 'Journal',
    achievements: 'Achievements',
    blockers: 'Blockers',
    quote: 'Quote',
};

const dragOver = ref<TileId | null>(null);
function onDrop(event: DragEvent, target: TileId): void {
    dragOver.value = null;
    const id = event.dataTransfer?.getData('text/plain') as TileId | undefined;
    if (!id || id === target) return;
    layout.move(
        id,
        layout.visible.value.findIndex((w) => w.id === target),
    );
}

function moveVisible(id: TileId, to: number): void {
    const target = layout.visible.value[to];
    if (target)
        layout.move(
            id,
            layout.widgets.value.findIndex((w) => w.id === target.id),
        );
}
</script>

<template>
    <div class="flex flex-col gap-6">
        <DashboardHero @add="create()" @recorded="refresh" />

        <div class="flex flex-wrap items-center justify-between gap-3">
            <Heading :level="2" class="sr-only">Your dashboard</Heading>
            <div v-if="customising && layout.hidden.value.length" class="flex flex-wrap items-center gap-2">
                <Text role="label" tone="muted">Hidden:</Text>
                <Button
                    v-for="w in layout.hidden.value"
                    :key="w.id"
                    variant="outline"
                    size="sm"
                    icon-start="add"
                    @click="layout.update(w.id, { hidden: false })"
                    >{{ titles[w.id] }}</Button
                >
            </div>
            <span v-else />
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="customising && layout.customised.value"
                    variant="ghost"
                    size="sm"
                    icon-start="undo"
                    @click="layout.reset()"
                    >Reset layout</Button
                >
                <Button variant="ghost" size="sm" icon-start="target" @click="goalDialog = true">New goal</Button>
                <Button
                    :variant="customising ? 'primary' : 'outline'"
                    size="sm"
                    :icon-start="customising ? 'check' : 'grid'"
                    :aria-pressed="customising"
                    @click="customising = !customising"
                    >{{ customising ? 'Done' : 'Customise' }}</Button
                >
            </div>
        </div>

        <Text v-if="customising" role="label" tone="muted"
            >Drag a section, or use its arrows, to move it. Changes save on their own.</Text
        >

        <div v-if="layout.ready.value" class="grid grid-flow-row-dense grid-cols-1 items-stretch gap-6 lg:grid-cols-2">
            <DashboardTile
                v-for="(w, i) in layout.visible.value"
                :key="w.id"
                :item="w"
                :index="i"
                :count="layout.visible.value.length"
                :customising="customising"
                :class="dragOver === w.id ? 'rounded-lg ring-2 ring-focus-ring' : ''"
                @dragover.prevent="customising && (dragOver = w.id)"
                @dragleave="dragOver === w.id && (dragOver = null)"
                @drop.prevent="onDrop($event, w.id)"
                @move="moveVisible(w.id, $event)"
                @update="layout.update(w.id, $event)"
                @toggle="actions.toggleComplete"
                @star="actions.toggleHighlight"
                @add="create()"
                @changed="refresh"
            />
        </div>
        <div v-else class="grid grid-cols-1 gap-6 lg:grid-cols-2" aria-busy="true" aria-label="Loading dashboard">
            <Skeleton v-for="n in 4" :key="n" class="h-48" />
        </div>

        <TaskFormDialog v-model:open="dialogOpen" :task="current" :defaults="defaults" @saved="refresh" />
        <GoalFormDialog v-model:open="goalDialog" :goal="null" @saved="refresh" />
        <ConfirmDialog
            :open="!!deleting"
            title="Delete task?"
            :message="`“${deleting?.title}” will be permanently deleted.`"
            :loading="deletingBusy"
            @update:open="!$event && (deleting = null)"
            @confirm="confirmDelete"
        />
    </div>
</template>
