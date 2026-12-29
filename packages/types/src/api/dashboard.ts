import type { ActivityStreak } from './metrics';
import type { Achievement } from '../models/achievement';
import type { Blocker } from '../models/blocker';
import type { Goal } from '../models/goal';
import type { Quote } from '../models/quote';
import type { IsoDate, Task } from '../models/task';
import type { TypeBreakdownRow } from './reports';
import type { ReviewPrompt } from './reviews';

export interface DashboardStats {
    due_today: number;
    /** Open tasks due today or highlighted: today's plan. */
    planned_today: number;
    /** Completed today and in today's plan; with `planned_today`, the plan's progress. */
    planned_completed_today: number;
    /** In today's plan, still open, with work logged today: counts as half done in the plan's progress. */
    planned_worked_today: number;
    overdue: number;
    in_progress: number;
    open: number;
    completed_today: number;
    completed_this_week: number;
    completed_total: number;
    active_goals: number;
    open_blockers: number;
    week_due_total: number;
    week_due_completed: number;
    /** `null` when nothing is due this week. */
    weekly_completion_rate: number | null;
}

export interface FocusToday {
    minutes: number;
    sessions: number;
    goal_minutes: number;
}

export interface IntegrationSummary {
    development_completed: number;
    development_open: number;
    integration_completed: number;
    integration_pending: Task[];
}

export interface Dashboard {
    date: IsoDate;
    week: { start: IsoDate; end: IsoDate };
    focus: FocusToday;
    streak: ActivityStreak;
    review: ReviewPrompt;
    stats: DashboardStats;
    today_tasks: Task[];
    planned_tasks: Task[];
    overdue_tasks: Task[];
    completed_today_tasks: Task[];
    upcoming_tasks: Task[];
    highlighted_tasks: Task[];
    open_blockers: Blocker[];
    recent_activity: Task[];
    /** Open now and completed this week, per type. */
    by_type: TypeBreakdownRow[];
    integration: IntegrationSummary;
    weekly_goals: Goal[];
    active_goals: Goal[];
    achievements: { this_week: number; total: number; latest: Achievement[] };
    journal: { written_today: boolean; this_week: number };
    quote: Quote | null;
}

export interface DashboardWidgets {
    summary: Pick<Dashboard, 'date' | 'week' | 'focus' | 'streak' | 'review' | 'stats'>;
    plan: Pick<Dashboard, 'today_tasks' | 'planned_tasks' | 'overdue_tasks' | 'completed_today_tasks'>;
    highlights: Pick<Dashboard, 'highlighted_tasks'>;
    upcoming: Pick<Dashboard, 'upcoming_tasks'>;
    activity: Pick<Dashboard, 'recent_activity'>;
    types: Pick<Dashboard, 'by_type'>;
    integration: Pick<Dashboard, 'integration'>;
    goals: Pick<Dashboard, 'weekly_goals' | 'active_goals'>;
    achievements: Pick<Dashboard, 'achievements'>;
    journal: Pick<Dashboard, 'journal'>;
    blockers: Pick<Dashboard, 'open_blockers'>;
    quote: Pick<Dashboard, 'quote'>;
}

export type DashboardWidgetName = keyof DashboardWidgets;

export type DashboardTile =
    | 'plan'
    | 'money'
    | 'highlights'
    | 'upcoming'
    | 'goals'
    | 'activity'
    | 'types'
    | 'integration'
    | 'journal'
    | 'achievements'
    | 'blockers'
    | 'quote';

export interface DashboardLayoutItem {
    id: DashboardTile;
    hidden: boolean;
    size: 'half' | 'full';
}

export interface DashboardLayout {
    widgets: DashboardLayoutItem[];
    customised: boolean;
}
