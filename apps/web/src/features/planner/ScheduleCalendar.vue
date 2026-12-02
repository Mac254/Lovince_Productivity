<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import type { Schedule, TimeBlock } from '@focus/types';
import JournalCalendar from '@/features/journal/JournalCalendar.vue';
import { addMonths, monthGrid, monthOf, shiftDate } from '@/lib/calendar';
import { formatDate, formatMinutes, todayIso } from '@/lib/dates';
import { toneDot, toneSubtle } from '@/lib/tones';
import {
    blockEntries,
    breakdownOf,
    calendarDays,
    routineEntries,
    weekOf,
    type CalendarColour,
    type PlacedEntry,
} from './calendar';
import { isoWeekday, weekdays } from './schedules';
import { visibleRange } from './timeline';

/** The weekly routines, or what was actually planned in a week, as a day or week calendar. */
const props = defineProps<{ schedules: Schedule[] }>();
const emit = defineEmits<{ edit: [schedule: Schedule]; create: [] }>();

type Mode = 'routines' | 'planned';
type Span = 'day' | 'week';

const settings = useSettingsStore();
const types = useTaskTypesStore();
const goals = useGoalsStore();
const uid = useId();
const mode = ref<Mode>('routines');
const span = ref<Span>('week');
const today = ref(todayIso());
const anchor = ref(today.value);
const month = ref(monthOf(anchor.value));
const group = ref('all');
const blocks = ref<TimeBlock[]>([]);
const monthBlocks = ref<TimeBlock[]>([]);
const loading = ref(false);
const error = ref('');
const now = ref(new Date());
const scroller = ref<HTMLElement | null>(null);
let clock: number | undefined;

const modes = [
    { value: 'routines' as const, label: 'Routines', icon: 'calendar-clock' as const },
    { value: 'planned' as const, label: 'Planned', icon: 'calendar-check' as const },
];
const spans = [
    { value: 'day' as const, label: 'Day' },
    { value: 'week' as const, label: 'Week' },
];

const colour = computed(() => settings.values.schedules.calendar_colour as CalendarColour);
const twelveHour = computed(() => settings.values.clock.time_format === '12h');
const week = computed(() => weekOf(anchor.value));
const selected = computed(() => isoWeekday(anchor.value));
const zone = new Intl.DateTimeFormat(undefined, { timeZoneName: 'short' })
    .formatToParts(new Date())
    .find((part) => part.type === 'timeZoneName')?.value;

