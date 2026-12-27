import type { Cover } from '../generated/contract';
import type { Achievement } from '../models/achievement';
import type { Blocker } from '../models/blocker';
import type { Book, BookReading } from '../models/book';
import type { Goal } from '../models/goal';
import type { IsoDate, Task } from '../models/task';
import type { TaskNote } from '../models/taskNote';
import type { TaskType } from '../models/taskType';

export type TaskInput = Partial<
    Pick<
        Task,
        | 'title'
        | 'description'
        | 'status'
        | 'cancel_reason'
        | 'fallback'
        | 'fallback_done'
        | 'priority'
        | 'category'
        | 'is_highlighted'
        | 'start_date'
        | 'due_date'
        | 'estimate_minutes'
        | 'recurrence'
        | 'goal_id'
        | 'task_type_id'
    >
> & { cover?: Cover | null };

export type TaskUpdateInput = TaskInput & { completed_at?: IsoDate; base_updated_at?: string };

export type TaskNoteInput = Partial<Pick<TaskNote, 'body' | 'logged_on' | 'minutes'>>;

export type TaskTypeInput = Partial<Pick<TaskType, 'name' | 'tone'>>;

export type GoalInput = Partial<
    Pick<Goal, 'title' | 'description' | 'status' | 'timeframe' | 'tone' | 'start_date' | 'target_date'>
>;

export type AchievementInput = Partial<
    Pick<Achievement, 'title' | 'description' | 'achieved_on' | 'category' | 'goal_id' | 'task_id'>
>;

export type BookInput = Partial<
    Pick<
        Book,
        | 'kind'
        | 'title'
        | 'author'
        | 'link'
        | 'status'
        | 'chapters_total'
        | 'chapters_read'
        | 'started_on'
        | 'finished_on'
        | 'rating'
        | 'notes'
        | 'goal_id'
    >
>;

export type BookReadingInput = Partial<
    Pick<BookReading, 'read_on' | 'episode' | 'chapters' | 'minutes' | 'note' | 'impact'>
>;

export interface BookTaskInput {
    task_id?: number;
    title?: string;
    due_date?: IsoDate | null;
    recurrence?: Task['recurrence'];
}

export type BlockerInput = Partial<Pick<Blocker, 'description' | 'status' | 'task_id'>>;

export interface PasswordInput {
    current_password: string;
    password: string;
    password_confirmation: string;
}

export interface RegisterInput {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
}

export interface LoginInput {
    email: string;
    password: string;
    remember: boolean;
}
