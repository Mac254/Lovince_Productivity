import type {
    AchievementCategory,
    BookKind,
    BookStatus,
    BlockerStatus,
    GoalStatus,
    GoalTimeframe,
    TaskCategory,
    TaskDueFilter,
    TaskPriority,
    TaskSort,
    TaskStatus,
} from '../generated/contract';

export interface TaskFilters {
    search?: string;
    status?: TaskStatus | 'open';
    priority?: TaskPriority;
    category?: TaskCategory;
    due?: TaskDueFilter;
    goal_id?: number;
    has_goal?: boolean;
    year?: number;
    task_type_id?: number;
    highlighted?: boolean;
    hide_planned_ahead?: boolean;
    /** Habit tasks are the copies a schedule lays out each day; `current` drops the past ones. */
    habits?: 'hide' | 'only' | 'current';
    sort?: TaskSort;
    direction?: 'asc' | 'desc';
    page?: number;
    per_page?: number;
}

export interface BlockerFilters {
    status?: BlockerStatus;
    task_id?: number;
}

export interface GoalFilters {
    status?: GoalStatus;
    timeframe?: GoalTimeframe;
}

export interface BookFilters {
    kind?: BookKind;
    status?: BookStatus;
    goal_id?: number;
}

export interface AchievementFilters {
    goal_id?: number;
    task_id?: number;
    category?: AchievementCategory;
    year?: number;
}
