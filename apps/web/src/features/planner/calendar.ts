import type { Goal, GoalTone, Schedule, TaskType, TimeBlock } from '@focus/types';
import { shiftDate } from '@/lib/calendar';
import { isoWeekday, scheduleFor } from './schedules';

export type CalendarColour = 'type' | 'goal';

export interface CalendarEntry {
    key: string;
    title: string;
    start_minute: number;
    minutes: number;
    tone: GoalTone | null;
    group: string;
    groupLabel: string;
    fallback: string | null;
    alternatives: string[];
    status: 'open' | 'done' | 'short' | 'skipped';
}

export interface PlacedEntry extends CalendarEntry {
    lane: number;
    lanes: number;
}

export interface CalendarColumn {
    date: string;
    weekday: number;
    schedule: Schedule | undefined;
    entries: PlacedEntry[];
}

export function weekOf(date: string): string[] {
    const monday = shiftDate(date, 1 - isoWeekday(date));
    return Array.from({ length: 7 }, (_, index) => shiftDate(monday, index));
}

/** Overlapping entries share the column side by side; each cluster of overlaps splits it evenly. */
export function placeEntries(entries: CalendarEntry[]): PlacedEntry[] {
    const sorted = [...entries].sort((a, b) => a.start_minute - b.start_minute || b.minutes - a.minutes);
    const placed: PlacedEntry[] = [];
    let cluster: PlacedEntry[] = [];
    let clusterEnd = -1;
    const close = () => cluster.forEach((entry) => (entry.lanes = Math.max(...cluster.map((e) => e.lane)) + 1));
    for (const entry of sorted) {
        if (entry.start_minute >= clusterEnd) {
            close();
            cluster = [];
        }
        const ends = new Map<number, number>();
        for (const other of cluster)
            ends.set(other.lane, Math.max(ends.get(other.lane) ?? 0, other.start_minute + other.minutes));
        let lane = 0;
        while ((ends.get(lane) ?? -1) > entry.start_minute) lane++;
        const item = { ...entry, lane, lanes: 1 };
        cluster.push(item);
        placed.push(item);
        clusterEnd = Math.max(clusterEnd, entry.start_minute + entry.minutes);
    }
    close();
    return placed;
}

interface Grouping {
    tone: GoalTone | null;
    group: string;
    groupLabel: string;
}

function groupOf(
    ids: { task_type_id: number | null; goal_id: number | null },
    colour: CalendarColour,
    types: TaskType[],
    goals: Goal[],
): Grouping {
    if (colour === 'goal') {
        const goal = goals.find((candidate) => candidate.id === ids.goal_id);
        return goal
            ? { tone: goal.tone, group: `goal-${goal.id}`, groupLabel: goal.title }
            : { tone: null, group: 'none', groupLabel: 'No goal' };
    }
    const type = types.find((candidate) => candidate.id === ids.task_type_id);
    return type
        ? { tone: type.tone, group: `type-${type.id}`, groupLabel: type.name }
        : { tone: null, group: 'none', groupLabel: 'No type' };
}

export interface Breakdown {
    group: string;
    label: string;
    tone: GoalTone | null;
    minutes: number;
    percent: number;
}

/** Time per type or goal across the shown entries, largest first. */
export function breakdownOf(entries: CalendarEntry[]): Breakdown[] {
    const total = entries.reduce((sum, entry) => sum + entry.minutes, 0);
    const groups = new Map<string, Breakdown>();
    for (const entry of entries) {
        const group = groups.get(entry.group) ?? {
            group: entry.group,
            label: entry.groupLabel,
            tone: entry.tone,
            minutes: 0,
            percent: 0,
        };
        group.minutes += entry.minutes;
        groups.set(entry.group, group);
    }
    return [...groups.values()]
        .map((group) => ({ ...group, percent: total ? Math.round((group.minutes / total) * 100) : 0 }))
        .sort((a, b) => b.minutes - a.minutes);
}

export function routineEntries(
    schedule: Schedule | undefined,
    colour: CalendarColour,
    types: TaskType[],
    goals: Goal[],
): CalendarEntry[] {
    return (schedule?.items ?? []).map((item, index) => ({
        key: `item-${item.id ?? index}`,
        title: item.title,
        start_minute: item.start_minute,
        minutes: item.minutes,
        ...groupOf(item, colour, types, goals),
        fallback: item.fallback ?? null,
        alternatives: item.alternatives ?? [],
        status: 'open',
    }));
}

export function blockEntries(
    blocks: TimeBlock[],
    colour: CalendarColour,
    types: TaskType[],
    goals: Goal[],
): CalendarEntry[] {
    return blocks.map((block) => ({
        key: `block-${block.id}`,
        title: block.title ?? 'Untitled',
        start_minute: block.start_minute,
        minutes: block.minutes,
        ...groupOf(block.task ?? { task_type_id: null, goal_id: null }, colour, types, goals),
        fallback: block.task?.fallback ?? null,
        alternatives: [],
        status:
            block.task?.status === 'cancelled'
                ? 'skipped'
                : block.task?.status === 'completed'
                  ? block.task.fallback_done
                      ? 'short'
                      : 'done'
                  : 'open',
    }));
}

export function calendarDays(
    dates: string[],
    schedules: Schedule[],
    entriesFor: (date: string, schedule: Schedule | undefined) => CalendarEntry[],
): CalendarColumn[] {
    return dates.map((date) => {
        const schedule = scheduleFor(schedules, date);
        return { date, weekday: isoWeekday(date), schedule, entries: placeEntries(entriesFor(date, schedule)) };
    });
}
