<script setup lang="ts">
import type { IconName } from '@focus/ui';

defineProps<{ title: string; description: string; icon: IconName; error?: string | null }>();
const titleId = useId();

const points: { icon: IconName; title: string; text: string }[] = [
    { icon: 'tasks', title: 'Plan and record the day', text: 'Tasks, the Planner and a chat that logs what you did.' },
    { icon: 'journal', title: 'Write it down', text: 'A journal drafted from your day, ready for your own words.' },
    {
        icon: 'wallet',
        title: 'Know where money goes',
        text: 'Accounts, budgets and statements that add up to the cent.',
    },
];
</script>

<template>
    <div class="grid min-h-dvh grid-cols-1 lg:grid-cols-2">
        <aside
            class="hidden flex-col justify-between gap-12 border-r border-chrome-border bg-chrome p-12 text-chrome-fg lg:flex"
        >
            <p class="text-display-sm"><Wordmark /></p>
            <div class="flex max-w-prose flex-col gap-8">
                <p class="text-display-md font-display">Plan the day, record the work, see the year.</p>
                <ul class="flex flex-col gap-6">
                    <li v-for="point in points" :key="point.title" class="flex gap-4">
                        <span
                            class="inline-flex size-(--control-md) shrink-0 items-center justify-center rounded-full bg-highlight text-highlight-ink"
                        >
                            <Icon :name="point.icon" size="sm" />
                        </span>
                        <span class="flex flex-col gap-1">
                            <span class="text-label font-semibold">{{ point.title }}</span>
                            <span class="text-label text-chrome-fg-muted">{{ point.text }}</span>
                        </span>
                    </li>
                </ul>
            </div>
            <p class="flex items-center gap-2 text-caption text-chrome-fg-muted">
                <Icon name="lock" size="sm" />
                Private to you. Sessions use secure cookies, never stored tokens.
            </p>
        </aside>

        <main class="flex items-center justify-center px-4 py-12 sm:px-8">
            <section class="flex w-full max-w-form flex-col gap-8" :aria-labelledby="titleId">
                <p class="text-display-sm lg:hidden"><Wordmark /></p>
                <div class="flex flex-col gap-2">
                    <span
                        class="inline-flex size-(--control-lg) items-center justify-center rounded-full bg-highlight text-highlight-ink"
                    >
                        <Icon :name="icon" />
                    </span>
                    <Heading :id="titleId" :level="1" role="heading" class="mt-4">{{ title }}</Heading>
                    <Text tone="muted">{{ description }}</Text>
                </div>
                <Alert v-if="error" tone="danger">{{ error }}</Alert>
                <slot />
                <Text v-if="$slots.footer" role="label" tone="muted" class="border-t border-border pt-6"
                    ><slot name="footer"
                /></Text>
            </section>
        </main>
    </div>
</template>
