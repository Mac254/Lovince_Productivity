import type { AccessEvent, AccountStatus, ActivityType, RegistrationMode } from '@focus/types';
import type { BadgeTone } from '@focus/ui';

export const accountStatusLabels: Record<AccountStatus, string> = {
    active: 'Active',
    pending: 'Waiting for approval',
    suspended: 'Suspended',
};

export const accountStatusTones: Record<AccountStatus, BadgeTone> = {
    active: 'success',
    pending: 'warning',
    suspended: 'danger',
};

export const registrationLabels: Record<RegistrationMode, string> = {
    closed: 'Closed',
    approval: 'With approval',
    open: 'Open',
};

export const registrationHelp: Record<RegistrationMode, string> = {
    closed: 'Nobody can sign up. You create every account yourself.',
    approval: 'Anyone who can open the app can ask for an account. They get in once you approve them.',
    open: 'Anyone who can open the app can create an account and start using it at once, as a Member.',
};

export const activityTypeLabels: Record<ActivityType, string> = {
    'sign-ins': 'Sign-ins',
    accounts: 'Accounts',
    roles: 'Roles and sign-ups',
    usage: 'Resource use',
};

export const actionTone = (action: string): BadgeTone => {
    if (/failed|locked_out|blocked|rate_limited|ip_changed|deleted|suspended/.test(action)) return 'danger';
    return /created|approved|restored|registered|signed_in/.test(action) ? 'success' : 'neutral';
};

const actions: Record<string, string> = {
    'auth.signed_in': 'Signed in',
    'auth.signed_out': 'Signed out',
    'auth.failed': 'Wrong password or email',
    'auth.locked_out': 'Too many sign-in attempts',
    'auth.blocked_client': 'Automated client blocked',
    'auth.rate_limited': 'Too many requests',
    'auth.cross_site_blocked': 'Request from another site blocked',
    'auth.ip_changed': 'Signed out: sign-in used from another network',
    'auth.password_changed': 'Changed their password',
    'user.registered': 'Signed up',
    'user.created': 'Account created',
    'user.updated': 'Details changed',
    'user.role_changed': 'Role changed',
    'user.approved': 'Approved',
    'user.suspended': 'Suspended',
    'user.restored': 'Restored',
    'user.password_reset': 'Password reset',
    'user.signed_out': 'Signed out everywhere',
    'user.deleted': 'Account deleted',
    'user.super_admin': 'Made super admin',
    'role.created': 'Role created',
    'role.updated': 'Role changed',
    'role.deleted': 'Role deleted',
    'registration.changed': 'Sign-ups changed',
    usage: 'Used',
};

export const actionLabel = (action: string) => actions[action] ?? action.replace(/[._]/g, ' ');

const count = (value: unknown) => (Array.isArray(value) ? value.length : 0);

export function eventDetail({ action, details, views, changes }: AccessEvent): string {
    if (action === 'usage')
        return `${views ?? 0} ${views === 1 ? 'view' : 'views'}, ${changes ?? 0} ${changes === 1 ? 'change' : 'changes'}`;
    if (!details) return '';
    if (action === 'registration.changed') {
        const name = (mode: unknown) => registrationLabels[mode as RegistrationMode] ?? String(mode);
        return `${name(details.from)} to ${name(details.to)}`;
    }
    if (action === 'user.role_changed') return `${details.from ?? 'No role'} to ${details.to}`;
    if (action === 'user.updated') return [details.fields].flat().join(' and ');
    if (action === 'auth.ip_changed') return `${details.from} to ${details.to}`;
    if (action === 'auth.cross_site_blocked') return `${details.reason} on ${details.path}`;
    if (action === 'auth.blocked_client') return `${details.reason} on ${details.path}`;
    if (action === 'auth.rate_limited') return `${details.limit} limit on ${details.path}`;
    if (action === 'role.updated') {
        return (
            [
                count(details.added) && `${count(details.added)} added`,
                count(details.removed) && `${count(details.removed)} removed`,
            ]
                .filter(Boolean)
                .join(', ') || 'Name or description'
        );
    }
    return typeof details.role === 'string' ? details.role : '';
}
