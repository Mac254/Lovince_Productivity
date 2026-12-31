import type { IconName, IconMotion } from '@focus/ui';
import type { Settings } from '@focus/types';

export interface NavItem {
    name: string;
    label: string;
    icon: IconName;
    motion: IconMotion;
    module?: { [K in keyof Settings]: Settings[K] extends { show_in_sidebar: boolean } ? K : never }[keyof Settings];
    when?: (settings: Settings) => boolean;
}

export const navigation: { label: string; items: NavItem[] }[] = [
    {
        label: 'Overview',
        items: [
            { name: 'dashboard', label: 'Dashboard', icon: 'dashboard', motion: 'pop' },
            { name: 'today', label: 'Today', icon: 'calendar-check', motion: 'lift' },
            { name: 'chat', label: 'Chat', icon: 'chat', motion: 'pop', when: (settings) => settings.chat.enabled },
            { name: 'suggestions', label: 'Suggestions', icon: 'lightbulb', motion: 'pop' },
        ],
    },
    {
        label: 'Plan',
        items: [
            { name: 'tasks', label: 'Tasks', icon: 'tasks', motion: 'nudge' },
            { name: 'schedules', label: 'Schedules', icon: 'calendar-clock', motion: 'nudge' },
            { name: 'habits', label: 'Habits', icon: 'flame', motion: 'pop' },
            { name: 'blockers', label: 'Blockers', icon: 'blocker', motion: 'wiggle' },
            { name: 'types', label: 'Types', icon: 'tag', motion: 'wiggle' },
        ],
    },
    {
        label: 'Goals',
        items: [
            { name: 'goals', label: 'Life goals', icon: 'target', motion: 'spin' },
            { name: 'money-goals', label: 'Savings goals', icon: 'star', motion: 'pop' },
        ],
    },
    {
        label: 'Learn',
        items: [
            { name: 'books', label: 'Books', icon: 'book', motion: 'lift', module: 'books' },
            {
                name: 'podcasts',
                label: 'Podcasts',
                icon: 'headphones',
                motion: 'pop',
                module: 'books',
                when: (settings) => settings.books.podcasts,
            },
        ],
    },
    {
        label: 'Money',
        items: [
            { name: 'accounting', label: 'Overview', icon: 'wallet', motion: 'pop' },
            { name: 'transactions', label: 'Transactions', icon: 'transfer', motion: 'nudge' },
            { name: 'financial-accounts', label: 'Accounts', icon: 'card', motion: 'lift' },
            { name: 'budgets', label: 'Budgets', icon: 'target', motion: 'pop' },
            { name: 'recurring', label: 'Recurring', icon: 'calendar-clock', motion: 'nudge' },
            { name: 'roadmap', label: 'Roadmap', icon: 'roadmap', motion: 'nudge', module: 'roadmap' },
            { name: 'money-rules', label: 'Rules', icon: 'quote', motion: 'pop' },
            { name: 'financial-reports', label: 'Statements', icon: 'report', motion: 'pop' },
        ],
    },
    {
        label: 'Insights',
        items: [
            { name: 'metrics', label: 'Metrics', icon: 'metrics', motion: 'lift' },
            { name: 'time', label: 'Time', icon: 'history', motion: 'spin' },
            { name: 'reports', label: 'Reports', icon: 'report', motion: 'pop' },
        ],
    },
    {
        label: 'Reflect',
        items: [
            { name: 'journal', label: 'Journal', icon: 'journal', motion: 'wiggle' },
            { name: 'achievements', label: 'Achievements', icon: 'star', motion: 'pop' },
            { name: 'review', label: 'Reviews', icon: 'calendar-range', motion: 'lift' },
        ],
    },
    {
        label: 'Admin',
        items: [
            { name: 'users', label: 'Users', icon: 'users', motion: 'pop' },
            { name: 'roles', label: 'Roles', icon: 'shield-user', motion: 'pop' },
            { name: 'activity', label: 'Activity', icon: 'history', motion: 'spin' },
            { name: 'resource-use', label: 'Resource use', icon: 'metrics', motion: 'lift' },
        ],
    },
];

export function visibleNavigation(settings: Settings, opens: (page: string) => boolean) {
    return navigation
        .map((section) => ({
            ...section,
            items: section.items.filter(
                (item) =>
                    opens(item.name) &&
                    (!item.module || settings[item.module].show_in_sidebar) &&
                    (item.when?.(settings) ?? true),
            ),
        }))
        .filter((section) => section.items.length);
}

export function openNavigation(opens: (page: string) => boolean) {
    return navigation
        .map((section) => ({ ...section, items: section.items.filter((item) => opens(item.name)) }))
        .filter((section) => section.items.length);
}

export function homePage(startPage: string, opens: (page: string) => boolean): string {
    return opens(startPage) ? startPage : (openNavigation(opens)[0]?.items[0]?.name ?? 'account');
}
