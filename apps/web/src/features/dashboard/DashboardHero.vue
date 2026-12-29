<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import type { IconName } from '@focus/ui';
import type { RouteLocationRaw } from 'vue-router';
import { focusSummary } from '@/features/clock/focusSummary';
import { dayProgress, dayProgressLabel } from '@/lib/progress';
import { todayIso } from '@/lib/dates';

const emit = defineEmits<{ add: []; recorded: [] }>();

const auth = useAuthStore();
const toast = useToast();
const root = ref<HTMLElement | null>(null);
const { data, error, retry } = useLazyWidget('summary', root, true);

const greeting = computed(() => {
    const hour = new Date().getHours();
    const part = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
    const first = auth.user?.name.split(' ')[0];
    return first ? `${part}, ${first}` : part;
});
const dateLabel = new Intl.DateTimeFormat(undefined, { weekday: 'long', day: 'numeric', month: 'long' }).format(
    new Date(),
);

const day = computed(() => (data.value ? dayProgress(data.value.stats) : null));
const percent = useAnimatedNumber(() => day.value?.percent ?? 0);
const circumference = 2 * Math.PI * 52;
const dash = computed(() => `${(circumference * (day.value?.percent ?? 0)) / 100} ${circumference}`);

const tiles = computed<{ label: string; value: string; hint: string; icon: IconName; to: RouteLocationRaw }[]>(() => {
    const summary = data.value;
    if (!summary) return [];
    const focus = focusSummary(summary.focus);
    const s = summary.stats;
    return [
        {
            label: 'Streak',
            value: `${summary.streak.current} ${summary.streak.current === 1 ? 'day' : 'days'}`,
            hint: summary.streak.active_today
                ? `Active today · best ${summary.streak.best}`
                : 'Do something today to keep it',
            icon: 'flame',
            to: { name: 'metrics' },
        },
        {
            label: 'Focus today',
            value: `${focus.value}${focus.suffix}`,
            hint: focus.hint,
            icon: 'clock',
            to: { name: 'focus' },
        },
        {
            label: 'Done this week',
            value: `${s.completed_this_week}`,
            hint: `${s.completed_today} today · ${s.weekly_completion_rate ?? '—'}${s.weekly_completion_rate === null ? '' : '%'} of the week's due`,
            icon: 'checklist',
            to: { name: 'tasks' },
        },
        {
            label: 'Overdue',
            value: `${s.overdue}`,
            hint: `${s.open_blockers} open ${s.open_blockers === 1 ? 'blocker' : 'blockers'}`,
            icon: 'calendar-clock',
            to: { name: 'tasks' },
        },
    ];
});

const capture = ref('');
const sending = ref(false);

