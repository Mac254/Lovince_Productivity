export const QUARTERS = [
    { label: 'Q1', months: 'Jan – Mar' },
    { label: 'Q2', months: 'Apr – Jun' },
    { label: 'Q3', months: 'Jul – Sep' },
    { label: 'Q4', months: 'Oct – Dec' },
] as const;

export function yearOf(date: string): number {
    return Number(date.slice(0, 4));
}

export function quarterOf(date: string): number {
    return Math.floor((Number(date.slice(5, 7)) - 1) / 3);
}

export function activeQuarters(start: string | null, end: string | null, year: number): boolean[] {
    const from = !start || yearOf(start) < year ? 0 : yearOf(start) > year ? 4 : quarterOf(start);
    const to = !end || yearOf(end) > year ? 3 : yearOf(end) < year ? -1 : quarterOf(end);
    return QUARTERS.map((_, index) => index >= from && index <= to);
}

export function quarterSpan(start: string | null, end: string | null): string | null {
    if (!start || !end) return null;
    const from = `Q${quarterOf(start) + 1}`;
    const to = `Q${quarterOf(end) + 1}`;
    if (yearOf(start) !== yearOf(end)) return `${from} ${yearOf(start)} – ${to} ${yearOf(end)}`;
    return from === to ? `${from} ${yearOf(start)}` : `${from} – ${to} ${yearOf(start)}`;
}

export function planningYear(today: string): number {
    return Number(today.slice(5, 7)) === 12 ? yearOf(today) + 1 : yearOf(today);
}
