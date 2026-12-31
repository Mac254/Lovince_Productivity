<script setup lang="ts">
import { LvMessageAuthor, LvMessageContent, LvMessageRoot } from '@lovince/ui-vue/message';

defineProps<{ from: 'user' | 'assistant'; pending?: boolean; note?: string }>();
</script>

<template>
    <LvMessageRoot
        :role="from"
        :status="pending ? 'pending' : 'completed'"
        :class="['flex flex-col gap-2', from === 'user' ? 'items-end' : 'items-start']"
    >
        <LvMessageAuthor class="sr-only" />
        <LvMessageContent
            :class="[
                'max-w-form min-w-0 text-body wrap-anywhere whitespace-pre-line',
                'rounded-lg px-4 py-3',
                from === 'user' ? 'bg-surface-inverse text-fg-inverse' : 'border border-border bg-surface text-fg',
            ]"
        >
            <slot />
        </LvMessageContent>
        <p v-if="note" class="text-caption text-fg-muted">{{ note }}</p>
        <slot name="attachments" />
    </LvMessageRoot>
</template>
