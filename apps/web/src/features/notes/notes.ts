/** Adds one line to the end of the notes page as a list item, keeping a blank line before a new list. */
export function appendNote(page: string, line: string): string {
    const text = page.trimEnd();
    const item = `- ${line.trim()}`;
    if (!text) return item;
    const last = text.split('\n').at(-1)!.trim();
    return `${text}${/^([-*+]|\d+[.)])\s/.test(last) ? '\n' : '\n\n'}${item}`;
}

const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
const HEADING = /^(#{1,6})\s+.*\(([^)]*)\)\s*$/;

/** The last day of a dated heading such as "This week's rules (7–13 Dec)" or "(30 Nov – 6 Jan)", as YYYY-MM-DD. */
export function headingEndDate(heading: string, today: string): string | null {
    const range = HEADING.exec(heading.trim())?.[2];
    if (!range) return null;
    const month = [...range.toLowerCase().matchAll(/\b([a-z]{3})[a-z]*\b/g)]
        .map((m) => MONTHS.indexOf(m[1]!))
        .filter((m) => m >= 0)
        .at(-1);
    const day = [...range.matchAll(/\b(\d{1,2})\b/g)].map((m) => Number(m[1])).at(-1);
    if (month === undefined || !day || day > 31) return null;
    const stated = /\b(\d{4})\b/.exec(range)?.[1];
    const base = Number(today.slice(0, 4));
    const pad = (n: number) => String(n).padStart(2, '0');
    const iso = (year: number) => `${year}-${pad(month + 1)}-${pad(day)}`;
    if (stated) return iso(Number(stated));
    const now = Date.parse(today);
    return [base - 1, base, base + 1]
        .map(iso)
        .reduce((best, next) => (Math.abs(Date.parse(next) - now) < Math.abs(Date.parse(best) - now) ? next : best));
}

/** Removes every section whose heading ends in a date range that is over, so a week's rules clear themselves. */
export function clearExpired(page: string, today: string): string {
    const lines = page.split('\n');
    const kept: string[] = [];
    let skipLevel = 0;
    for (const line of lines) {
        const level = /^(#{1,6})\s/.exec(line)?.[1]!.length ?? 0;
        if (skipLevel && (!level || level > skipLevel)) continue;
        skipLevel = 0;
        const end = level ? headingEndDate(line, today) : null;
        if (end && end < today) {
            skipLevel = level;
            continue;
        }
        kept.push(line);
    }
    return kept.join('\n').replace(/\n{3,}/g, '\n\n');
}
