import type { RouteLocationRaw } from 'vue-router';

export interface QuarterTimelineItem {
    id: string | number;
    when: string;
    title: string;
    to?: RouteLocationRaw;
    done?: boolean;
}

export interface QuarterTimelineRow {
    id: string | number;
    title: string;
    to?: RouteLocationRaw;
    summary: string;
    active: boolean[];
    items: QuarterTimelineItem[][];
    markClass: string;
    tintClass: string;
}
