import type { Settings } from '../generated/contract';
import type { Access } from './access';

export interface User {
    id: number;
    name: string;
    email: string;
    timezone: string;
    avatar_url: string | null;
}

export interface AuthSession {
    remembered: boolean;
    expires_at: string;
    idle_timeout_minutes: number;
    remember_days: number;
    timezone: string;
}

export interface Me {
    user: User;
    session: AuthSession;
    settings: Settings;
    access: Access;
}

export interface Notes {
    notes: string;
    updated_at: string | null;
}
