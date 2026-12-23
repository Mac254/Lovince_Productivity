import type { TimeBlock } from '@focus/types';
import { parseDate, todayIso } from '@/lib/dates';

export const DAY_MINUTES = 1440;

export function clockTime(minute: number): string {
    const value = ((minute % DAY_MINUTES) + DAY_MINUTES) % DAY_MINUTES;
    return `${String(Math.floor(value / 60)).padStart(2, '0')}:${String(value % 60).padStart(2, '0')}`;
}

export function parseClockTime(text: string): number | null {
    const match = /^(\d{1,2}):(\d{2})$/.exec(text.trim());
    if (!match) return null;
    const hours = Number(match[1]);
    const minutes = Number(match[2]);
    return hours < 24 && minutes < 60 ? hours * 60 + minutes : null;
}

export function snap(minute: number, step: number): number {
    return Math.min(DAY_MINUTES - step, Math.max(0, Math.floor(minute / step) * step));
}

export function visibleRange(
    dayStart: number,
    dayEnd: number,
    blocks: Pick<TimeBlock, 'start_minute' | 'minutes'>[],
): { start: number; end: number } {
    const start = Math.min(dayStart * 60, ...blocks.map((block) => Math.floor(block.start_minute / 60) * 60));
    const end = Math.max(
        dayEnd * 60,
        ...blocks.map((block) => Math.ceil((block.start_minute + block.minutes) / 60) * 60),
    );
    return { start, end: Math.min(DAY_MINUTES, end) };
}

const CONTAINER_MINUTES = 120;
const LABEL_MINUTES = 45;

export interface BlockPlacement {
    lane: number;
    lanes: number;
    nested: boolean;
    /** A block drawn inside this one sits beside its label, so the label keeps to the left side. */
    holds: boolean;
}

type Placeable = Pick<TimeBlock, 'id' | 'start_minute' | 'minutes'>;

const endOf = (block: Placeable) => block.start_minute + block.minutes;

function containerOf(block: Placeable, blocks: Placeable[]): Placeable | undefined {
    return blocks
        .filter(
            (other) =>
                other.id !== block.id &&
                other.minutes >= CONTAINER_MINUTES &&
                other.minutes > block.minutes &&
                other.start_minute <= block.start_minute &&
                endOf(block) <= endOf(other),
        )
        .sort((a, b) => b.minutes - a.minutes)[0];
}

function placeLanes(group: Placeable[], nested: boolean, into: Map<number, BlockPlacement>): void {
    const sorted = [...group].sort((a, b) => a.start_minute - b.start_minute || b.minutes - a.minutes);
    let cluster: Placeable[] = [];
    let laneEnds: number[] = [];
    let clusterEnd = -1;
    const close = () => cluster.forEach((block) => (into.get(block.id)!.lanes = laneEnds.length));

    for (const block of sorted) {
        if (block.start_minute >= clusterEnd) {
            close();
            cluster = [];
            laneEnds = [];
        }
        let lane = laneEnds.findIndex((end) => end <= block.start_minute);
        if (lane === -1) lane = laneEnds.push(0) - 1;
        laneEnds[lane] = endOf(block);
        clusterEnd = Math.max(clusterEnd, endOf(block));
        cluster.push(block);
        into.set(block.id, { lane, lanes: 1, nested, holds: false });
    }
    close();
}

/**
 * Which lane each block takes: blocks whose times overlap share the width, and blocks inside a long one
 * (a work day) are drawn over its right side so it keeps its full width and label.
 */
export function layoutBlocks(blocks: Placeable[]): Map<number, BlockPlacement> {
    const placements = new Map<number, BlockPlacement>();
    const groups = new Map<number | null, Placeable[]>();
    for (const block of blocks) {
        const key = containerOf(block, blocks)?.id ?? null;
        groups.set(key, [...(groups.get(key) ?? []), block]);
    }
    groups.forEach((group, key) => placeLanes(group, key !== null, placements));
    for (const block of blocks) {
        const host = placements.get(block.id)?.nested ? containerOf(block, blocks) : undefined;
        if (host && block.start_minute < host.start_minute + LABEL_MINUTES) placements.get(host.id)!.holds = true;
    }
    return placements;
}

export interface TimeScale {
    /** Distance from the top of the range, in rem. */
    at: (minute: number) => number;
    minuteAt: (rem: number) => number;
    height: number;
}

export const SCALE = {
    /** An ordinary hour is 5rem tall. */
    remPerMinute: 5 / 60,
    /** Free time and the quiet stretches of a long block shrink to this share of an ordinary hour. */
    quiet: 0.35,
    /** Only stretches at least this long shrink, so short gaps between blocks still read as gaps. */
    quietAfter: 60,
    /** Every block is at least this tall, so its check and title fit. */
    minBlockRem: 1.75,
} as const;

/**
 * A day scale that bends to the plan: busy stretches grow until every block is tall enough to read, and free
 * time or the quiet hours of a long block shrink, so the times stay exact without the column turning into
 * tiny slivers and long empty boxes.
 */
