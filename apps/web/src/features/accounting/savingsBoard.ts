import type { FinancialGoal } from '@focus/types';
import type { KanbanColumn } from '@focus/ui';

export interface SavingsBoardItem {
    id: number;
    title: string;
    goal: FinancialGoal;
}

export type SavingsBoardColumn = 'saving' | 'reached' | 'archived';

export function savingsBoardColumns(goals: FinancialGoal[]): KanbanColumn<SavingsBoardItem>[] {
    const item = (goal: FinancialGoal): SavingsBoardItem => ({ id: goal.id, title: goal.name, goal });
    return [
        {
            id: 'saving',
            title: 'Saving',
            tone: 'info',
            items: goals.filter((goal) => !goal.archived && !goal.achieved).map(item),
        },
        {
            id: 'reached',
            title: 'Reached',
            tone: 'success',
            items: goals.filter((goal) => !goal.archived && goal.achieved).map(item),
            locked: true,
        },
        { id: 'archived', title: 'Archived', items: goals.filter((goal) => goal.archived).map(item) },
    ];
}
