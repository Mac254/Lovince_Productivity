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

export const MIN_SHOWN_MINUTES = 16;
const CONTAINER_MINUTES = 120;
const LABEL_MINUTES = 45;

export interface BlockPlacement {
    top: number;
    shown: number;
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
    const laneBottoms: number[] = [];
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
        const top = Math.max(block.start_minute, laneBottoms[lane] ?? block.start_minute);
        const shown = Math.max(block.minutes - (top - block.start_minute), MIN_SHOWN_MINUTES);
        laneEnds[lane] = endOf(block);
        laneBottoms[lane] = top + shown;
        clusterEnd = Math.max(clusterEnd, endOf(block));
        cluster.push(block);
        into.set(block.id, { top, shown, lane, lanes: 1, nested, holds: false });
    }
    close();
}

/**
 * Where each block sits in the day column. Blocks whose times overlap share the width in lanes; blocks inside
 * a long one (a work day) are drawn over its right side so it keeps its full width and label. A block too
 * short to read is drawn MIN_SHOWN_MINUTES tall and the blocks after it slide down just enough to follow it,
 * so back-to-back short entries read as a list instead of overlapping.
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
