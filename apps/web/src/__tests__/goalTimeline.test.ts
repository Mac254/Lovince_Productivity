import type { Goal, Task } from '@focus/types';
import { describe, expect, it } from 'vitest';
import { planningYear, timelineRows } from '@/features/goals/timeline';

const goal = (id: number, start: string | null, target: string | null, title = `Goal ${id}`) =>
    ({ id, title, status: 'active', tone: 'green', start_date: start, target_date: target }) as Goal;

const task = (id: number, goalId: number, due: string, status = 'not_started') =>
    ({ id, goal_id: goalId, due_date: due, status, title: `Step ${id}` }) as Task;

describe('timelineRows', () => {
    it('lights the quarters between the start and target dates', () => {
        const [row] = timelineRows([goal(1, '2027-07-01', '2027-12-31')], [], 2027);
        expect(row?.active).toEqual([false, false, true, true]);
    });

    it('places each step in the quarter it is due and counts what is done', () => {
        const tasks = [task(1, 1, '2027-02-15'), task(2, 1, '2027-03-31', 'completed'), task(3, 1, '2027-11-30')];
        const [row] = timelineRows([goal(1, '2027-01-01', '2027-12-31')], tasks, 2027);
        expect(row?.steps.map((list) => list.map((step) => step.id))).toEqual([[1, 2], [], [], [3]]);
        expect(row).toMatchObject({ done: 1, total: 3 });
    });

    it('spans the whole year for a goal that started earlier and ends later', () => {
        const [row] = timelineRows([goal(1, '2026-06-01', '2028-01-31')], [], 2027);
        expect(row?.active).toEqual([true, true, true, true]);
    });

    it('leaves out goals outside the year and orders the rest by first quarter', () => {
        const rows = timelineRows(
            [
                goal(1, '2026-01-01', '2026-12-31'),
                goal(2, '2027-04-01', '2027-06-30'),
                goal(3, '2027-02-01', '2027-03-31'),
            ],
            [],
            2027,
        );
        expect(rows.map((row) => row.goal.id)).toEqual([3, 2]);
    });

    it('uses the steps for a goal without dates', () => {
        const [row] = timelineRows([goal(1, null, null)], [task(1, 1, '2027-08-31')], 2027);
        expect(row?.active).toEqual([false, false, true, false]);
    });
});

describe('planningYear', () => {
    it('looks ahead to next year in December', () => {
        expect(planningYear('2026-12-31')).toBe(2027);
        expect(planningYear('2027-03-10')).toBe(2027);
    });
});
