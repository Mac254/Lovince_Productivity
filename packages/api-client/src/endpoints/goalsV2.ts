import type { HttpClient } from '../client/createHttpClient';
import type { GoalFilters, GoalProgress, GoalListItem, Resource } from '@focus/types';
import type { RequestOptions } from './types';

const V2 = { version: 2 } as const;

export interface GoalPage {
    goals: GoalListItem[];
    nextCursor: string | null;
}

export function goalV2Endpoints(http: HttpClient) {
    return {
        async list(filters: GoalFilters & { year?: number; cursor?: string } = {}, options: RequestOptions = {}): Promise<GoalPage> {
            const { data } = await http.get<Resource<GoalListItem[]> & { next_cursor: string | null }>('/goals', { ...V2, params: filters, ...options });
            return { goals: data.data, nextCursor: data.next_cursor };
        },
        async progress(ids: number[], options: RequestOptions = {}): Promise<Record<number, GoalProgress>> {
            if (!ids.length) return {};
            const { data } = await http.get<Resource<Record<number, GoalProgress>>>('/goals/progress', { ...V2, params: { ids }, ...options });
            return data.data;
        },
    };
}
