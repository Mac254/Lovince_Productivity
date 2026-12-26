export type TrackedKind = 'project' | 'unsorted' | 'book' | 'document' | 'browsing' | 'podcast' | 'music';

export interface TrackedItem {
    kind: TrackedKind;
    name: string;
    detail: string | null;
    minutes: number;
    logged: boolean;
}

export interface TrackedTime {
    total: number;
    listening_total: number;
    work: TrackedItem[];
    reading: TrackedItem[];
    listening: TrackedItem[];
    synced_at: string | null;
}
