# Journal

One journal entry per day, addressed by date, plus the day's context for writing about it.

- `GET /api/v1/journal`, `GET|PUT journal/{date}` (saving an empty body deletes the entry; an optional `base_updated_at`, the `updated_at` the text was written from or `null` for a new entry, answers `409` if the entry changed since, so offline saves never overwrite newer text), `GET journal/{date}/context`.
- `DayContext` reads the day's completed tasks, work log, blockers and still-open tasks.
- `DayDraft` writes a day as a sectioned entry: a date heading, then Morning, Work, Reading, Afternoon, Chores, Money and Evening, then Three good things and a belief check. Tasks finished that day or with work logged that day are listed with their Planner times and notes; open ones end "Still in progress". Chores and reading go by task type, other typed or goal tasks under Work, and untyped everyday tasks by time of day. Money lists the day's expenses and income when the account may view Money, and tracked project time goes under Work.
- `focus:journal-draft --due` runs every five minutes and, at 23:55–23:59 in each account's timezone, saves `DayDraft` as the day's entry when the Nightly draft setting is on, the account may write to the journal, the day has no entry yet and something was recorded. It never replaces an entry. `--date=YYYY-MM-DD` drafts a past day.
- Owns the Journal settings (writing font, nightly draft, search).

Depends on Users, and reads Tasks, Blockers, Planner, Tracker and Accounting for the day context and draft.
