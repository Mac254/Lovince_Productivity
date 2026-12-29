import type { HttpClient } from '../client/createHttpClient';
import type { DashboardLayout, DashboardLayoutItem, DashboardWidgetName, DashboardWidgets, Resource } from '@focus/types';
import type { RequestOptions } from './types';

const V2 = { version: 2 } as const;

export function dashboardV2Endpoints(http: HttpClient) {
    return {
        async widget<K extends DashboardWidgetName>(name: K, options: RequestOptions = {}): Promise<DashboardWidgets[K]> {
            const { data } = await http.get<Resource<DashboardWidgets[K]>>(`/dashboard/widgets/${name}`, { ...V2, ...options });
            return data.data;
        },
        async layout(options: RequestOptions = {}): Promise<DashboardLayout> {
            const { data } = await http.get<Resource<DashboardLayout>>('/dashboard/layout', { ...V2, ...options });
            return data.data;
        },
        async saveLayout(widgets: DashboardLayoutItem[]): Promise<DashboardLayout> {
            const { data } = await http.put<Resource<DashboardLayout>>('/dashboard/layout', { widgets }, V2);
            return data.data;
        },
        async resetLayout(): Promise<DashboardLayout> {
            const { data } = await http.delete<Resource<DashboardLayout>>('/dashboard/layout', V2);
            return data.data;
        },
    };
}
