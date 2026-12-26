import type { HttpClient } from '../client/createHttpClient';
import type { IsoDate, Resource, TrackedTime } from '@focus/types';
import type { RequestOptions } from './types';

export function trackedTimeEndpoints(http: HttpClient) {
    return {
        async get(from: IsoDate, to: IsoDate, options: RequestOptions = {}): Promise<TrackedTime> {
            const { data } = await http.get<Resource<TrackedTime>>('/tracked-time', {
                ...options,
                params: { from, to },
            });
            return data.data;
        },
    };
}
