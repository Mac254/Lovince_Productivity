# Tracker

Time recorded automatically on this computer by the `lovincetracker` command line tool (`~/Desktop/LovinceTech/lovincetracker`): minutes per project, reading and listening for each day.

- `php artisan tracker:import {user}` reads JSON (`days[].date`, `days[].entries[]` with `kind`, `name`, `detail`, `seconds`) and replaces those days. The tool runs it every ten minutes for yesterday and today, so repeating it changes nothing.
- `GET /api/v1/tracked-time?from=&to=` returns the totals and the `work`, `reading` and `listening` lists shown on the Time page. Listening happens alongside other work, so it is left out of `total`.
- A podcast whose channel matches the title or author of one podcast on the shelf, or a document whose window title contains the title of one book, is added to that reading log after five minutes. It is never added on a day you logged that podcast or book by hand, your edits are kept, and an entry you delete stays deleted.
- Titles of other documents, music and web pages are not stored, only their total time.
- Owns `tracked_times`. Backups leave it out: it can be sent again by the tool. Planner blocks are never touched.

Depends on Users and Books.
