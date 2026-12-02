import type { Schedule, TaskType, TimeBlock } from '@focus/types';
import { describe, expect, it } from 'vitest';
import {
    blockEntries,
    breakdownOf,
    calendarDays,
    placeEntries,
    routineEntries,
    weekOf,
    type CalendarEntry,
} from '@/features/planner/calendar';

const entry = (key: string, start: number, minutes: number): CalendarEntry => ({
    key,
    title: key,
    start_minute: start,
    minutes,
    tone: null,
    group: 'none',
    groupLabel: 'No type',
    fallback: null,
    alternatives: [],
    status: 'open',
});

const types: TaskType[] = [{ id: 1, name: 'Health', tone: 'green', created_at: '2026-01-01T00:00:00Z' }];

describe('schedule calendar', () => {
    it('runs a week from Monday to Sunday', () => {
        expect(weekOf('2026-12-02')).toEqual([
            '2026-11-30',
            '2026-12-01',
            '2026-12-02',
            '2026-12-03',
            '2026-12-04',
            '2026-12-05',
            '2026-12-06',
        ]);
        expect(weekOf('2026-12-06')[0]).toBe('2026-11-30');
    });

    it('puts overlapping entries side by side and keeps the rest full width', () => {
        const placed = placeEntries([entry('a', 300, 60), entry('b', 330, 60), entry('c', 420, 30)]);
        expect(placed.map(({ key, lane, lanes }) => [key, lane, lanes])).toEqual([
            ['a', 0, 2],
            ['b', 1, 2],
            ['c', 0, 1],
        ]);
    });

    it('colours routine items and planned blocks by task type', () => {
        const [item] = routineEntries(
            {
                id: 2,
                name: 'Monday',
                days: [1],
                updated_at: null,
                items: [
                    { title: 'Run', start_minute: 330, minutes: 30, task_type_id: 1, goal_id: null, fallback: 'Walk' },
                ],
            },
            'type',
            types,
            [],
        );
        expect(item).toMatchObject({
            tone: 'green',
            group: 'type-1',
            groupLabel: 'Health',
            fallback: 'Walk',
            status: 'open',
        });

        const block = {
            id: 9,
            date: '2026-11-30',
            start_minute: 330,
            minutes: 30,
            title: 'Run',
            task: {
                id: 4,
                title: 'Run',
                status: 'completed',
                cancel_reason: null,
                fallback: 'Walk',
                fallback_done: true,
                priority: 'medium',
                habit: null,
                task_type_id: 1,
                goal_id: null,
            },
        } satisfies TimeBlock;
        expect(blockEntries([block], 'type', types, [])[0]).toMatchObject({ tone: 'green', status: 'short' });
        expect(blockEntries([block], 'goal', types, [])[0]?.tone).toBeNull();
    });

    it('splits time by type, largest first', () => {
        const health = { ...entry('run', 300, 30), tone: 'green' as const, group: 'type-1', groupLabel: 'Health' };
        expect(breakdownOf([health, entry('a', 400, 90), { ...health, key: 'walk' }])).toEqual([
            { group: 'none', label: 'No type', tone: null, minutes: 90, percent: 60 },
            { group: 'type-1', label: 'Health', tone: 'green', minutes: 60, percent: 40 },
        ]);
    });

    it('gives each day the routine that fits it', () => {
        const schedule = (id: number, days: number[]): Schedule => ({
            id,
            name: `S${id}`,
            days,
            items: [],
            updated_at: null,
        });
        const days = calendarDays(weekOf('2026-12-02'), [schedule(1, []), schedule(2, [1])], () => []);
        expect(days.map((day) => day.schedule?.id)).toEqual([2, 1, 1, 1, 1, 1, 1]);
    });
});
