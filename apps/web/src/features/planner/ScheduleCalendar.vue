<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import type { GoalTone, Schedule, TimeBlock } from '@focus/types';
import { shiftDate } from '@/lib/calendar';
import { formatDate, formatMinutes, todayIso } from '@/lib/dates';
import { toneBorder, toneDot } from '@/lib/tones';
import { blockEntries, calendarDays, routineEntries, weekOf, type CalendarColour, type PlacedEntry } from './calendar';
import { isoWeekday, weekdays } from './schedules';
import { clockTime, visibleRange } from './timeline';

/** The weekly routines as a week calendar, or the blocks actually planned in a given week. */
const props = defineProps<{ schedules: Schedule[] }>();
const emit = defineEmits<{ edit: [schedule: Schedule] }>();

type Mode = 'routines' | 'planned';

const settings = useSettingsStore();
const types = useTaskTypesStore();
const goals = useGoalsStore();
const uid = useId();
const mode = ref<Mode>('routines');
const anchor = ref(todayIso());
const today = ref(todayIso());
const selected = ref(String(isoWeekday(today.value)));
const blocks = ref<TimeBlock[]>([]);
const loading = ref(false);
const error = ref('');
const now = ref(new Date());
let clock: number | undefined;

const modes: { value: Mode; label: string; icon: 'calendar-clock' | 'calendar-check' }[] = [
    { value: 'routines', label: 'Routines', icon: 'calendar-clock' },
    { value: 'planned', label: 'Planned', icon: 'calendar-check' },
];

const colour = computed(() => settings.values.schedules.calendar_colour as CalendarColour);
const week = computed(() => weekOf(anchor.value));
const thisWeek = computed(() => week.value.includes(today.value));
const days = computed(() =>
    calendarDays(week.value, props.schedules, (date, schedule) =>
        mode.value === 'planned'
            ? blockEntries(
                  blocks.value.filter((block) => block.date === date),
                  colour.value,
                  types.types,
                  goals.goals,
              )
            : routineEntries(schedule, colour.value, types.types, goals.goals),
    ),
);
const range = computed(() =>
    visibleRange(
        Number(settings.values.schedules.calendar_start),
        Number(settings.values.schedules.calendar_end),
        days.value.flatMap((day) => day.entries),
    ),
);
const span = computed(() => Math.max(60, range.value.end - range.value.start));
const hours = computed(() => Array.from({ length: span.value / 60 }, (_, index) => range.value.start + index * 60));
const percent = (minute: number) => `${((minute - range.value.start) / span.value) * 100}%`;
const nowMinute = computed(() => now.value.getHours() * 60 + now.value.getMinutes());
const showNow = computed(() => nowMinute.value >= range.value.start && nowMinute.value < range.value.end);

const dayOptions = computed(() =>
    days.value.map((day) => ({ value: String(day.weekday), label: weekdays[day.weekday - 1]!.slice(0, 3) })),
);
const weekLabel = computed(() => {
    const first = week.value[0]!;
    const last = week.value[6]!;
    return `${formatDate(first)} – ${formatDate(last, { day: 'numeric', month: 'short', year: 'numeric' })}`;
});

const isToday = (date: string, weekday: number) =>
    mode.value === 'planned' ? date === today.value : weekday === isoWeekday(today.value);
const total = (entries: PlacedEntry[]) => formatMinutes(entries.reduce((sum, entry) => sum + entry.minutes, 0));

const legend = computed(() => {
    const used = new Set<GoalTone | null>(days.value.flatMap((day) => day.entries.map((entry) => entry.tone)));
    const named = (tone: GoalTone) =>
        colour.value === 'goal'
            ? goals.goals.filter((goal) => goal.tone === tone).map((goal) => goal.title)
            : types.types.filter((type) => type.tone === tone).map((type) => type.name);
    const tones = (Object.keys(toneDot) as GoalTone[])
        .filter((tone) => used.has(tone))
        .map((tone) => ({ key: tone, dot: toneDot[tone], label: named(tone).join(' · ') }));
    return used.has(null)
        ? [...tones, { key: 'none', dot: 'bg-border-control', label: colour.value === 'goal' ? 'No goal' : 'No type' }]
        : tones;
});

