import type { PaginationMeta } from '../api/envelope';

export const ACCOUNT_STATUSES = ['active', 'pending', 'suspended'] as const;
export type AccountStatus = (typeof ACCOUNT_STATUSES)[number];

export const REGISTRATION_MODES = ['closed', 'approval', 'open'] as const;
export type RegistrationMode = (typeof REGISTRATION_MODES)[number];

export interface RoleRef {
    id: number;
    key: string | null;
    name: string;
}

export interface Access {
    role: Pick<RoleRef, 'key' | 'name'> | null;
    permissions: string[];
    must_change_password: boolean;
}

export interface ManagedUser {
    id: number;
    name: string;
    email: string;
    status: AccountStatus;
    role: RoleRef | null;
    must_change_password: boolean;
    created_at: string | null;
    last_login_at: string | null;
    is_you: boolean;
    manageable: boolean;
}

export interface ManagedUserPage {
    data: ManagedUser[];
    meta: PaginationMeta & { counts: Record<AccountStatus, number> };
}

export interface ManagedUserInput {
    name?: string;
    email?: string;
    role_id?: number;
}

export interface UserWithPassword {
    user: ManagedUser;
    temporaryPassword: string;
}

export interface UserFilters {
    search?: string;
    status?: AccountStatus;
    role?: number;
    page?: number;
}

export interface Role extends RoleRef {
    description: string | null;
    permissions: string[];
    users_count: number;
    grantable: boolean;
}

export interface PermissionGroup {
    key: string;
    label: string;
    permissions: { name: string; label: string }[];
}

export interface RoleInput {
    name: string;
    description: string | null;
    permissions: string[];
}

export interface UserSession {
    ip: string | null;
    device: string;
    last_active_at: string;
    is_this_one: boolean;
}

export interface UserProfile {
    user: ManagedUser;
    permissions: string[];
    sessions: UserSession[] | null;
}

export const ACTIVITY_TYPES = ['sign-ins', 'accounts', 'roles', 'usage'] as const;
export type ActivityType = (typeof ACTIVITY_TYPES)[number];

export interface ActivityFilters {
    search?: string;
    type?: ActivityType;
    user?: number;
    page?: number;
}

export interface ResourceUse {
    id: number;
    user: { id: number | null; name: string | null; email: string | null };
    area: string;
    ip: string;
    device: string;
    views: number;
    changes: number;
    last_used_at: string;
}

export interface AccessEvent {
    id: number;
    action: string;
    actor: string | null;
    actor_role: string | null;
    ip: string | null;
    device: string | null;
    subject: string | null;
    details: Record<string, string | string[] | null> | null;
    views: number | null;
    changes: number | null;
    created_at: string;
}

export interface AccessEventDetail extends AccessEvent {
    actor_user: { id: number; name: string; email: string } | null;
    user: { id: number; name: string; email: string } | null;
    updated_at: string | null;
}
