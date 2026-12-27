<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import { LIMITS, type AccountingCategory, type ChatItem, type FinancialAccount } from '@focus/types';
import type { IconName } from '@focus/ui';
import { formatDate, formatMinutes, todayIso } from '@/lib/dates';
import MoneyDraft from './MoneyDraft.vue';

const props = defineProps<{ item: ChatItem; accounts: FinancialAccount[]; categories: AccountingCategory[] }>();
const emit = defineEmits<{ changed: [item: ChatItem] }>();

const toast = useToast();
const busy = ref(false);
const journal = ref(props.item.text ?? '');
const journalId = useId();

const icons: Record<ChatItem['kind'], IconName> = {
    task: 'check-circle',
    reading: 'book',
    journal: 'journal',
    money: 'wallet',
    moment: 'chat',
    moved: 'calendar-check',
};
const outcome = computed(() => {
    if (props.item.state === 'undone') return 'Not saved';
    if (props.item.state === 'draft') return 'Needs your OK';
    if (props.item.kind === 'task') {
        if (props.item.planned) return props.item.due ? 'Added to your tasks' : 'Added to your tasks, no date yet';
        if (props.item.ongoing) return 'Time added to the open task';
        return props.item.created ? 'Added as done' : 'Ticked off';
    }
    return {
        reading: 'Added to the reading log',
        journal: 'Added to your journal',
        money: 'Recorded',
        moment: 'Not saved',
        moved: 'Due today now',
    }[props.item.kind];
});
const confirmLabel = computed(() => {
    if (props.item.question === 'which') return 'Something else, add it';
    return props.item.question === 'save' ? 'Save' : 'Add again';
});
const account = computed(() => props.accounts.find((entry) => entry.id === props.item.account_id));
const category = computed(() => props.categories.find((entry) => entry.id === props.item.category_id));
const day = computed(() => {
    const date = props.item.planned ? props.item.due : props.item.date;
    if (!date) return null;
    return date === todayIso() ? 'Today' : formatDate(date);
});
const details = computed(() =>
    [
        outcome.value,
        day.value,
        props.item.minutes && formatMinutes(props.item.minutes),
        props.item.chapters && `${props.item.chapters} ${props.item.chapters === 1 ? 'chapter' : 'chapters'}`,
        props.item.amount &&
            props.item.state === 'saved' &&
            `${account.value?.currency ?? ''} ${props.item.amount}`.trim(),
        props.item.kind === 'money' && props.item.state === 'saved' && account.value?.name,
        props.item.kind === 'money' && props.item.state === 'saved' && category.value?.name,
    ]
        .filter(Boolean)
        .join(' · '),
);

async function run(work: () => Promise<ChatItem>, failure: string): Promise<void> {
    busy.value = true;
    try {
        emit('changed', await work());
    } catch (e) {
        toast.error(errorMessage(e, failure));
    } finally {
        busy.value = false;
    }
}

const confirm = (taskId?: number) => run(() => api.chat.confirm(props.item.id, taskId), 'Could not save it.');
const acceptType = () => run(() => api.chat.acceptType(props.item.id), 'Could not set the type.');
const addTime = () => run(() => api.chat.addTrackedTime(props.item.id), 'Could not add the time.');
const keep = (as: 'journal' | 'task') => run(() => api.chat.keep(props.item.id, as), 'Could not save it.');
const saveJournal = () => run(() => api.chat.saveJournal(props.item.id, journal.value.trim()), 'Could not save it.');
const undo = () => run(() => api.chat.undo(props.item.id), 'Could not undo it.');
</script>

<template>
    <li v-if="item.kind === 'moment'" class="flex flex-wrap gap-2">
        <Button
            :variant="item.likely_work ? 'primary' : 'outline'"
            size="sm"
            icon-start="check"
            :disabled="busy"
            @click="keep('task')"
            >Save as done</Button
        >
        <Button variant="outline" size="sm" icon-start="journal" :disabled="busy" @click="keep('journal')"
            >Add to journal</Button
        >
        <Button variant="ghost" size="sm" :disabled="busy" @click="undo">Don’t keep it</Button>
    </li>
    <li v-else class="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-surface p-4">
        <div class="flex min-w-0 items-start gap-3">
            <Icon :name="icons[item.kind]" size="md" class="shrink-0 text-fg-muted" />
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <p
                    :class="[
                        'text-body font-semibold wrap-anywhere',
                        item.state === 'undone' && 'text-fg-muted line-through',
                    ]"
                >
                    {{ item.title }}
                </p>
                <p class="text-caption text-fg-muted">{{ details }}</p>
            </div>
            <Button
                v-if="item.state === 'saved'"
                variant="outline"
                size="sm"
                icon-start="undo"
                :loading="busy"
                :aria-label="`Undo ${item.title}`"
                @click="undo"
            >
                Undo
            </Button>
        </div>

        <div v-if="item.suggested_type || item.suggested_time" class="flex flex-wrap gap-2">
            <Button
                v-if="item.suggested_time"
                variant="outline"
                size="sm"
                icon-start="clock"
                :disabled="busy"
                @click="addTime"
            >
                Add {{ formatMinutes(item.suggested_time.minutes) }} tracked on {{ item.suggested_time.project }}
            </Button>
            <Button
                v-if="item.suggested_type"
                variant="outline"
                size="sm"
                icon-start="tag"
                :disabled="busy"
                @click="acceptType"
            >
                Mark as {{ item.suggested_type.name }}
            </Button>
        </div>

        <template v-if="item.state === 'draft'">
            <MoneyDraft
                v-if="item.kind === 'money'"
                :item="item"
                :accounts="accounts"
                :categories="categories"
                @saved="emit('changed', $event)"
                @discard="undo"
            />
            <form v-else-if="item.question === 'journal'" class="flex flex-col gap-3" @submit.prevent="saveJournal">
                <Textarea
                    :id="journalId"
                    v-model="journal"
                    label="Your entry"
                    hint="Change anything before you save."
                    rows="6"
                    :maxlength="LIMITS.journal"
                />
                <div class="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" :loading="busy" :disabled="!journal.trim()">Save to journal</Button>
                    <Button variant="outline" size="sm" :disabled="busy" @click="undo">Don’t save</Button>
                </div>
            </form>
            <div v-else class="flex flex-col gap-3">
                <p class="text-label">
                    <template v-if="item.question === 'which'">Which task did you finish?</template>
                    <template v-else-if="item.question === 'full'">That day’s journal entry is full.</template>
                    <template v-else-if="item.question === 'save'">Save this?</template>
                    <template v-else>You already recorded this for that day. Add it again?</template>
                </p>
                <div class="flex flex-wrap gap-2">
                    <Button
                        v-for="choice in item.choices"
                        :key="choice.id"
                        variant="outline"
                        size="sm"
                        :disabled="busy"
                        @click="confirm(choice.id)"
                    >
                        {{ choice.title }}
                    </Button>
                    <Button v-if="item.question !== 'full'" size="sm" :disabled="busy" @click="confirm()">
                        {{ confirmLabel }}
                    </Button>
                    <Button variant="outline" size="sm" :disabled="busy" @click="undo">Don’t save</Button>
                </div>
            </div>
        </template>
    </li>
</template>