function describe(entry: PlacedEntry): string {
    const parts = [entry.title, `${clockTime(entry.start_minute)}–${clockTime(entry.start_minute + entry.minutes)}`];
    if (entry.status === 'done') parts.push('done');
    if (entry.status === 'short') parts.push('short version done');
    if (entry.status === 'skipped') parts.push('skipped');
    if (entry.fallback) parts.push(`short version: ${entry.fallback}`);
    if (entry.alternatives.length) parts.push(`rotates: ${entry.alternatives.join(', ')}`);
    return parts.join(' · ');
}

async function loadBlocks(): Promise<void> {
    if (mode.value !== 'planned') return;
    loading.value = true;
    error.value = '';
    try {
        blocks.value = await api.timeBlocks.range(week.value[0]!, week.value[6]!);
    } catch (e) {
        error.value = errorMessage(e, 'Could not load the planned week.');
    } finally {
        loading.value = false;
    }
}

watch([mode, () => week.value[0]], loadBlocks);
onMounted(() => {
    void types.load().catch(() => undefined);
    void goals.load().catch(() => undefined);
    clock = window.setInterval(() => {
        now.value = new Date();
        today.value = todayIso(now.value);
    }, 60_000);
});
onBeforeUnmount(() => window.clearInterval(clock));
</script>

