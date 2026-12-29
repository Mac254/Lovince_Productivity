export type LiveArea = 'tasks' | 'goals' | 'planner' | 'money' | 'journal' | 'timer';

export type LiveConfig =
    | { enabled: false }
    | { enabled: true; key: string; host: string; port: number; scheme: 'http' | 'https'; channel: string };

export interface RecordsChangedEvent {
    areas: LiveArea[];
}
