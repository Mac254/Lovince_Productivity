import type { Goal, GoalStatus } from '@focus/types';
import type { KanbanColumn } from '@focus/ui';
import { goalStatusLabels, goalStatusTones } from '@/lib/labels';

export const GOAL_BOARD_STATUSES = ['active', 'on_hold', 'completed'] as const;
export type GoalBoardStatus = (typeof GOAL_BOARD_STATUSES)[number];

export function isGoalBoardStatus(value: string): value is GoalBoardStatus {
    return (GOAL_BOARD_STATUSES as readonly string[]).includes(value);
}

export function goalBoardColumns(goals: Goal[]): KanbanColumn<Goal>[] {
    return GOAL_BOARD_STATUSES.map((status: GoalStatus) => ({
        id: status,
        title: goalStatusLabels[status],
        tone: goalStatusTones[status],
        items: goals.filter((goal) => goal.status === status),
    }));
}
