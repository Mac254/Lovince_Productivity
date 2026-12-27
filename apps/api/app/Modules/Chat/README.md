# Chat

Talk about your day in plain words: it answers, and records each thing where it belongs. Everything runs in this app on this computer: no language model, no network.

- `POST /api/v1/chat/messages` (`body`, `client_key`, optional `said_on`) reads a message and records it; sending the same `client_key` again returns the first result. `GET chat/messages` lists the newest 50.
- `Parser` splits a message into entries with rules: days, durations, amounts and what kind of thing each one is. `Meaning` tells finished work from life. Work becomes a finished task, life goes to the journal, plans (“remind me to…”) become open tasks, and small talk, unfinished work and things that did not happen are only answered.
- What it can’t place is never saved: the item waits as a `moment` until `POST chat/items/{item}/keep` (`as`: `journal` or `task`). `Instinct`, a small model trained on your own finished tasks, everyday examples and your corrections, only decides which of the two is suggested first.
- `FollowUp` reads short answers about the last message with items, for six hours: yes, no, undo, “it took 2 hours”, “put it in my journal”, “that’s not a task”. Items it changed come back as `changed`.
- “Move yesterday’s tasks to today” re-dates open tasks due yesterday, habits excluded, and can be undone.
- `WorkAnswers` answers what is done, left or overdue, how long something took, and gives reports and analysis for a period, using Metrics, Reports, Tracker and `MoneyAnswers`. `Voice` words the replies.
- Finished work completes the one open task it matches, or is added as a completed task; time goes to the work log. "Worked on…" adds time to a matching open task and leaves it open. Books and podcasts on the shelf go to their reading log, "journal: …" and feelings to the day's journal entry.
- "Add to my journal for Friday: …" writes to that day. "Write my journal for yesterday" without text drafts one from what that day has recorded (finished tasks, work log, tracked projects); `POST chat/items/{item}/journal` saves the draft as you edited it.
- When two open tasks fit, or the day already has the same entry, the item stays a draft until `POST chat/items/{item}/confirm`.
- `MoneyParser` reads one or several amounts from a message; when it can't tell which amount is meant the draft lists them. Borrowing, lending and repayments become transfers with your credit (“Owed to…”) and other (“Owed by…”) accounts.
- `MoneyAnswers` answers questions about spending, income, budgets, balances and debts with the Accounting module's own `Statement` and `Ledger`, so the figures match the Money pages.
- Money is always a draft until `POST chat/items/{item}/transaction`, which uses the Accounting validation and ledger.
- `POST chat/items/{item}/undo` takes an entry back (money is voided) unless you have edited it since.
- `Learner` is a small Naive Bayes model built from your own tasks and transactions on each message, so correcting a task's type or a transaction's category teaches it. Its guess at a task's type is only a suggestion (`POST chat/items/{item}/type` accepts it). It learns from tasks that have a type, ignores the rest, and suggests a type only when it is at least 80% sure. Replayed on 114 recent tasks, every suggestion on a typed task was right and it stayed quiet on most tasks left without a type; spending categories were right about 91% of the time they were given.
- `Data/examples.json` holds a few generic labelled examples (work or life, task types, spending categories). `Examples` adds them to what `Instinct` and `Advisor` learn from, mapped by name to the user's own task types and categories; categories and types count three times so a few examples are heard among many past entries. Keep personal messages and project names out of it: those are learned from the user's own records.
- `ProjectModel` reads the project model trained by the `lovincetracker` tool (`chat.project_model`, `LOVINCETRACKER_MODEL`) and gives the same answers as the tool. When you mention a project without saying how long, and that project has tracked time that day, the item offers it (`POST chat/items/{item}/time` adds it, once per project and day). Without the file, nothing is offered.
- Owns the Chat settings: the module's on/off switch, saving clear entries or always asking first, ticking off open tasks, reading, money, journal, the trained project model and type suggestions.
- Owns `chat_messages` and `chat_items`. Backups leave them out; what they recorded is backed up with its own module.

Depends on Users, Settings, Tasks, Books, Journal, Accounting, Tracker, Metrics and Reports.
