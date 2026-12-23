import type { TimeBlock } from '@focus/types';
import { describe, expect, it } from 'vitest';
import {
    clockTime,
    freeMinutes,
    freeSlot,
    layoutBlocks,
    SCALE,
    timeScale,
    missedBlocks,
    missedSummary,
    movedSummary,
    parseClockTime,
    previousDay,
    snap,
    visibleRange,
} from '@/features/planner/timeline';

const block = (start_minute: number, minutes: number): TimeBlock => ({
    id: start_minute,
    date: '2026-11-02',
    start_minute,
    minutes,
    title: 'Block',
    task: null,
});

describe('timeline helpers', () => {
    it('formats and parses clock times', () => {
        expect(clockTime(545)).toBe('09:05');
        expect(clockTime(0)).toBe('00:00');
        expect(parseClockTime('9:30')).toBe(570);
        expect(parseClockTime('24:00')).toBeNull();
        expect(parseClockTime('nope')).toBeNull();
    });

    it('snaps to the step and keeps the block inside the day', () => {
        expect(snap(547, 15)).toBe(540);
        expect(snap(1439, 30)).toBe(1410);
        expect(snap(-10, 30)).toBe(0);
    });

    it('widens the range to fit blocks outside the working day', () => {
        expect(visibleRange(8, 18, [])).toEqual({ start: 480, end: 1080 });
        expect(visibleRange(8, 18, [block(390, 30), block(1170, 45)])).toEqual({ start: 360, end: 1260 });
    });

    it('fits a new block before the next one', () => {
        expect(freeMinutes([block(600, 60)], 570, 30)).toBe(30);
        expect(freeMinutes([], 570, 30)).toBe(60);
    });

    it('finds blocks for tasks left unfinished', () => {
        const withTask = (
            id: number,
            status: NonNullable<TimeBlock['task']>['status'],
            habit: string | null = null,
        ): TimeBlock => ({
            ...block(id, 30),
            task: {
                id,
                title: 'Task',
                status,
                cancel_reason: null,
                fallback: null,
                fallback_done: false,
                priority: 'medium',
                habit,
                task_type_id: null,
                goal_id: null,
            },
        });
        const blocks = [
            block(0, 30),
            withTask(60, 'in_progress'),
            withTask(120, 'completed'),
            withTask(180, 'cancelled'),
            withTask(240, 'not_started', 'Unwind after the commute'),
        ];

        expect(missedBlocks(blocks).map((entry) => entry.id)).toEqual([60]);
        expect(missedBlocks(blocks, [withTask(60, 'in_progress')])).toEqual([]);
        expect(missedBlocks([{ ...withTask(60, 'in_progress'), logged: true }])).toEqual([]);
    });

    it('steps back a calendar day and summarises a move', () => {
        expect(previousDay('2026-11-01')).toBe('2026-10-31');
        expect(previousDay('2026-03-01')).toBe('2026-02-28');
        expect(movedSummary({ moved: 1, skipped: 0 })).toBe('Moved 1 block to today');
        expect(movedSummary({ moved: 2, skipped: 1 })).toBe(
            'Moved 2 blocks to today. 1 block didn’t fit anywhere in today’s plan and stayed on yesterday.',
        );
        expect(movedSummary({ moved: 0, skipped: 3 })).toBe(
            'Nothing moved. 3 blocks didn’t fit anywhere in today’s plan and stayed on yesterday.',
        );
    });

    it('pluralises the missed blocks banner', () => {
        expect(missedSummary(1, false)).toBe('1 block from yesterday wasn’t finished');
        expect(missedSummary(2, false)).toBe('2 blocks from yesterday weren’t finished');
        expect(missedSummary(1, true)).toBe('1 block from yesterday doesn’t fit in today’s plan');
        expect(missedSummary(3, true)).toBe('3 blocks from yesterday don’t fit in today’s plan');
    });

    it('keeps a carried block at its time when that time is free', () => {
        expect(freeSlot([block(540, 60)], 30, 600)).toBe(600);
        expect(freeSlot([], 30, 600)).toBe(600);
    });

    it('moves a carried block that overlaps today’s plan to the next free slot', () => {
        const booked = [block(300, 270), block(570, 450)];
        expect(freeSlot(booked, 60, 600)).toBe(1020);
        expect(freeSlot([block(540, 60), block(630, 60)], 30, 560)).toBe(600);
        expect(freeSlot([block(0, 1380)], 60, 600)).toBe(1380);
    });

    it('looks earlier in the day when nothing later is free', () => {
        expect(freeSlot([block(600, 840)], 60, 900)).toBe(0);
    });

    it('keeps a carried block inside the planner day', () => {
        const day = { start: 300, end: 1380 };
        expect(freeSlot([block(300, 1080)], 60, 1065, day)).toBeNull();
        expect(freeSlot([block(600, 840)], 60, 900, day)).toBe(300);
        expect(freeSlot([block(300, 1020)], 15, 1065, day)).toBe(1320);
        expect(freeSlot([], 60, 120, day)).toBe(300);
    });

    it('finds no slot when the block fits nowhere today', () => {
        expect(freeSlot([block(0, 720), block(720, 720)], 30, 600)).toBeNull();
        expect(freeSlot([block(0, 1200), block(1230, 210)], 60, 600)).toBeNull();
    });

    it('grows busy stretches so every block is tall enough to read, keeping exact times', () => {
        const blocks = [block(390, 5), block(395, 20), block(415, 14), block(429, 11), block(460, 20)];
        const scale = timeScale({ start: 300, end: 600 }, blocks);
        for (const each of blocks)
            expect(scale.at(each.start_minute + each.minutes) - scale.at(each.start_minute)).toBeGreaterThanOrEqual(
                SCALE.minBlockRem - 1e-9,
            );
        expect(scale.at(395)).toBeCloseTo(scale.at(390) + SCALE.minBlockRem);
        expect(scale.minuteAt(scale.at(415))).toBeCloseTo(415);
    });

    it('shrinks free time and the quiet hours of a long block, but not short gaps', () => {
        const scale = timeScale({ start: 300, end: 1080 }, [block(440, 20), block(480, 20), block(570, 450)]);
        const hour = 60 * SCALE.remPerMinute;
        expect(scale.at(360) - scale.at(300)).toBeCloseTo(hour * SCALE.quiet);
        expect(scale.at(480) - scale.at(460)).toBeCloseTo(20 * SCALE.remPerMinute);
        expect(scale.at(1020) - scale.at(570)).toBeCloseTo(450 * SCALE.remPerMinute * SCALE.quiet);
    });

    it('splits the width only between blocks whose times overlap', () => {
        const layout = layoutBlocks([block(600, 60), block(630, 60), block(700, 30)]);
        expect(layout.get(600)).toMatchObject({ lane: 0, lanes: 2 });
        expect(layout.get(630)).toMatchObject({ lane: 1, lanes: 2 });
        expect(layout.get(700)).toMatchObject({ lane: 0, lanes: 1 });
    });

    it('keeps a long block full width and draws the blocks inside it over its right side', () => {
        const layout = layoutBlocks([block(570, 450), block(571, 10), block(860, 38), block(870, 20), block(1050, 40)]);
        expect(layout.get(570)).toMatchObject({ lane: 0, lanes: 1, nested: false, holds: true });
        expect(layout.get(571)).toMatchObject({ nested: true, lanes: 1 });
        expect(layout.get(860)).toMatchObject({ nested: true, lane: 0, lanes: 2 });
        expect(layout.get(870)).toMatchObject({ nested: true, lane: 1, lanes: 2 });
        expect(layoutBlocks([block(570, 450), block(860, 38)]).get(570)?.holds).toBe(false);
        expect(layout.get(1050)).toMatchObject({ nested: false, lanes: 1 });
    });
});
