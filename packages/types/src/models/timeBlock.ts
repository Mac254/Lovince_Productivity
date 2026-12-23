import type { TaskPriority, TaskStatus } from '../generated/contract';
import type { IsoDate } from './task';

export interface TimeBlock {
    id: number;
    date: IsoDate;
    start_minute: number;
    minutes: number;
    title: string | null;
    logged?: boolean;
    task: {
        id: number;
        title: string;
        status: TaskStatus;
        cancel_reason: string | null;
        fallback: string | null;
        fallback_done: boolean;
        priority: TaskPriority;
        habit: string | null;
        task_type_id: number | null;
        goal_id: number | null;
    } | null;
}

export interface TimeBlockInput {
    date?: IsoDate;
    start_minute?: number;
    minutes?: number;
    title?: string | null;
    task_id?: number | null;
}
