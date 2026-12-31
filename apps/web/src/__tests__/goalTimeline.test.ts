import type { FinancialGoal, Goal, Task } from '@focus/types';
import { describe, expect, it } from 'vitest';
import { planningYear, quarterSpan } from '@focus/ui';
import { timelineRows } from '@/features/goals/timeline';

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
        expect(row?.items.map((list) => list.map((step) => step.id))).toEqual([[1, 2], [], [], [3]]);
        expect(row?.items[0]?.[1]?.done).toBe(true);
        expect(row?.summary).toBe('1 of 3 steps done');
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
        expect(rows.map((row) => row.id)).toEqual([3, 2]);
    });

    it('uses the steps for a goal without dates', () => {
        const [row] = timelineRows([goal(1, null, null)], [task(1, 1, '2027-08-31')], 2027);
        expect(row?.active).toEqual([false, false, true, false]);
    });
});

describe('quarterSpan', () => {
    it('names the quarters a goal covers', () => {
        expect(quarterSpan('2027-07-01', '2027-12-31')).toBe('Q3 – Q4 2027');
        expect(quarterSpan('2027-02-01', '2027-03-31')).toBe('Q1 2027');
        expect(quarterSpan('2026-11-01', '2027-02-28')).toBe('Q4 2026 – Q1 2027');
    });
});

describe('planningYear', () => {
    it('looks ahead to next year in December', () => {
        expect(planningYear('2026-12-31')).toBe(2027);
        expect(planningYear('2027-03-10')).toBe(2027);
    });
});

describe('savingsTimelineRows', () => {
    it('spreads the monthly amount over the quarters left and marks the target', async () => {
        const { savingsTimelineRows } = await import('@/features/accounting/savingsTimeline');
        const goal = {
            id: 7,
            name: 'Laptop',
            currency: 'KES',
            target_amount: 5_000_000,
            saved: 2_100_000,
            monthly_needed: 500_000,
            target_date: '2027-06-30',
            achieved: false,
            archived: false,
            created_at: '2026-12-01T10:00:00Z',
        } as FinancialGoal;
        const [row] = savingsTimelineRows([goal], 2027, '2027-02-10');
        expect(row?.active).toEqual([true, true, false, false]);
        expect(row?.items[0]?.[0]?.when).toBe('2 months');
        expect(row?.items[1]?.map((item) => item.when)).toEqual(['3 months', expect.any(String)]);
        expect(row?.items[1]?.[1]?.title).toContain('Reach');
    });
});