const allDays = computed(() =>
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
const shownDays = computed(() =>
    span.value === 'day' ? allDays.value.filter((day) => day.weekday === selected.value) : allDays.value,
);
const shownEntries = computed(() => shownDays.value.flatMap((day) => day.entries));
const breakdown = computed(() => breakdownOf(shownEntries.value));
const groups = computed(() => [
    { value: 'all', label: 'All' },
    ...breakdown.value.map((item) => ({ value: item.group, label: item.label })),
]);
watch(groups, (options) => {
    if (!options.some((option) => option.value === group.value)) group.value = 'all';
});
const visible = (entry: PlacedEntry) => group.value === 'all' || entry.group === group.value;

const range = computed(() =>
    visibleRange(
        Number(settings.values.schedules.calendar_start),
        Number(settings.values.schedules.calendar_end),
        allDays.value.flatMap((day) => day.entries),
    ),
);
const length = computed(() => Math.max(60, range.value.end - range.value.start));
const hours = computed(() => Array.from({ length: length.value / 60 }, (_, index) => range.value.start + index * 60));
const percent = (minute: number) => `${((minute - range.value.start) / length.value) * 100}%`;
const nowMinute = computed(() => now.value.getHours() * 60 + now.value.getMinutes());
const nowShown = computed(
    () =>
        nowMinute.value >= range.value.start &&
        nowMinute.value < range.value.end &&
        shownDays.value.some((day) => isToday(day.date, day.weekday)),
);

const todayColumn = computed(() => allDays.value.find((day) => isToday(day.date, day.weekday)));
const upcoming = computed(() =>
    (todayColumn.value?.entries ?? [])
        .filter((entry) => entry.start_minute + entry.minutes > nowMinute.value && entry.status === 'open')
        .sort((a, b) => a.start_minute - b.start_minute)
        .slice(0, 4),
);

const dayOptions = computed(() =>
    week.value.map((date) => ({ value: date, label: weekdays[isoWeekday(date) - 1]!.slice(0, 3) })),
);
const dateLabel = computed(() => {
    if (mode.value === 'routines') return span.value === 'day' ? `${weekdays[selected.value - 1]}s` : 'Every week';
    if (span.value === 'day') return formatDate(anchor.value, { weekday: 'short', day: 'numeric', month: 'long' });
    return `${formatDate(week.value[0]!)} – ${formatDate(week.value[6]!, { day: 'numeric', month: 'short', year: 'numeric' })}`;
});
const onToday = computed(() =>
    span.value === 'day' ? anchor.value === today.value : week.value.includes(today.value),
);
const previews = computed(() =>
    mode.value === 'planned' ? Object.fromEntries(monthBlocks.value.map((block) => [block.date, 'planned'])) : {},
);

function isToday(date: string, weekday: number): boolean {
    return mode.value === 'planned' ? date === today.value : weekday === isoWeekday(today.value);
}

function clockLabel(minute: number): string {
    const value = ((minute % 1440) + 1440) % 1440;
    const hour = Math.floor(value / 60);
    const minutes = String(value % 60).padStart(2, '0');
    if (!twelveHour.value) return `${String(hour).padStart(2, '0')}:${minutes}`;
    return `${hour % 12 || 12}:${minutes} ${hour < 12 ? 'AM' : 'PM'}`;
}

const timeRange = (entry: PlacedEntry) =>
    `${clockLabel(entry.start_minute)} – ${clockLabel(entry.start_minute + entry.minutes)}`;
const total = (entries: PlacedEntry[]) => formatMinutes(entries.reduce((sum, entry) => sum + entry.minutes, 0));
const fill = (entry: { tone: PlacedEntry['tone'] }) => (entry.tone ? toneDot[entry.tone] : 'bg-border-control');

/** How much fits in a block: one tight line, one line, title over time, or everything. */
function sizeOf(entry: PlacedEntry): 'xs' | 'sm' | 'md' | 'lg' {
    if (entry.minutes < 30) return 'xs';
    if (entry.minutes < 45) return 'sm';
    return entry.minutes < 75 ? 'md' : 'lg';
}

function describe(entry: PlacedEntry): string {
    const parts = [entry.title, timeRange(entry), entry.groupLabel];
    if (entry.status === 'done') parts.push('done');
    if (entry.status === 'short') parts.push('short version done');
    if (entry.status === 'skipped') parts.push('skipped');
    if (entry.fallback) parts.push(`short version: ${entry.fallback}`);
    if (entry.alternatives.length) parts.push(`rotates: ${entry.alternatives.join(', ')}`);
    return parts.join(' · ');
}

function step(direction: number): void {
    anchor.value = shiftDate(anchor.value, direction * (span.value === 'day' ? 1 : 7));
}

function pick(date: string): void {
    anchor.value = date;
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

async function loadMonth(): Promise<void> {
    if (mode.value !== 'planned') return;
    const days = monthGrid(month.value).flat();
    try {
        monthBlocks.value = await api.timeBlocks.range(days[0]!.date, days.at(-1)!.date);
    } catch {
        monthBlocks.value = [];
    }
}

function scrollToStart(): void {
    const box = scroller.value;
    if (!box) return;
    const first = Math.min(...shownEntries.value.map((entry) => entry.start_minute), range.value.end);
    const target = nowShown.value ? nowMinute.value - 60 : first - 30;
    box.scrollTop = Math.max(0, ((target - range.value.start) / length.value) * box.scrollHeight);
}

watch(anchor, (date) => (month.value = monthOf(date)));
watch([mode, () => week.value[0]], loadBlocks);
watch([mode, month], loadMonth);
onMounted(() => {
    void types.load().catch(() => undefined);
    void goals.load().catch(() => undefined);
    void nextTick(scrollToStart);
    clock = window.setInterval(() => {
        now.value = new Date();
        today.value = todayIso(now.value);
    }, 60_000);
});
onBeforeUnmount(() => window.clearInterval(clock));
</script>

<template>
    <Card as="section" padding="none" :aria-labelledby="`${uid}-title`" class="lg:flex-row">
        <aside
            class="order-last flex flex-col gap-6 border-t border-border p-4 sm:p-6 lg:order-first lg:w-72 lg:shrink-0 lg:border-t-0 lg:border-r"
            aria-label="Calendar overview"
        >
            <section class="flex flex-col gap-3" :aria-labelledby="`${uid}-month`">
                <div class="flex items-center justify-between gap-2">
                    <h3 :id="`${uid}-month`" class="text-label font-semibold">
                        {{ formatDate(`${month}-01`, { month: 'long', year: 'numeric' }) }}
                    </h3>
                    <div class="flex items-center">
                        <IconButton
                            icon="chevron-left"
                            label="Previous month"
                            variant="ghost"
                            size="sm"
                            @click="month = addMonths(month, -1)"
                        />
                        <IconButton
                            icon="chevron-right"
                            label="Next month"
                            variant="ghost"
                            size="sm"
                            @click="month = addMonths(month, 1)"
                        />
                    </div>
                </div>
                <JournalCalendar
                    :month="month"
                    :selected="anchor"
                    :previews="previews"
                    compact
                    future
                    @select="pick"
                    @update:month="month = $event"
                />
            </section>

            <section class="flex flex-col gap-3 border-t border-border pt-6" :aria-labelledby="`${uid}-split`">
                <h3 :id="`${uid}-split`" class="text-label font-semibold">Time breakdown</h3>
                <p v-if="!breakdown.length" class="text-caption text-fg-muted">Nothing in this view yet.</p>
                <ul v-else class="flex flex-col gap-2">
                    <li v-for="item in breakdown" :key="item.group" class="flex items-center gap-3 text-caption">
                        <span :class="['size-2 shrink-0 rounded-full', fill(item)]" aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate text-fg">{{ item.label }}</span>
                        <span class="h-1 w-16 shrink-0 overflow-hidden rounded-full bg-border" aria-hidden="true">
                            <span
                                :class="['block h-full rounded-full', fill(item)]"
                                :style="{ width: `${item.percent}%` }"
                            />
                        </span>
                        <span class="shrink-0 text-right whitespace-nowrap text-fg-muted tabular">{{
                            formatMinutes(item.minutes)
                        }}</span>
                    </li>
                </ul>
            </section>

            <section class="flex flex-col gap-3 border-t border-border pt-6" :aria-labelledby="`${uid}-next`">
                <h3 :id="`${uid}-next`" class="text-label font-semibold">Up next today</h3>
                <p v-if="!upcoming.length" class="text-caption text-fg-muted">
                    {{ todayColumn ? 'Nothing else left today.' : 'Today isn’t in this week.' }}
                </p>
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="entry in upcoming"
                        :key="entry.key"
                        :class="[
                            'flex overflow-clip rounded-md',
                            entry.tone ? toneSubtle[entry.tone] : 'bg-surface-raised ring-1 ring-border ring-inset',
                        ]"
                    >
                        <span :class="['w-1 shrink-0', fill(entry)]" aria-hidden="true" />
                        <span class="flex min-w-0 flex-col gap-1 px-3 py-2">
                            <span class="truncate text-label font-semibold">{{ entry.title }}</span>
                            <span class="text-caption text-fg-muted tabular">{{ timeRange(entry) }}</span>
                        </span>
                    </li>
                </ul>
            </section>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col gap-4 p-4 sm:p-6">
            <h2 :id="`${uid}-title`" class="sr-only">Schedule calendar</h2>
            <div class="flex flex-wrap items-center gap-3">
                <SegmentedControl v-model="mode" label="Show" size="sm" :options="modes" />
                <div class="hidden md:block">
                    <SegmentedControl v-model="span" label="Span" size="sm" :options="spans" />
                </div>
                <div class="flex flex-wrap items-center gap-2 sm:ml-auto">
                    <div
                        class="flex items-center gap-1 rounded-full bg-surface-raised p-1 ring-1 ring-border"
                        role="group"
                        aria-label="Dates"
                    >
                        <IconButton
                            v-if="mode === 'planned' || span === 'day'"
                            icon="chevron-left"
                            :label="span === 'day' ? 'Previous day' : 'Previous week'"
                            variant="ghost"
                            size="sm"
                            @click="step(-1)"
                        />
                        <span class="px-2 text-label font-semibold tabular" aria-live="polite">{{ dateLabel }}</span>
                        <IconButton
                            v-if="mode === 'planned' || span === 'day'"
                            icon="chevron-right"
                            :label="span === 'day' ? 'Next day' : 'Next week'"
                            variant="ghost"
                            size="sm"
                            @click="step(1)"
                        />
                    </div>
                    <Button v-if="!onToday" variant="ghost" size="sm" @click="anchor = today">Today</Button>
                    <Button size="sm" icon-start="add" @click="emit('create')">New schedule</Button>
                </div>
            </div>

            <ChipGroup v-if="groups.length > 2" v-model="group" label="Filter by type" :options="groups" />
            <ChipGroup
                class="md:hidden"
                :model-value="anchor"
                label="Day"
                :options="dayOptions"
                @update:model-value="pick"
            />

            <ErrorState v-if="error" :message="error" @retry="loadBlocks" />
            <div
                v-else
                ref="scroller"
                class="max-h-screen overflow-y-auto rounded-lg ring-1 ring-border"
                :aria-busy="loading"
            >
                <div class="sticky top-0 z-10 flex border-b border-border bg-surface">
                    <span
                        class="flex w-20 shrink-0 items-center justify-center text-caption text-fg-muted"
                        :title="zone ? `Times in ${zone}` : undefined"
                        >{{ zone }}</span
                    >
                    <div :class="['grid min-w-0 flex-1 grid-cols-1', span === 'week' && 'md:grid-cols-7']">
                        <component
                            :is="day.schedule ? 'button' : 'div'"
                            v-for="day in shownDays"
                            :key="day.date"
                            :type="day.schedule ? 'button' : undefined"
                            :class="[
                                day.weekday === selected || span === 'day' ? 'flex' : 'hidden md:flex',
                                'min-w-0 flex-col items-center gap-1 border-l border-border px-2 py-3 text-center',
                                day.schedule &&
                                    'cursor-pointer transition-colors hover:bg-surface-raised focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus-ring',
                            ]"
                            :aria-label="
                                day.schedule ? `${weekdays[day.weekday - 1]}: edit ${day.schedule.name}` : undefined
                            "
                            @click="day.schedule && emit('edit', day.schedule)"
                        >
                            <span
                                :class="[
                                    'text-caption font-semibold tracking-wide uppercase',
                                    isToday(day.date, day.weekday) ? 'text-highlight-fg' : 'text-fg-muted',
                                ]"
                            >
                                {{ weekdays[day.weekday - 1]!.slice(0, 3) }}
                                <span v-if="mode === 'planned'" class="tabular">{{
                                    formatDate(day.date, { day: 'numeric' })
                                }}</span>
                            </span>
                            <span class="max-w-full truncate text-label font-semibold" :title="day.schedule?.name">{{
                                day.schedule?.name ?? 'No routine'
                            }}</span>
                            <span class="text-caption text-fg-muted tabular">
                                <template v-if="day.entries.length"
                                    >{{ day.entries.length }} · {{ total(day.entries) }}</template
                                >
                                <template v-else>{{ mode === 'planned' ? 'Nothing planned' : 'Empty' }}</template>
                            </span>
                        </component>
                    </div>
                </div>

                <div class="relative flex">
                    <ol aria-hidden="true" class="flex w-20 shrink-0 flex-col">
                        <li v-for="hour in hours" :key="hour" class="h-20 pr-2 text-right whitespace-nowrap">
                            <span
                                v-if="hour !== range.start"
                                class="relative -top-2 text-caption text-fg-muted tabular"
                                >{{ clockLabel(hour) }}</span
                            >
                        </li>
                    </ol>
                    <div :class="['grid min-w-0 flex-1 grid-cols-1', span === 'week' && 'md:grid-cols-7']">
                        <div
                            v-for="day in shownDays"
                            :key="day.date"
                            :class="[
                                day.weekday === selected || span === 'day' ? 'block' : 'hidden md:block',
                                'relative min-w-0 border-l border-border',
                                isToday(day.date, day.weekday) && span === 'week' && 'bg-surface-raised',
                            ]"
                        >
                            <div
                                v-for="hour in hours"
                                :key="hour"
                                aria-hidden="true"
                                class="h-20 border-t border-border first:border-t-0"
                            />
                            <ol :aria-label="`${weekdays[day.weekday - 1]}, ${day.schedule?.name ?? 'no routine'}`">
                                <li
                                    v-for="entry in day.entries.filter(visible)"
                                    :key="entry.key"
                                    :class="['absolute', sizeOf(entry) === 'xs' ? 'px-1 py-px' : 'p-1']"
                                    :style="{
                                        top: percent(entry.start_minute),
                                        height: `${(entry.minutes / length) * 100}%`,
                                        left: `${(entry.lane / entry.lanes) * 100}%`,
                                        width: `${100 / entry.lanes}%`,
                                    }"
                                    :title="describe(entry)"
                                >
                                    <span class="sr-only">{{ describe(entry) }}</span>
                                    <span
                                        aria-hidden="true"
                                        :class="[
                                            'flex h-full min-w-0 overflow-clip rounded-md',
                                            entry.tone
                                                ? toneSubtle[entry.tone]
                                                : 'bg-surface-overlay ring-1 ring-border ring-inset',
                                            entry.status !== 'open' && 'opacity-60',
                                        ]"
                                    >
                                        <span :class="['w-1 shrink-0', fill(entry)]" />
                                        <span
                                            :class="[
                                                'flex min-w-0 flex-1',
                                                {
                                                    xs: 'items-center gap-2 px-2',
                                                    sm: 'items-center gap-2 px-2',
                                                    md: 'flex-col justify-center px-2 py-1',
                                                    lg: 'flex-col gap-1 px-3 py-2',
                                                }[sizeOf(entry)],
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'truncate font-semibold',
                                                    sizeOf(entry) === 'xs' ? 'text-caption' : 'text-label',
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
                                            <span class="shrink-0 truncate text-caption text-fg-muted tabular">{{
                                                sizeOf(entry) === 'xs' || sizeOf(entry) === 'sm'
                                                    ? clockLabel(entry.start_minute)
                                                    : timeRange(entry)
                                            }}</span>
                                            <template v-if="sizeOf(entry) === 'lg'">
                                                <span v-if="entry.fallback" class="truncate text-caption text-fg-muted"
                                                    >{{ entry.status === 'short' ? 'Did' : 'If late' }}:
                                                    {{ entry.fallback }}</span
                                                >
                                                <span
                                                    v-if="entry.alternatives.length"
                                                    class="flex items-center gap-1 truncate text-caption text-fg-muted"
                                                    ><Icon name="shuffle" size="sm" />{{
                                                        entry.alternatives.length
                                                    }}
                                                    options</span
                                                >
                                            </template>
                                        </span>
                                    </span>
                                </li>
                            </ol>
                        </div>
                    </div>
                    <div
                        v-if="nowShown"
                        aria-hidden="true"
                        class="pointer-events-none absolute inset-x-0 flex -translate-y-1/2 items-center"
                        :style="{ top: percent(nowMinute) }"
                    >
                        <span
                            class="w-20 shrink-0 bg-surface pr-2 text-right text-caption font-semibold whitespace-nowrap text-highlight-fg tabular"
                            >{{ clockLabel(nowMinute) }}</span
                        >
                        <span class="flex-1 border-t-2 border-dashed border-highlight" />
                    </div>
                </div>
            </div>
        </div>
    </Card>
</template>
