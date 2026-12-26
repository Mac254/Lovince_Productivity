<script setup lang="ts">
import { api, errorMessage, isApiError } from '@focus/api-client';
import type { AccountingCategory, ChatItem, FinancialAccount } from '@focus/types';
import { isAmount } from '@/features/accounting/money';

type Kind = 'expense' | 'income' | 'transfer';

const props = defineProps<{ item: ChatItem; accounts: FinancialAccount[]; categories: AccountingCategory[] }>();
const emit = defineEmits<{ saved: [item: ChatItem]; discard: [] }>();

const toast = useToast();
const id = useId();
const kinds: { value: Kind; label: string }[] = [
    { value: 'expense', label: 'Expense' },
    { value: 'income', label: 'Income' },
    { value: 'transfer', label: 'Transfer' },
];
const form = reactive({
    type: (props.item.transaction_type ?? 'expense') as Kind,
    amount: props.item.amount ?? '',
    description: props.item.title,
    account_id: props.item.account_id,
    to_account_id: props.item.to_account_id,
    category_id: (props.item.category_id ?? '') as number | '',
});
const errors = ref<Record<string, string>>({});
const saving = ref(false);

const open = computed(() => props.accounts.filter((account) => !account.archived));
const currency = computed(() => open.value.find((account) => account.id === form.account_id)?.currency ?? 'KES');
const accountOptions = computed(() => open.value.map(({ id: value, name: label }) => ({ value, label })));
const toOptions = computed(() =>
    open.value
        .filter((account) => account.id !== form.account_id && account.currency === currency.value)
        .map(({ id: value, name: label }) => ({ value, label })),
);
const categoryOptions = computed(() => [
    { value: '' as const, label: 'Uncategorised' },
    ...props.categories
        .filter((category) => category.kind === form.type && !category.archived)
        .map(({ id: value, name: label }) => ({ value, label })),
]);

watch(
    () => form.type,
    () => (form.category_id = ''),
);

function validate(): boolean {
    const found: Record<string, string> = {};
    if (!isAmount(form.amount, currency.value)) found.amount = 'Enter an amount above zero.';
    if (!form.description.trim()) found.description = 'Say what it was for.';
    if (!form.account_id) found.account_id = 'Choose an account.';
    if (form.type === 'transfer' && !form.to_account_id) found.to_account_id = 'Choose where the money goes.';
    errors.value = found;
    return !Object.keys(found).length;
}

async function submit(): Promise<void> {
    if (!validate()) return;
    saving.value = true;
    try {
        const saved = await api.chat.saveMoney(props.item.id, {
            type: form.type,
            amount: form.amount.trim(),
            description: form.description.trim(),
            date: props.item.date,
            account_id: form.account_id!,
            to_account_id: form.type === 'transfer' ? form.to_account_id : null,
            category_id: form.type === 'transfer' ? null : form.category_id || null,
        });
        emit('saved', saved);
    } catch (e) {
        if (isApiError(e) && e.isValidation) errors.value = e.fieldErrors();
        else toast.error(errorMessage(e, 'Could not save it. Trying again is safe.'));
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <form class="flex flex-col gap-4" novalidate @submit.prevent="submit">
        <Alert v-if="item.notice" tone="warning">{{ item.notice }}</Alert>
        <div v-if="item.amounts.length" class="flex flex-col gap-3">
            <p class="text-label">You mentioned more than one amount. Which is it?</p>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="amount in item.amounts"
                    :key="amount"
                    variant="outline"
                    size="sm"
                    @click="form.amount = amount"
                >
                    {{ currency }} {{ amount }}
                </Button>
            </div>
        </div>
        <SegmentedControl v-model="form.type" label="Kind of transaction" :options="kinds" />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input
                :id="`${id}-amount`"
                v-model="form.amount"
                :label="`Amount (${currency})`"
                inputmode="decimal"
                :error="errors.amount"
            />
            <Input :id="`${id}-for`" v-model="form.description" label="What for" :error="errors.description" />
            <Select
                :id="`${id}-account`"
                v-model="form.account_id"
                :label="form.type === 'transfer' ? 'From account' : 'Account'"
                :options="accountOptions"
                :error="errors.account_id"
            />
            <Select
                v-if="form.type === 'transfer'"
                :id="`${id}-to`"
                v-model="form.to_account_id"
                label="To account"
                :options="toOptions"
                :error="errors.to_account_id"
            />
            <Select
                v-else
                :id="`${id}-category`"
                v-model="form.category_id"
                label="Category"
                :options="categoryOptions"
                :error="errors.category_id"
            />
        </div>
        <div class="flex flex-wrap gap-2">
            <Button type="submit" size="sm" :loading="saving">Save</Button>
            <Button variant="outline" size="sm" :disabled="saving" @click="emit('discard')">Don’t save</Button>
        </div>
    </form>
</template>