<template>
    <Card as="section" :aria-labelledby="`${uid}-title`">
        <CardHeader
            title="Week at a glance"
            :title-id="`${uid}-title`"
            icon="calendar-range"
            :subtitle="mode === 'planned' ? weekLabel : 'Which routine runs on which day'"
        >
            <SegmentedControl v-model="mode" label="Show" size="sm" :options="modes" />
        </CardHeader>

        <div class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div v-if="mode === 'planned'" class="flex items-center gap-1">
                    <IconButton
                        icon="chevron-left"
                        label="Previous week"
                        variant="ghost"
                        size="sm"
                        @click="anchor = shiftDate(anchor, -7)"
                    />
                    <IconButton
                        icon="chevron-right"
                        label="Next week"
                        variant="ghost"
                        size="sm"
                        @click="anchor = shiftDate(anchor, 7)"
                    />
                    <Button v-if="!thisWeek" variant="ghost" size="sm" @click="anchor = today">This week</Button>
                </div>
                <ul v-if="legend.length" class="flex flex-wrap items-center gap-x-4 gap-y-1" aria-label="Colours">
                    <li v-for="item in legend" :key="item.key" class="flex items-center gap-2 text-caption">
                        <span :class="['size-2 shrink-0 rounded-full', item.dot]" aria-hidden="true" />
                        <span class="text-fg-muted">{{ item.label }}</span>
                    </li>
                </ul>
            </div>

            <ChipGroup v-model="selected" class="md:hidden" label="Day" :options="dayOptions" />

            <ErrorState v-if="error" :message="error" @retry="loadBlocks" />
            <div v-else class="flex flex-col" :aria-busy="loading">
                <div class="sticky top-16 z-10 flex gap-2 border-b border-border bg-surface pb-2" role="presentation">
                    <span class="w-12 shrink-0" aria-hidden="true" />
                    <div class="grid min-w-0 flex-1 grid-cols-1 gap-1 md:grid-cols-7">
                        <component
                            :is="day.schedule ? 'button' : 'div'"
                            v-for="day in days"
                            :key="day.date"
                            :type="day.schedule ? 'button' : undefined"
                            :class="[
                                String(day.weekday) === selected ? 'flex' : 'hidden md:flex',
                                'min-w-0 flex-col rounded-sm px-2 py-1 text-left',
                                day.schedule &&
                                    'cursor-pointer transition-colors hover:bg-surface-raised focus-visible:outline-2 focus-visible:outline-focus-ring',
                            ]"
                            :aria-label="day.schedule ? `Edit ${day.schedule.name}` : undefined"
                            @click="day.schedule && emit('edit', day.schedule)"
                        >
                            <span
                                :class="[
                                    'flex items-baseline gap-2 text-label font-semibold',
                                    isToday(day.date, day.weekday) && 'text-highlight-fg',
                                ]"
                            >
                                {{ weekdays[day.weekday - 1]!.slice(0, 3) }}
                                <span v-if="mode === 'planned'" class="text-caption font-normal tabular">{{
                                    formatDate(day.date, { day: 'numeric' })
                                }}</span>
                            </span>
                            <span class="truncate text-caption text-fg" :title="day.schedule?.name">{{
                                day.schedule?.name ?? 'No routine'
                            }}</span>
                            <span class="truncate text-caption text-fg-muted tabular">
                                <template v-if="day.entries.length"
                                    >{{ day.entries.length }} · {{ total(day.entries) }}</template
                                >
                                <template v-else>{{ mode === 'planned' ? 'Nothing planned' : 'Empty' }}</template>
                            </span>
                        </component>
                    </div>
                </div>

                <div class="flex gap-2 pt-2">
                    <ol aria-hidden="true" class="flex w-12 shrink-0 flex-col">
                        <li
                            v-for="hour in hours"
                            :key="hour"
                            class="h-16 -translate-y-2 text-caption text-fg-muted tabular"
                        >
                            {{ clockTime(hour) }}
                        </li>
                    </ol>
                    <div class="grid min-w-0 flex-1 grid-cols-1 gap-1 md:grid-cols-7">
                        <div
                            v-for="day in days"
                            :key="day.date"
                            :class="[
                                String(day.weekday) === selected ? 'block' : 'hidden md:block',
                                'relative min-w-0',
                                isToday(day.date, day.weekday) && 'rounded-sm bg-surface-raised',
                            ]"
                        >
                            <div
                                v-for="hour in hours"
                                :key="hour"
                                aria-hidden="true"
                                class="h-16 border-t border-border"
                            />
                            <ol :aria-label="`${weekdays[day.weekday - 1]}, ${day.schedule?.name ?? 'no routine'}`">
                                <li
                                    v-for="entry in day.entries"
                                    :key="entry.key"
                                    class="absolute p-px"
                                    :style="{
                                        top: percent(entry.start_minute),
                                        height: `${(entry.minutes / span) * 100}%`,
                                        left: `${(entry.lane / entry.lanes) * 100}%`,
                                        width: `${100 / entry.lanes}%`,
                                    }"
                                    :title="describe(entry)"
                                >
                                    <span class="sr-only">{{ describe(entry) }}</span>
                                    <span
                                        aria-hidden="true"
                                        :class="[
                                            'flex h-full min-w-0 overflow-clip rounded-sm border-l-4 bg-surface-overlay pl-1 ring-1 ring-border',
                                            entry.tone ? toneBorder[entry.tone] : 'border-border-control',
                                            entry.minutes < 30 ? 'items-center gap-1' : 'flex-col',
                                            entry.status !== 'open' && 'opacity-60',
                                        ]"
                                    >
                                        <span
                                            :class="[
                                                'truncate text-caption font-semibold',
                                                entry.status === 'skipped' && 'text-fg-muted line-through',
                                            ]"
                                        >
                                            <Icon
                                                v-if="entry.status === 'done' || entry.status === 'short'"
                                                name="check"
                                                size="sm"
                                                class="inline align-text-bottom"
                                            />
                                            {{ entry.title }}
                                        </span>
                                        <span
                                            v-if="entry.minutes >= 30"
                                            class="truncate text-caption text-fg-muted tabular"
                                            >{{ clockTime(entry.start_minute) }}–{{
                                                clockTime(entry.start_minute + entry.minutes)
                                            }}</span
                                        >
                                        <span
                                            v-if="entry.fallback && entry.minutes >= 60"
                                            class="truncate text-caption text-fg-muted"
                                            >{{ entry.status === 'short' ? 'Did' : 'If late' }}:
                                            {{ entry.fallback }}</span
                                        >
                                        <span
                                            v-if="entry.alternatives.length && entry.minutes >= 60"
                                            class="flex items-center gap-1 truncate text-caption text-fg-muted"
                                            ><Icon name="shuffle" size="sm" />{{
                                                entry.alternatives.length
                                            }}
                                            options</span
                                        >
                                    </span>
                                </li>
                            </ol>
                            <div
                                v-if="showNow && isToday(day.date, day.weekday)"
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-x-0 border-t-2 border-highlight"
                                :style="{ top: percent(nowMinute) }"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Card>
</template>
