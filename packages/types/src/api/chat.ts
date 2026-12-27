import type { TransactionType } from '../generated/contract';
import type { IsoDate, IsoDateTime } from '../models/task';

export type ChatItemKind = 'task' | 'reading' | 'journal' | 'money' | 'moment' | 'moved';
export type ChatItemState = 'draft' | 'saved' | 'undone';

export interface ChatItem {
    id: number;
    kind: ChatItemKind;
    state: ChatItemState;
    title: string;
    date: IsoDate;
    minutes: number | null;
    chapters: number;
    ongoing: boolean;
    created: boolean;
    planned: boolean;
    due: IsoDate | null;
    likely_work: boolean;
    suggested_type: { id: number; name: string } | null;
    suggested_time: { project: string; minutes: number } | null;
    text: string | null;
    question: 'which' | 'again' | 'full' | 'journal' | 'save' | 'keep' | null;
    choices: { id: number; title: string }[];
    amount: string | null;
    amounts: string[];
    notice: string | null;
    transaction_type: TransactionType | null;
    account_id: number | null;
    to_account_id: number | null;
    category_id: number | null;
}

export interface ChatMessage {
    id: number;
    client_key: string;
    body: string;
    reply: string;
    created_at: IsoDateTime;
    items: ChatItem[];
    changed: ChatItem[];
}

export interface ChatMessageInput {
    body: string;
    client_key: string;
    said_on: IsoDate;
}
