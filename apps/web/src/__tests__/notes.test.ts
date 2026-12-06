import { describe, expect, it } from 'vitest';
import { appendNote, clearExpired, headingEndDate } from '@/features/notes/notes';

describe('appendNote', () => {
    it('starts an empty page with a list item', () => {
        expect(appendNote('', '  Sleep by 10:30  ')).toBe('- Sleep by 10:30');
    });

    it('continues a list and starts a new one after other text', () => {
        expect(appendNote('## Work on\n- Sleep\n\n', 'Short versions')).toBe('## Work on\n- Sleep\n- Short versions');
        expect(appendNote('## Work on', 'Sleep')).toBe('## Work on\n\n- Sleep');
    });
});

describe('clearExpired', () => {
    const page = [
        '## What to work on',
        '1. Sleep first.',
        '',
        "## This week's rules (23–29 Nov)",
        '- In bed by 10:30 pm.',
        '### Money',
        '- Log every shilling.',
        '',
        '## Quick notes',
        '- Call Mum',
    ].join('\n');

    it('removes a dated section and its subsections once the last day has passed', () => {
        expect(clearExpired(page, '2026-11-30')).toBe('## What to work on\n1. Sleep first.\n\n## Quick notes\n- Call Mum');
    });

    it('keeps a section through its last day', () => {
        expect(clearExpired(page, '2026-11-29')).toBe(page);
    });

    it('leaves pages without dated headings alone', () => {
        expect(clearExpired('## Work on (Nexus)\n- Sleep', '2027-01-01')).toBe('## Work on (Nexus)\n- Sleep');
    });
});

describe('headingEndDate', () => {
    it('reads the last day of a range in either order', () => {
        expect(headingEndDate("## This week's rules (7–13 Dec)", '2026-12-06')).toBe('2026-12-13');
        expect(headingEndDate('## Rules (30 Nov – 6 Dec)', '2026-12-01')).toBe('2026-12-06');
        expect(headingEndDate('## Rules (Dec 7–13)', '2026-12-06')).toBe('2026-12-13');
        expect(headingEndDate('## Budget (until 3 Jan 2027)', '2026-12-06')).toBe('2027-01-03');
    });

    it('picks the year closest to today when none is given', () => {
        expect(headingEndDate('## Holiday rules (28 Dec – 3 Jan)', '2026-12-20')).toBe('2027-01-03');
        expect(headingEndDate('## Last week (21–27 Dec)', '2027-01-02')).toBe('2026-12-27');
    });

    it('ignores headings without a date', () => {
        expect(headingEndDate('## Quick notes', '2026-12-06')).toBeNull();
        expect(headingEndDate('## Work on (Nexus)', '2026-12-06')).toBeNull();
    });
});
