import type { HttpClient } from '../client/createHttpClient';
import type {
    AccessEvent,
    AccessEventDetail,
    AccountStatus,
    ActivityFilters,
    ManagedUser,
    ManagedUserInput,
    ManagedUserPage,
    Paginated,
    PermissionGroup,
    RegistrationMode,
    Resource,
    ResourceUse,
    Role,
    RoleInput,
    UserFilters,
    UserProfile,
    UserWithPassword,
} from '@focus/types';
import type { RequestOptions } from './types';

interface PasswordResponse {
    data: ManagedUser;
    meta: { temporary_password: string };
}

const withPassword = ({ data, meta }: PasswordResponse): UserWithPassword => ({
    user: data,
    temporaryPassword: meta.temporary_password,
});

export function accessEndpoints(http: HttpClient) {
    return {
        async users(filters: UserFilters = {}, options: RequestOptions = {}): Promise<ManagedUserPage> {
            const { data } = await http.get<ManagedUserPage>('/admin/users', { params: filters, ...options });
            return data;
        },
        async user(id: number, options: RequestOptions = {}): Promise<UserProfile> {
            const { data } = await http.get<{ data: ManagedUser; meta: Omit<UserProfile, 'user'> }>(
                `/admin/users/${id}`,
                options,
            );
            return { user: data.data, ...data.meta };
        },
        async createUser(input: ManagedUserInput): Promise<UserWithPassword> {
            const { data } = await http.post<PasswordResponse>('/admin/users', input);
            return withPassword(data);
        },
        async updateUser(id: number, input: ManagedUserInput): Promise<ManagedUser> {
            const { data } = await http.patch<Resource<ManagedUser>>(`/admin/users/${id}`, input);
            return data.data;
        },
        async setStatus(id: number, status: Exclude<AccountStatus, 'pending'>): Promise<ManagedUser> {
            const { data } = await http.put<Resource<ManagedUser>>(`/admin/users/${id}/status`, { status });
            return data.data;
        },
        async resetPassword(id: number): Promise<UserWithPassword> {
            const { data } = await http.post<PasswordResponse>(`/admin/users/${id}/password`);
            return withPassword(data);
        },
        async signOutUser(id: number): Promise<void> {
            await http.post(`/admin/users/${id}/sign-out`);
        },
        async deleteUser(id: number, email: string): Promise<void> {
            await http.delete(`/admin/users/${id}`, { body: { email } });
        },
        async roles(options: RequestOptions = {}): Promise<{ roles: Role[]; groups: PermissionGroup[] }> {
            const { data } = await http.get<{ data: Role[]; meta: { groups: PermissionGroup[] } }>(
                '/admin/roles',
                options,
            );
            return { roles: data.data, groups: data.meta.groups };
        },
        async createRole(input: RoleInput): Promise<Role> {
            const { data } = await http.post<Resource<Role>>('/admin/roles', input);
            return data.data;
        },
        async updateRole(id: number, input: RoleInput): Promise<Role> {
            const { data } = await http.put<Resource<Role>>(`/admin/roles/${id}`, input);
            return data.data;
        },
        async deleteRole(id: number): Promise<void> {
            await http.delete(`/admin/roles/${id}`);
        },
        async registration(options: RequestOptions = {}): Promise<RegistrationMode> {
            const { data } = await http.get<Resource<{ mode: RegistrationMode }>>('/admin/registration', options);
            return data.data.mode;
        },
        async setRegistration(mode: RegistrationMode): Promise<RegistrationMode> {
            const { data } = await http.put<Resource<{ mode: RegistrationMode }>>('/admin/registration', { mode });
            return data.data.mode;
        },
        async activity(filters: ActivityFilters = {}, options: RequestOptions = {}): Promise<Paginated<AccessEvent>> {
            const { data } = await http.get<Paginated<AccessEvent>>('/admin/activity', { params: filters, ...options });
            return data;
        },
        async activityEntry(id: number, options: RequestOptions = {}): Promise<AccessEventDetail> {
            const { data } = await http.get<Resource<AccessEventDetail>>(`/admin/activity/${id}`, options);
            return data.data;
        },
        async usage(
            filters: Omit<ActivityFilters, 'type'> = {},
            options: RequestOptions = {},
        ): Promise<Paginated<ResourceUse>> {
            const { data } = await http.get<Paginated<ResourceUse>>('/admin/usage', { params: filters, ...options });
            return data;
        },
    };
}
