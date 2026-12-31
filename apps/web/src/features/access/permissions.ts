import type { PermissionGroup } from '@focus/types';

const viewOf = (permission: string) =>
    permission.startsWith('access.') ? 'access.view_users' : `${permission.split('.')[0]}.view`;

export function togglePermission(chosen: string[], group: PermissionGroup, permission: string, on: boolean): string[] {
    const names = group.permissions.map(({ name }) => name);
    const view = names.includes(viewOf(permission)) ? viewOf(permission) : null;
    if (on) return [...new Set([...chosen, permission, ...(view ? [view] : [])])];
    if (permission === view) return chosen.filter((name) => !names.includes(name));
    return chosen.filter((name) => name !== permission);
}

const SECTIONS: { label: string; keys: string[] }[] = [
    { label: 'Overview', keys: ['dashboard', 'chat', 'suggestions', 'search', 'quotes'] },
    { label: 'Plan', keys: ['tasks', 'goals', 'planner', 'blockers'] },
    { label: 'Learn', keys: ['books'] },
    { label: 'Money', keys: ['accounting', 'roadmap'] },
    { label: 'Insights', keys: ['metrics', 'reports', 'tracker', 'clock'] },
    { label: 'Reflect', keys: ['journal', 'reviews', 'achievements'] },
    { label: 'Your account', keys: ['settings', 'users', 'backup'] },
    { label: 'Admin', keys: ['access'] },
];

export interface PermissionSection {
    label: string;
    groups: PermissionGroup[];
}

export function sectionsOf(groups: PermissionGroup[]): PermissionSection[] {
    const known = new Set(SECTIONS.flatMap(({ keys }) => keys));
    const byKey = new Map(groups.map((group) => [group.key, group]));
    const sections = SECTIONS.map(({ label, keys }) => ({
        label,
        groups: keys.flatMap((key) => byKey.get(key) ?? []),
    }));
    const other = groups.filter(({ key }) => !known.has(key));
    return [...sections, { label: 'Other', groups: other }].filter(({ groups }) => groups.length);
}

export function areasOf(permissions: string[], groups: PermissionGroup[]): string[] {
    const held = new Set(permissions);
    return sectionsOf(groups)
        .filter(({ groups }) => groups.some((group) => group.permissions.some(({ name }) => held.has(name))))
        .map(({ label }) => label);
}