export function timeScale(range: { start: number; end: number }, blocks: Placeable[]): TimeScale {
    const inRange = (minute: number) => Math.min(range.end, Math.max(range.start, minute));
    const marks = new Set([range.start, range.end]);
    for (let hour = Math.ceil(range.start / 60) * 60; hour < range.end; hour += 60) marks.add(hour);
    for (const block of blocks) {
        marks.add(inRange(block.start_minute));
        marks.add(inRange(endOf(block)));
    }
    const points = [...marks].sort((a, b) => a - b);
    const segments = points.slice(0, -1).map((from, index) => {
        const to = points[index + 1]!;
        const over = blocks.filter((block) => block.start_minute < to && endOf(block) > from);
        return { from, to, quiet: over.every((block) => block.minutes >= CONTAINER_MINUTES), height: 0 };
    });

    let run: typeof segments = [];
    const settle = () => {
        const length = run.reduce((total, segment) => total + segment.to - segment.from, 0);
        run.forEach((segment) => (segment.height *= length >= SCALE.quietAfter ? SCALE.quiet : 1));
        run = [];
    };
    for (const segment of segments) {
        segment.height = (segment.to - segment.from) * SCALE.remPerMinute;
        if (segment.quiet) run.push(segment);
        else settle();
    }
    settle();

    for (const block of [...blocks].sort((a, b) => a.minutes - b.minutes)) {
        const covered = segments.filter((segment) => segment.from >= block.start_minute && segment.to <= endOf(block));
        const total = covered.reduce((sum, segment) => sum + segment.height, 0);
        if (total > 0 && total < SCALE.minBlockRem)
            covered.forEach((segment) => (segment.height *= SCALE.minBlockRem / total));
    }

    const tops = [0];
    segments.forEach((segment, index) => tops.push(tops[index]! + segment.height));
    const height = tops[tops.length - 1]!;

    return {
        height,
        at(minute) {
            const value = inRange(minute);
            const index = segments.findIndex((segment) => value < segment.to);
            if (index === -1) return height;
            const segment = segments[index]!;
            return tops[index]! + ((value - segment.from) / (segment.to - segment.from)) * segment.height;
        },
        minuteAt(rem) {
            const index = segments.findIndex((_, i) => rem < tops[i + 1]!);
            if (index === -1) return range.end;
            const segment = segments[index]!;
            return segment.from + ((rem - tops[index]!) / segment.height) * (segment.to - segment.from);
        },
    };
}

export function freeMinutes(blocks: TimeBlock[], start: number, step: number): number {
    const next = blocks
        .map((block) => block.start_minute)
        .filter((value) => value >= start + step)
        .sort((a, b) => a - b)[0];
    return Math.min(60, (next ?? DAY_MINUTES) - start);
}

export function plannedMinutes(blocks: TimeBlock[]): number {
    return blocks.reduce((total, block) => total + block.minutes, 0);
}

export function missedBlocks(blocks: TimeBlock[], planned: TimeBlock[] = []): TimeBlock[] {
    const plannedTasks = new Set(planned.map((block) => block.task?.id).filter((id) => id !== undefined));
    return blocks.filter(
        (block) =>
            block.task &&
            !block.logged &&
            !block.task.habit &&
            !plannedTasks.has(block.task.id) &&
            block.task.status !== 'completed' &&
            block.task.status !== 'cancelled',
    );
}

export function previousDay(date: string): string {
    const day = parseDate(date);
    day.setDate(day.getDate() - 1);
    return todayIso(day);
}

export function freeSlot(
    blocks: TimeBlock[],
    minutes: number,
    preferred: number,
    window: { start: number; end: number } = { start: 0, end: DAY_MINUTES },
): number | null {
    const ends = [...new Set([window.start, ...blocks.map((block) => block.start_minute + block.minutes)])].sort(
        (a, b) => a - b,
    );
    const candidates = [preferred, ...ends.filter((end) => end > preferred), ...ends.filter((end) => end < preferred)];
    return (
        candidates.find(
            (start) =>
                start >= window.start &&
                start + minutes <= window.end &&
                blocks.every(
                    (block) => block.start_minute >= start + minutes || block.start_minute + block.minutes <= start,
                ),
        ) ?? null
    );
}

const countBlocks = (count: number) => `${count} ${count === 1 ? 'block' : 'blocks'}`;

export function missedSummary(count: number, stuck: boolean): string {
    if (stuck) return `${countBlocks(count)} from yesterday ${count === 1 ? 'doesn’t' : 'don’t'} fit in today’s plan`;
    return `${countBlocks(count)} from yesterday ${count === 1 ? 'wasn’t' : 'weren’t'} finished`;
}

export function movedSummary({ moved, skipped }: { moved: number; skipped: number }): string {
    const head = moved ? `Moved ${countBlocks(moved)} to today` : 'Nothing moved';
    return skipped
        ? `${head}. ${countBlocks(skipped)} didn’t fit anywhere in today’s plan and stayed on yesterday.`
        : head;
}
