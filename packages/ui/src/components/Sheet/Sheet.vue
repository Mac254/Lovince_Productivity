<script setup lang="ts">
import {
    LvSheetClose,
    LvSheetContent,
    LvSheetDescription,
    LvSheetOverlay,
    LvSheetPortal,
    LvSheetRoot,
    LvSheetTitle,
} from '@lovince/ui-vue';
import { computed, useTemplateRef } from 'vue';
import { useCompact } from '../../composables/useCompact';
import { provideLayer } from '../../composables/useLayer';
import IconButton from '../IconButton/IconButton.vue';

const props = withDefaults(
    defineProps<{
        title: string;
        description?: string;
        tone?: 'surface' | 'chrome';
        side?: 'left' | 'right';
        size?: 'form' | 'nav';
    }>(),
    { tone: 'surface', side: 'right', size: 'form' },
);
const open = defineModel<boolean>('open', { required: true });
provideLayer(useTemplateRef<HTMLElement>('layer'));

const compact = useCompact();
const side = computed(() => (compact.value ? 'bottom' : props.side));

const sides = {
    right: 'inset-y-3 right-3 left-3 sm:left-auto sm:w-full',
    left: 'inset-y-3 left-3 right-3 sm:right-auto sm:w-full',
    bottom: 'inset-x-0 bottom-0 max-h-(--dialog-max-height) rounded-b-none border-b-0 pb-(--safe-bottom)',
};
</script>

<template>
    <LvSheetRoot v-model:open="open" :side="side" variant="floating">
        <LvSheetPortal>
            <LvSheetOverlay class="sheet-overlay fixed inset-0 z-(--z-overlay) bg-scrim" />
            <LvSheetContent
                :class="[
                    'sheet fixed z-(--z-modal) flex flex-col overflow-hidden rounded-lg border shadow-overlay focus-visible:outline-none',
                    sides[side],
                    side === 'bottom' ? '' : props.size === 'nav' ? 'max-w-(--sidebar-width)' : 'max-w-form',
                    tone === 'chrome'
                        ? 'border-chrome-border bg-chrome text-chrome-fg'
                        : 'border-border bg-surface-overlay text-fg',
                ]"
            >
                <header
                    :class="[
                        'flex items-start justify-between gap-4 border-b p-6',
                        tone === 'chrome' ? 'border-chrome-border' : 'border-border',
                    ]"
                >
                    <div class="flex flex-col gap-1">
                        <LvSheetTitle
                            tabindex="-1"
                            data-autofocus
                            class="font-display text-heading font-medium tracking-tight text-balance focus:outline-none"
                        >
                            {{ title }}
                        </LvSheetTitle>
                        <LvSheetDescription
                            v-if="description"
                            :class="['text-label', tone === 'chrome' ? 'text-chrome-fg-muted' : 'text-fg-muted']"
                        >
                            {{ description }}
                        </LvSheetDescription>
                    </div>
                    <LvSheetClose as-child>
                        <IconButton
                            icon="close"
                            :label="`Close ${title.toLowerCase()}`"
                            :variant="tone === 'chrome' ? 'secondary' : 'ghost'"
                            size="sm"
                        />
                    </LvSheetClose>
                </header>
                <div class="flex flex-1 flex-col gap-8 overflow-y-auto p-6">
                    <slot />
                </div>
                <footer
                    v-if="$slots.footer"
                    :class="[
                        'flex flex-wrap justify-end gap-2 border-t px-6 py-4',
                        tone === 'chrome' ? 'border-chrome-border' : 'border-border',
                    ]"
                >
                    <slot name="footer" />
                </footer>
                <div ref="layer" />
            </LvSheetContent>
        </LvSheetPortal>
    </LvSheetRoot>
</template>

<style scoped>
.sheet[data-state='open']:not([data-swiping], [data-settling]) {
    animation: sheet-in-right var(--duration-normal) var(--ease-out);
}

.sheet[data-state='closed'] {
    animation: sheet-out-right var(--duration-fast) var(--ease-in) forwards;
}

.sheet[data-side='left'][data-state='open']:not([data-swiping], [data-settling]) {
    animation-name: sheet-in-left;
}

.sheet[data-side='left'][data-state='closed'] {
    animation-name: sheet-out-left;
}

.sheet[data-side='bottom'][data-state='open']:not([data-swiping], [data-settling]) {
    animation-name: sheet-in-bottom;
}

.sheet[data-side='bottom'][data-state='closed'] {
    animation-name: sheet-out-bottom;
}

.sheet[data-state='closed'][data-swiped] {
    animation: none;
}

.sheet-overlay[data-state='open'] {
    animation: fade-in var(--duration-normal) var(--ease-out);
}

.sheet-overlay[data-state='closed'] {
    animation: fade-out var(--duration-fast) var(--ease-in) forwards;
}

@keyframes sheet-in-right {
    from {
        transform: translateX(110%);
    }
}

@keyframes sheet-in-left {
    from {
        transform: translateX(-110%);
    }
}

@keyframes sheet-out-right {
    to {
        transform: translateX(110%);
    }
}

@keyframes sheet-out-left {
    to {
        transform: translateX(-110%);
    }
}

@keyframes sheet-in-bottom {
    from {
        transform: translateY(110%);
    }
}

@keyframes sheet-out-bottom {
    to {
        transform: translateY(110%);
    }
}

@keyframes fade-in {
    from {
        opacity: 0;
    }
}

@keyframes fade-out {
    to {
        opacity: 0;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sheet[data-state],
    .sheet-overlay[data-state] {
        animation: none;
    }
}
</style>
