export type PageAccess = string | string[];

export const pageAccess: Record<string, PageAccess> = {
    dashboard: 'dashboard.view',
    today: 'tasks.view',
    chat: 'chat.view',
    suggestions: 'suggestions.view',
    tasks: 'tasks.view',
    'task-detail': 'tasks.view',
    goals: 'goals.view',
    'goal-detail': 'goals.view',
    schedules: 'planner.view_schedules',
    habits: 'planner.view_time_blocks',
    blockers: 'blockers.view',
    types: 'tasks.view',
    books: 'books.view',
    'book-detail': 'books.view',
    podcasts: 'books.view',
    'podcast-detail': 'books.view',
    accounting: 'accounting.view',
    transactions: 'accounting.view',
    'financial-accounts': 'accounting.view',
    'financial-account-detail': 'accounting.view',
    budgets: 'accounting.view',
    recurring: 'accounting.view',
    'money-goals': 'accounting.view',
    'money-rules': 'accounting.view',
    'financial-reports': 'accounting.view',
    roadmap: 'roadmap.view',
    metrics: 'metrics.view',
    time: 'planner.view_time_blocks',
    reports: 'reports.view',
    'report-detail': 'reports.view',
    journal: 'journal.view',
    achievements: 'achievements.view',
    review: 'reviews.view',
    users: 'access.view_users',
    'user-detail': 'access.view_users',
    roles: 'access.view_users',
    activity: 'access.view_activity',
    'resource-use': 'access.view_activity',
};

type Can = (permission: string) => boolean;

export function opensPage(name: string, can: Can): boolean {
    const needed = pageAccess[name];
    return !needed || [needed].flat().some(can);
}
