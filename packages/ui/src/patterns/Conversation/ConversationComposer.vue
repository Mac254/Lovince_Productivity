<script setup lang="ts">
import {
    LvMessageComposerInput,
    LvMessageComposerRoot,
    LvMessageComposerSend,
    LvMessageComposerSuggestion,
} from '@lovince/ui-vue/message-composer';
import Icon from '../../primitives/Icon/Icon.vue';

defineProps<{ label: string; placeholder?: string; busy?: boolean; maxLength?: number; suggestions?: string[] }>();
const model = defineModel<string>({ default: '' });
const emit = defineEmits<{ send: [text: string] }>();
</script>

<template>
    <LvMessageComposerRoot
        v-slot="{ length, overLimit }"
        v-model="model"
        :generating="busy"
        :max-length="maxLength"
        :labels="{ input: label }"
        class="flex flex-col gap-3"
        @send="emit('send', $event)"
    >
        <div v-if="suggestions?.length" class="flex flex-wrap gap-2">
            <LvMessageComposerSuggestion
                v-for="text in suggestions"
                :key="text"
                :text="text"
                class="rounded-full border border-border-control bg-surface px-4 py-2 text-label text-fg hover:border-border-strong focus-visible:outline-2 focus-visible:outline-highlight"
            />
        </div>
        <div
            class="flex items-end gap-2 rounded-lg border border-border-control bg-surface p-2 focus-within:border-highlight hover:border-border-strong"
        >
            <LvMessageComposerInput
                :placeholder="placeholder"
                rows="1"
                class="field-sizing-content max-h-40 min-h-(--control-md) min-w-0 flex-1 resize-none bg-transparent px-2 py-2 text-body text-fg placeholder:text-fg-subtle focus-visible:outline-none"
            />
            <LvMessageComposerSend
                aria-label="Send"
                class="inline-flex size-(--control-md) shrink-0 items-center justify-center rounded-md bg-highlight text-highlight-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-highlight disabled:cursor-not-allowed disabled:opacity-50 data-disabled:cursor-not-allowed data-disabled:opacity-50"
            >
                <Icon name="send" size="md" />
            </LvMessageComposerSend>
        </div>
        <p v-if="overLimit" role="alert" class="text-caption text-danger-fg">
            {{ length - (maxLength ?? 0) }} characters too long. Send it in two parts.
        </p>
    </LvMessageComposerRoot>
</template>
