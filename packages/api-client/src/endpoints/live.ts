import type { HttpClient } from '../client/createHttpClient';
import type { LiveConfig, Resource } from '@focus/types';

export function liveEndpoints(http: HttpClient) {
    return {
        async config(): Promise<LiveConfig> {
            const { data } = await http.get<Resource<LiveConfig>>('/live', { version: 2 });
            return data.data;
        },
        async authorize(socketId: string, channelName: string): Promise<{ auth: string }> {
            const { data } = await http.post<{ auth: string }>(
                '/broadcasting/auth',
                { socket_id: socketId, channel_name: channelName },
                { baseURL: '/api' },
            );
            return data;
        },
    };
}