async function record(): Promise<void> {
    const body = capture.value.trim();
    if (!body || sending.value) return;
    sending.value = true;
    try {
        const message = await api.chat.send({ body, client_key: crypto.randomUUID(), said_on: todayIso() });
        capture.value = '';
        toast.success(message.reply || 'Recorded');
        emit('recorded');
    } catch (e) {
        toast.error(errorMessage(e, 'Could not record that. Try again.'));
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <section
        ref="root"
        aria-labelledby="hero-heading"
        class="flex flex-col gap-6 rounded-lg bg-chrome p-6 text-chrome-fg sm:p-8"
    >
        <div class="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex min-w-0 flex-col gap-2">
                <p class="text-label text-chrome-fg-muted">{{ dateLabel }}</p>
                <h1 id="hero-heading" class="font-display text-display-sm font-semibold sm:text-display-md">
                    {{ greeting }}
                </h1>
                <p v-if="day" class="text-label text-chrome-fg-muted">
                    {{
                        day.total ? dayProgressLabel(day) : 'Nothing planned yet. Star a task or give it today’s date.'
                    }}
                </p>
            </div>

            <RouterLink
                :to="{ name: 'today' }"
                class="group relative inline-flex size-32 shrink-0 items-center justify-center self-start rounded-full focus-visible:outline-2 focus-visible:outline-focus-ring lg:self-auto"
                :aria-label="day ? `Today ${day.percent}% done. Open today’s plan.` : 'Open today’s plan'"
            >
                <svg viewBox="0 0 120 120" class="absolute inset-0 size-full -rotate-90" aria-hidden="true">
                    <circle cx="60" cy="60" r="52" fill="none" stroke-width="10" class="stroke-chrome-border" />
                    <circle
                        cx="60"
                        cy="60"
                        r="52"
                        fill="none"
                        stroke-width="10"
                        stroke-linecap="round"
                        class="stroke-highlight transition-all duration-(--duration-slow) ease-(--ease-out)"
                        :stroke-dasharray="dash"
                    />
                </svg>
                <span
                    class="flex flex-col items-center transition-transform duration-(--duration-fast) group-hover:scale-105"
                >
                    <span class="font-display text-title font-semibold tabular">{{ percent }}%</span>
                    <span class="text-caption text-chrome-fg-muted">today</span>
                </span>
            </RouterLink>
        </div>

        <ul v-if="tiles.length" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <li v-for="tile in tiles" :key="tile.label">
                <RouterLink
                    :to="tile.to"
                    class="flex h-full flex-col gap-1 rounded-md border border-chrome-border p-4 transition-colors duration-(--duration-fast) hover:bg-chrome-hover focus-visible:outline-2 focus-visible:outline-focus-ring"
                >
                    <span class="flex items-center gap-2 text-caption text-chrome-fg-muted"
                        ><Icon :name="tile.icon" size="sm" />{{ tile.label }}</span
                    >
                    <span class="font-display text-heading font-semibold tabular">{{ tile.value }}</span>
                    <span class="truncate text-caption text-chrome-fg-muted">{{ tile.hint }}</span>
                </RouterLink>
            </li>
        </ul>
        <ul
            v-else-if="!error"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
            aria-busy="true"
            aria-label="Loading today"
        >
            <li v-for="n in 4" :key="n"><Skeleton class="h-24" /></li>
        </ul>
        <Alert v-else tone="danger">
            {{ error }}
            <Button variant="ghost" size="sm" icon-start="retry" @click="retry">Retry</Button>
        </Alert>

        <div
            v-if="data?.review?.due && !data.review.done"
            class="flex flex-col gap-3 rounded-md bg-highlight p-4 text-highlight-ink sm:flex-row sm:items-center sm:justify-between"
        >
            <span class="flex items-center gap-2 text-label font-semibold"
                ><Icon name="calendar-range" size="sm" />Time for your weekly review</span
            >
            <Button :to="{ name: 'review' }" variant="outline" size="sm" icon-end="arrow-right">Start review</Button>
        </div>

        <form class="flex flex-col gap-3 sm:flex-row" @submit.prevent="record">
            <label for="hero-capture" class="sr-only">Tell LovinceTracker what you did</label>
            <input
                id="hero-capture"
                v-model="capture"
                type="text"
                maxlength="1000"
                autocomplete="off"
                placeholder="What did you just do? “Finished the SCL admin, 2 hours”"
                class="h-(--control-lg) min-w-0 flex-1 rounded-md border border-chrome-border bg-chrome-hover px-4 text-body text-chrome-fg placeholder:text-chrome-fg-muted focus-visible:outline-2 focus-visible:outline-focus-ring"
            />
            <div class="flex gap-3">
                <Button type="submit" size="lg" icon-start="send" :loading="sending" :disabled="!capture.trim()"
                    >Record</Button
                >
                <Button type="button" size="lg" variant="outline" icon-start="add" @click="emit('add')">Task</Button>
                <IconButton
                    icon="monitor"
                    size="lg"
                    variant="outline"
                    label="Zen clock"
                    :to="{ name: 'focus', query: { zen: '1' } }"
                />
            </div>
        </form>
    </section>
</template>
