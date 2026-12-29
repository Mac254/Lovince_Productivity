import { createHttpClient } from './client/createHttpClient';
import { createApi } from './createApi';

let unauthorizedHandler: (() => void) | null = null;
let socketId: string | null = null;

export const http = createHttpClient({
    onUnauthorized: () => unauthorizedHandler?.(),
    headers: (): Record<string, string> => (socketId ? { 'X-Socket-ID': socketId } : {}),
});
export const api = createApi(http);

export function setSocketId(id: string | null): void {
    socketId = id;
}

export function onUnauthorized(handler: () => void): void {
    unauthorizedHandler = handler;
}

export { createApi, type FocusApi } from './createApi';
export {
    createHttpClient,
    refreshCsrfCookie,
    type HttpClient,
    type HttpClientOptions,
    type HttpResponse,
    type RequestConfig,
} from './client/createHttpClient';
export { ApiError, errorMessage, isApiError, type ApiErrorKind } from './errors/ApiError';
export type { RequestOptions } from './endpoints/types';
