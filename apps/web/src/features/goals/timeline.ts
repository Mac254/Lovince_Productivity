import type { Goal, Task } from '@focus/types';

export const QUARTERS = [
    { label: 'Q1', months: 'Jan – Mar' },
    { label: 'Q2', months: 'Apr – Jun' },
    { label: 'Q3', months: 'Jul – Sep' },
    { label: 'Q4', months: 'Oct – Dec' },
] as const;

export interface TimelineRow {
    goal: Goal;
    active: boolean[];
    steps: Task[][];
    done: number;
    total: number;
}

export function quarterOf(date: string): number {
    return Math.floor((Number(date.slice(5, 7)) - 1) / 3);
}

function yearOf(date: string): number {
    return Number(date.slice(0, 4));
}

function activeQuarters(goal: Goal, year: number, steps: Task[][]): boolean[] {
    const { start_date: start, target_date: target } = goal;
    if (!start && !target) return steps.map((list) => list.length > 0);
    const from = !start || yearOf(start) < year ? 0 : yearOf(start) > year ? 4 : quarterOf(start);
    const to = !target || yearOf(target) > year ? 3 : yearOf(target) < year ? -1 : quarterOf(target);
    return QUARTERS.map((_, index) => index >= from && index <= to);
}

export function timelineRows(goals: Goal[], tasks: Task[], year: number): TimelineRow[] {
    return goals
        .filter((goal) => goal.status !== 'cancelled')
        .map((goal) => {
            const steps: Task[][] = QUARTERS.map(() => []);
            for (const task of tasks) {
                if (task.goal_id !== goal.id || !task.due_date || yearOf(task.due_date) !== year) continue;
                if (task.status === 'cancelled') continue;
                steps[quarterOf(task.due_date)]?.push(task);
            }
            for (const list of steps) list.sort((a, b) => (a.due_date ?? '').localeCompare(b.due_date ?? ''));
            const all = steps.flat();
            return {
                goal,
                active: activeQuarters(goal, year, steps),
                steps,
                done: all.filter((task) => task.status === 'completed').length,
                total: all.length,
            };
        })
        .filter((row) => row.active.some(Boolean) || row.total > 0)
        .sort((a, b) => a.active.indexOf(true) - b.active.indexOf(true) || a.goal.title.localeCompare(b.goal.title));
}

export function planningYear(today: string): number {
    const year = yearOf(today);
    return Number(today.slice(5, 7)) === 12 ? year + 1 : year;
}

export function goalSpan(goal: Goal): string | null {
    const { start_date: start, target_date: target } = goal;
    if (!start || !target) return null;
    const from = `Q${quarterOf(start) + 1}`;
    const to = `Q${quarterOf(target) + 1}`;
    if (yearOf(start) !== yearOf(target)) return `${from} ${yearOf(start)} – ${to} ${yearOf(target)}`;
    return from === to ? `${from} ${yearOf(start)}` : `${from} – ${to} ${yearOf(start)}`;
}
