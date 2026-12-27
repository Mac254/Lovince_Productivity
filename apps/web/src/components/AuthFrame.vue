<script setup lang="ts">
import type { IconName } from '@focus/ui';

defineProps<{ title: string; description: string; icon: IconName; error?: string | null }>();
const titleId = useId();
</script>

<template>
    <main class="flex min-h-dvh items-center justify-center px-4 py-12">
        <div class="flex w-full max-w-form flex-col gap-8">
            <p class="text-center text-display-sm sm:text-display-md"><Wordmark /></p>
            <Card as="section" padding="lg" :aria-labelledby="titleId">
                <template #actions>
                    <span
                        class="inline-flex size-(--control-md) items-center justify-center rounded-full bg-highlight text-highlight-ink"
                    >
                        <Icon :name="icon" />
                    </span>
                </template>
                <Heading :id="titleId" :level="1" role="heading">{{ title }}</Heading>
                <Text tone="muted" class="mt-1">{{ description }}</Text>
                <Alert v-if="error" tone="danger" class="mt-6">{{ error }}</Alert>
                <slot />
            </Card>
            <Text v-if="$slots.footer" role="label" tone="muted" class="text-center"><slot name="footer" /></Text>
        </div>
    </main>
</template>
