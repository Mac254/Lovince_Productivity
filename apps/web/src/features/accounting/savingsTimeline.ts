import type { FinancialGoal } from '@focus/types';
import {
    QUARTERS,
    activeQuarters,
    quarterOf,
    yearOf,
    type QuarterTimelineItem,
    type QuarterTimelineRow,
} from '@focus/ui';
import { formatDate } from '@/lib/dates';
import { formatMoney } from './money';

function monthIndex(date: string): number {
    return yearOf(date) * 12 + Number(date.slice(5, 7)) - 1;
}

function monthsToSave(goal: FinancialGoal, year: number, quarter: number, today: string): number {
    if (!goal.target_date || goal.monthly_needed === null) return 0;
    const first = Math.max(year * 12 + quarter * 3, monthIndex(today));
    const last = Math.min(year * 12 + quarter * 3 + 2, monthIndex(goal.target_date));
    return Math.max(0, last - first + 1);
}

export function savingsTimelineRows(goals: FinancialGoal[], year: number, today: string): QuarterTimelineRow[] {
    return goals
        .filter((goal) => !goal.archived)
        .map((goal) => {
            const items = QUARTERS.map((_, quarter) => {
                const months = goal.achieved ? 0 : monthsToSave(goal, year, quarter, today);
                const list: QuarterTimelineItem[] = months
                    ? [
                          {
                              id: `${goal.id}-save-${quarter}`,
                              when: months === 1 ? '1 month' : `${months} months`,
                              title: `Put aside ${formatMoney((goal.monthly_needed ?? 0) * months, goal.currency)}`,
                          },
                      ]
                    : [];
                if (goal.target_date && yearOf(goal.target_date) === year && quarterOf(goal.target_date) === quarter) {
                    list.push({
                        id: `${goal.id}-target`,
                        when: formatDate(goal.target_date),
                        title: `Reach ${formatMoney(goal.target_amount, goal.currency)}`,
                        done: goal.achieved,
                    });
                }
                return list;
            });
            return {
                id: goal.id,
                title: goal.name,
                summary: goal.achieved
                    ? 'Reached'
                    : `${formatMoney(goal.saved, goal.currency)} of ${formatMoney(goal.target_amount, goal.currency)}`,
                active: activeQuarters(goal.created_at.slice(0, 10), goal.target_date, year),
                items,
                markClass: goal.achieved ? 'bg-highlight' : 'bg-accent',
                tintClass: 'bg-surface-raised',
            };
        })
        .filter((row) => row.active.some(Boolean))
        .sort((a, b) => a.active.indexOf(true) - b.active.indexOf(true) || a.title.localeCompare(b.title));
}
