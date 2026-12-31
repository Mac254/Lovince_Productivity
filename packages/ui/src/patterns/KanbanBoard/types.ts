import type { BadgeTone } from '../../components/Badge/tones';

export interface KanbanColumn<T> {
    id: string;
    title: string;
    tone?: BadgeTone;
    items: T[];
    more?: string;
    locked?: boolean;
}
