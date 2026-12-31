import type { Task, TaskStatus } from '@focus/types';
import type { BadgeTone, KanbanColumn } from '@focus/ui';
import { taskStatusLabels } from '@/lib/labels';

export const BOARD_STATUSES = ['not_started', 'in_progress', 'blocked', 'completed'] as const;
export type BoardStatus = (typeof BOARD_STATUSES)[number];

const tones: Record<BoardStatus, BadgeTone> = {
    not_started: 'neutral',
    in_progress: 'info',
    blocked: 'danger',
    completed: 'success',
};

export function isBoardStatus(value: string): value is BoardStatus {
    return (BOARD_STATUSES as readonly string[]).includes(value);
}

export function taskBoardColumns(tasks: Task[], doneLimit = 20): KanbanColumn<Task>[] {
    return BOARD_STATUSES.map((status: TaskStatus) => {
        const items = tasks.filter((task) => task.status === status);
        const shown = status === 'completed' ? items.slice(0, doneLimit) : items;
        return {
            id: status,
            title: taskStatusLabels[status],
            tone: tones[status as BoardStatus],
            items: shown,
            more: shown.length < items.length ? `Showing the latest ${shown.length} of ${items.length}` : undefined,
        };
    });
}
