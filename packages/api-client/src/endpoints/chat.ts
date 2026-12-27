import type { HttpClient } from '../client/createHttpClient';
import type { ChatItem, ChatMessage, ChatMessageInput, Resource, TransactionInput } from '@focus/types';
import type { RequestOptions } from './types';

export function chatEndpoints(http: HttpClient) {
    return {
        async list(options: RequestOptions = {}): Promise<ChatMessage[]> {
            const { data } = await http.get<Resource<ChatMessage[]>>('/chat/messages', options);
            return data.data;
        },
        async send(input: ChatMessageInput): Promise<ChatMessage> {
            const { data } = await http.post<Resource<ChatMessage>>('/chat/messages', input);
            return data.data;
        },
        async confirm(id: number, taskId?: number): Promise<ChatItem> {
            const { data } = await http.post<Resource<ChatItem>>(`/chat/items/${id}/confirm`, {
                task_id: taskId ?? null,
            });
            return data.data;
        },
        async keep(id: number, as: 'journal' | 'task'): Promise<ChatItem> {
            const { data } = await http.post<Resource<ChatItem>>(`/chat/items/${id}/keep`, { as });
            return data.data;
        },
        async saveJournal(id: number, body: string): Promise<ChatItem> {
            const { data } = await http.post<Resource<ChatItem>>(`/chat/items/${id}/journal`, { body });
            return data.data;
        },
        async saveMoney(id: number, input: TransactionInput): Promise<ChatItem> {
            const { data } = await http.post<Resource<ChatItem>>(`/chat/items/${id}/transaction`, input, {
                headers: { 'Idempotency-Key': `chat-item-${id}` },
            });
            return data.data;
        },
        async acceptType(id: number): Promise<ChatItem> {
            const { data } = await http.post<Resource<ChatItem>>(`/chat/items/${id}/type`);
            return data.data;
        },
        async addTrackedTime(id: number): Promise<ChatItem> {
            const { data } = await http.post<Resource<ChatItem>>(`/chat/items/${id}/time`);
            return data.data;
        },
        async undo(id: number): Promise<ChatItem> {
            const { data } = await http.post<Resource<ChatItem>>(`/chat/items/${id}/undo`);
            return data.data;
        },
    };
}
