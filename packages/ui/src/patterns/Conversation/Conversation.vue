<script setup lang="ts">
import { LvConversationJump, LvConversationRoot, LvMessageList } from '@lovince/ui-vue/conversation';
import { nextTick, ref } from 'vue';
import Icon from '../../primitives/Icon/Icon.vue';

defineProps<{ count: number; busy?: boolean; label: string }>();

const list = ref<{ $el: HTMLElement } | null>(null);

async function toEnd(): Promise<void> {
    await nextTick();
    const log = list.value?.$el;
    if (log) log.scrollTop = log.scrollHeight;
}

defineExpose({ toEnd });
</script>

<template>
    <LvConversationRoot
        :count="count"
        :status="busy ? 'thinking' : 'idle'"
        :labels="{ log: label }"
        class="relative flex min-h-0 flex-col gap-4"
    >
        <LvMessageList
            ref="list"
            class="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto overscroll-contain rounded-md px-1 py-2 focus-visible:outline-2 focus-visible:outline-highlight"
        >
            <slot />
        </LvMessageList>
        <div class="relative">
            <LvConversationJump
                v-slot="{ unread }"
                class="absolute -top-12 left-1/2 flex -translate-x-1/2 items-center gap-2 rounded-full border border-border bg-surface px-4 py-2 text-label font-semibold text-fg hover:border-border-strong focus-visible:outline-2 focus-visible:outline-highlight"
            >
                <Icon name="chevron-down" size="sm" />
                {{ unread > 0 ? `${unread} new` : 'Latest' }}
            </LvConversationJump>
            <slot name="composer" />
        </div>
    </LvConversationRoot>
</template>
