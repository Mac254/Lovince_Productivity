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
