import type { HttpClient } from '../client/createHttpClient';
import type {
    Access,
    AuthSession,
    LoginInput,
    Me,
    RegisterInput,
    RegistrationMode,
    Resource,
    Settings,
    User,
} from '@focus/types';
import { refreshCsrfCookie } from '../client/createHttpClient';
import type { RequestOptions } from './types';

interface MeResponse {
    data: User;
    meta: { session: AuthSession; settings: Settings; access: Access };
}

const toMe = ({ data, meta }: MeResponse): Me => ({ user: data, ...meta });

export function authEndpoints(http: HttpClient) {
    return {
        async login(input: LoginInput): Promise<Me> {
            await refreshCsrfCookie(http);
            const { data } = await http.post<MeResponse>('/auth/login', input);
            return toMe(data);
        },
        async logout(): Promise<void> {
            await http.post('/auth/logout');
        },
        async me(options: RequestOptions = {}): Promise<Me> {
            const { data } = await http.get<MeResponse>('/auth/me', options);
            return toMe(data);
        },
        async registration(options: RequestOptions = {}): Promise<RegistrationMode> {
            const { data } = await http.get<Resource<{ mode: RegistrationMode }>>('/auth/registration', options);
            return data.data.mode;
        },
        async register(input: RegisterInput): Promise<Me | null> {
            await refreshCsrfCookie(http);
            const response = await http.post<MeResponse>('/auth/register', input);
            return response.status === 201 ? toMe(response.data) : null;
        },
    };
}
