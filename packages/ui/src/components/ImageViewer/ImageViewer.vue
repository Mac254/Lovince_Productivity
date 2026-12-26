<script setup lang="ts">
import { useViewer, type MediaAsset } from '@focus/motion';
import { useTemplateRef } from 'vue';
import IconButton from '../IconButton/IconButton.vue';

const props = defineProps<{ items: readonly MediaAsset[]; label: string }>();

const dialog = useTemplateRef<HTMLDialogElement>('dialog');
const viewer = useViewer(dialog, () => props.items);

defineExpose({ open: viewer.open });
</script>

<template>
    <dialog
        ref="dialog"
        :aria-label="label"
        class="m-0 size-full max-h-none max-w-none bg-scrim p-4 text-chrome-fg backdrop:bg-scrim open:flex open:flex-col open:gap-4 sm:p-6"
    >
        <div class="flex items-center justify-between gap-3">
            <span data-viewer="counter" class="text-label tabular" />
            <div class="flex gap-2">
                <IconButton data-viewer="zoom-out" icon="exit-fullscreen" label="Zoom out" variant="secondary" />
                <IconButton data-viewer="zoom-in" icon="fullscreen" label="Zoom in" variant="secondary" />
                <IconButton data-viewer="close" icon="close" label="Close" variant="secondary" />
            </div>
        </div>
        <div
            data-viewer="stage"
            class="grid min-h-0 min-w-0 flex-1 touch-none place-items-center overflow-clip *:h-auto *:max-h-full *:w-auto *:max-w-full *:rounded-lg"
        />
        <div class="flex items-center justify-between gap-3">
            <IconButton
                v-if="items.length > 1"
                data-viewer="previous"
                icon="arrow-left"
                label="Previous image"
                variant="secondary"
            />
            <p data-viewer="caption" class="text-label" />
            <IconButton
                v-if="items.length > 1"
                data-viewer="next"
                icon="arrow-right"
                label="Next image"
                variant="secondary"
            />
        </div>
        <p data-viewer="status" role="status" class="sr-only" />
    </dialog>
</template>
