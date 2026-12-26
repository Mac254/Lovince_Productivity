<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import { LIMITS, type ChatItem, type ChatMessage, type ChatMessageInput } from '@focus/types';
import { useAccountingLists } from '@/features/accounting/useAccounting';
import ChatItemCard from '@/features/chat/ChatItemCard.vue';
import { todayIso } from '@/lib/dates';

const outbox = useOutboxStore();
const settings = useSettingsStore();
const dashboard = useDashboard();
const goals = useGoalsStore();
const toast = useToast();
const { accounts, categories, load: loadLists } = useAccountingLists();

const { data, loading, error, run } = useAsync((signal) => api.chat.list({ signal }));
const messages = ref<ChatMessage[]>([]);
const draft = ref('');
const conversation = ref<{ toEnd: () => Promise<void> } | null>(null);
const toEnd = () => conversation.value?.toEnd();
const sending = ref<string | null>(null);
const examples = ['Worked on the website for 2 hours', 'Spent 200 on lunch', 'Yesterday I cleaned the house'];

const waiting = computed(() => outbox.pending.filter((change) => change.kind === 'chat'));
const count = computed(() => messages.value.length * 2 + waiting.value.length + (sending.value ? 1 : 0));
const empty = computed(() => !count.value && !loading.value);

watch(data, (value) => {
    if (!value) return;
    messages.value = value;
    void toEnd();
});
watch(
    () => outbox.synced,
    () => void run(),
);
onMounted(async () => {
    void loadLists().catch(() => undefined);
    await outbox.flush();
    await run();
});

function refresh(): void {
    goals.reset();
    void dashboard.invalidate();
}

function queue(input: ChatMessageInput): void {
    outbox.queueChat(input);
    void toEnd();
}

async function send(body: string): Promise<void> {
    const input = { body, client_key: crypto.randomUUID(), said_on: todayIso() };
    if (waiting.value.length) await outbox.flush();
    if (waiting.value.length) return queue(input);

    sending.value = body;
    void toEnd();
    try {
        messages.value = [...messages.value, await api.chat.send(input)];
        void toEnd();
        refresh();
    } catch (e) {
        if (isOffline(e)) return queue(input);
        draft.value = draft.value || body;
        toast.error(errorMessage(e, 'Could not save that. Try again.'));
    } finally {
        sending.value = null;
    }
}

function replace(item: ChatItem): void {
    messages.value = messages.value.map((message) => ({
        ...message,
        items: message.items.map((entry) => (entry.id === item.id ? item : entry)),
    }));
    refresh();
}
</script>

<template>
    <div class="flex h-(--conversation-height) min-h-96 flex-col gap-6">
        <PageHeader title="Chat" title-id="page-title" description="Say what you did and it’s recorded for you.">
            <template #actions>
                <IconButton
                    icon="settings"
                    label="Chat settings"
                    :to="{ name: 'account', query: { tab: 'features' } }"
                />
            </template>
        </PageHeader>

        <EmptyState
            v-if="!settings.values.chat.enabled"
            icon="chat"
            title="Chat is turned off"
            message="Everything it recorded is still saved. Turn it back on whenever you like."
        >
            <Button @click="settings.set('chat', 'enabled', true)">Turn on Chat</Button>
        </EmptyState>
        <ErrorState v-else-if="error && !messages.length && !waiting.length" :message="error" @retry="run" />
        <Conversation v-else ref="conversation" :count="count" :busy="!!sending" label="Chat messages" class="flex-1">
            <Skeleton v-if="loading && !messages.length" class="h-32" />
            <EmptyState
                v-else-if="empty"
                icon="chat"
                title="What did you do today?"
                message="Write it the way you’d say it. Several things in one message is fine."
            />

            <template v-for="message in messages" :key="message.id">
                <ConversationMessage from="user">{{ message.body }}</ConversationMessage>
                <ConversationMessage from="assistant">
                    {{ message.reply }}
                    <template v-if="message.items.length" #attachments>
                        <ul class="flex w-full max-w-form flex-col gap-3">
                            <ChatItemCard
                                v-for="item in message.items"
                                :key="item.id"
                                :item="item"
                                :accounts="accounts"
                                :categories="categories"
                                @changed="replace"
                            />
                        </ul>
                    </template>
                </ConversationMessage>
            </template>
            <ConversationMessage
                v-for="change in waiting"
                :key="change.input.client_key"
                from="user"
                note="Kept on this device. It will be recorded when the app is reachable."
            >
                {{ change.input.body }}
            </ConversationMessage>
            <ConversationMessage v-if="sending" from="user" note="Saving…">{{ sending }}</ConversationMessage>

            <template #composer>
                <ConversationComposer
                    v-model="draft"
                    label="What did you do?"
                    placeholder="What did you do?"
                    :busy="!!sending"
                    :max-length="LIMITS.chatMessage"
                    :suggestions="empty ? examples : []"
                    @send="send"
                />
            </template>
        </Conversation>
    </div>
</template>
