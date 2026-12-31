import type { Goal, Task } from '@focus/types';
import { QUARTERS, activeQuarters, quarterOf, yearOf, type QuarterTimelineRow } from '@focus/ui';
import { formatDate } from '@/lib/dates';
import { toneDot, toneSubtle } from '@/lib/tones';

function stepsByQuarter(goal: Goal, tasks: Task[], year: number): Task[][] {
    const steps: Task[][] = QUARTERS.map(() => []);
    for (const task of tasks) {
        if (task.goal_id !== goal.id || !task.due_date || yearOf(task.due_date) !== year) continue;
        if (task.status !== 'cancelled') steps[quarterOf(task.due_date)]?.push(task);
    }
    for (const list of steps) list.sort((a, b) => (a.due_date ?? '').localeCompare(b.due_date ?? ''));
    return steps;
}

export function timelineRows(goals: Goal[], tasks: Task[], year: number): QuarterTimelineRow[] {
    return goals
        .filter((goal) => goal.status !== 'cancelled')
        .map((goal) => {
            const steps = stepsByQuarter(goal, tasks, year);
            const all = steps.flat();
            const done = all.filter((task) => task.status === 'completed').length;
            const dated = goal.start_date || goal.target_date;
            return {
                id: goal.id,
                title: goal.title,
                to: { name: 'goal-detail', params: { id: goal.id } },
                summary: all.length ? `${done} of ${all.length} steps done` : 'No steps this year',
                active: dated
                    ? activeQuarters(goal.start_date, goal.target_date, year)
                    : steps.map((list) => list.length > 0),
                items: steps.map((list) =>
                    list.map((task) => ({
                        id: task.id,
                        when: formatDate(task.due_date),
                        title: task.title,
                        to: { name: 'task-detail', params: { id: task.id } },
                        done: task.status === 'completed',
                    })),
                ),
                markClass: toneDot[goal.tone],
                tintClass: toneSubtle[goal.tone],
            };
        })
        .filter((row) => row.active.some(Boolean) || row.items.some((list) => list.length))
        .sort((a, b) => a.active.indexOf(true) - b.active.indexOf(true) || a.title.localeCompare(b.title));
}
