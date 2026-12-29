<script setup lang="ts">
import type { IconName } from '@focus/ui';

defineProps<{ title: string; description: string; icon: IconName; error?: string | null }>();
const titleId = useId();
</script>

<template>
    <div class="grid min-h-dvh grid-cols-1 lg:grid-cols-2">
        <aside class="relative hidden overflow-hidden border-r border-chrome-border bg-chrome text-chrome-fg lg:block">
            <picture>
                <source type="image/avif" srcset="/auth/benz-720.avif 720w, /auth/benz.avif 1200w" sizes="50vw" />
                <img
                    src="/auth/benz.webp"
                    srcset="/auth/benz-720.webp 720w, /auth/benz.webp 1200w"
                    sizes="50vw"
                    alt=""
                    width="1200"
                    height="1500"
                    fetchpriority="high"
                    decoding="async"
                    class="absolute inset-0 size-full object-cover"
                />
            </picture>
            <div class="auth-fade absolute inset-0" aria-hidden="true" />
            <div class="relative flex h-full flex-col justify-between gap-12 p-12">
                <p class="text-display-sm"><Wordmark /></p>
                <div class="flex max-w-prose flex-col gap-4">
                    <p class="text-display-md font-display text-balance">
                        Plan the day, record the work, see the year.
                    </p>
                    <p class="flex items-center gap-2 text-caption text-chrome-fg-muted">
                        <Icon name="lock" size="sm" />
                        Private to you. Sessions use secure cookies, never stored tokens.
                    </p>
                </div>
            </div>
        </aside>

        <main class="flex flex-col">
            <div class="relative h-56 overflow-hidden bg-chrome lg:hidden" aria-hidden="true">
                <picture>
                    <source type="image/avif" srcset="/auth/benz-720.avif" />
                    <img
                        src="/auth/benz-720.webp"
                        alt=""
                        width="720"
                        height="900"
                        decoding="async"
                        class="absolute inset-0 size-full object-cover object-center"
                    />
                </picture>
                <div class="auth-fade absolute inset-0" />
            </div>
            <div class="flex flex-1 items-center justify-center px-4 py-12 sm:px-8">
                <section class="flex w-full max-w-form flex-col gap-8" :aria-labelledby="titleId">
                    <p class="text-title sm:text-display-sm lg:hidden"><Wordmark /></p>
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
            </div>
        </main>
    </div>
</template>

<style scoped>
.auth-fade {
    background: linear-gradient(
        to top,
        var(--color-chrome) 0%,
        color-mix(in oklab, var(--color-chrome) 72%, transparent) 40%,
        color-mix(in oklab, var(--color-chrome) 10%, transparent) 70%,
        color-mix(in oklab, var(--color-chrome) 45%, transparent) 100%
    );
}
</style>
