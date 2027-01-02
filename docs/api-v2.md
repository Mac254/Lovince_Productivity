# API v2 and lazy sections

Follow this page for every endpoint added or changed from now on, and for every page that loads data.

v2 is moving to a Rust server, where every call becomes a POST operation. [rust-api-v2.md](rust-api-v2.md) has the plan. These rules stay in force until its phase 1 ships.

## Versions

- v1 (`/api/v1`) stays as it is. Nothing in v1 is removed or reshaped while the app still calls it.
- New endpoints, and endpoints that change shape, go in v2 (`/api/v2`).
- A module keeps its v1 routes in `Routes/api.php` and its v2 routes in `Routes/api_v2.php`. `ModuleProvider` loads both, with the same `api` middleware (session, CSRF, logging, account checks).
- v2 controllers live in `Http/Controllers/V2/`.
- Every v2 route has `auth:sanctum`, `throttle:api` and a permission (`can:…`) or module (`module:…`) middleware. `IsolationTest` fails a route that has none, or one another user can read or change.
- Once a page no longer calls a v1 endpoint, remove the v1 route in its own commit, with its tests.

## Shape rules

- One endpoint, one job. Never return a whole page in one response. The v1 dashboard did that: twelve parts, about thirty queries, on every visit.
- Lists are light: only the columns the list shows. Heavy figures (progress, totals) get their own endpoint, called for the rows on screen.
- Long lists use a cursor: `?cursor=` in, `next_cursor` out, never `OFFSET`.
- Batch endpoints cap their input (for example `ids` max 100) and validate every item.
- Scope every query with `whereBelongsTo($request->user())`. Batch lookups silently skip records that aren't yours. They never say whether the records exist.
- Success is `{ "data": … }`. Errors follow the v1 conventions in [api.md](api.md).

## Current v2 endpoints

| Method | Path | Returns |
|---|---|---|
| GET | `/dashboard/widgets/{widget}` | One dashboard part: `summary`, `plan`, `highlights`, `upcoming`, `activity`, `types`, `integration`, `goals`, `achievements`, `journal`, `blockers` or `quote` |
| GET | `/dashboard/layout` | `{ widgets: [{ id, hidden, size }], customised }`: the saved order of the movable sections, with any section missing from the save added at the end |
| PUT | `/dashboard/layout` | Save the order. Unknown or repeated ids are refused with `422` |
| DELETE | `/dashboard/layout` | Back to the default order |
| GET | `/goals` | A light page of goals (no progress), filtered by `status`, `timeframe` or `year`, with `next_cursor` |
| GET | `/goals/progress?ids[]=` | Progress for up to 100 of your goals, keyed by id |
| GET | `/live` | `{ enabled: false }`, or the socket host, port, public key and your own channel name |

## Web client

- Call v2 through `api.v2.<module>`. The endpoint passes `{ version: 2 }`, and the HTTP client swaps `/v1` for `/v2` in the base URL. Components never build URLs.
- Server state lives in a store or composable, never in a component's own `fetch`.
- Every request takes an `AbortSignal`. Cancel it when the page or section unmounts, or when a newer request replaces it.

## Lazy sections

Data loads when you reach it, not when the page opens.

- Wrap each section in `useWhenVisible(element, load)`. It starts the request when the section comes within 200px of the screen, then stops watching.
- Load only the top of the page eagerly: the part on screen when the page opens, such as the dashboard summary.
- Use `useLazyWidget(name, element)` for dashboard parts. It caches each part in `useDashboardWidgetsStore`, so moving between pages doesn't refetch.
- A section has four states, and each one is shown: loading (a skeleton the size of the content), error (the message and a Retry button), empty (an `EmptyState size="sm"` with what goes here and how to add it), and ready.
- After a change (a finished task, a new goal), call `dashboard.invalidate()`. It reloads only the parts that were already loaded, and only while the dashboard is open.

## Live updates

A save to a task, task note, goal, time block, money transaction, journal entry or the focus timer
sends `records.changed` with `{ areas: [...] }` on the private channel `users.{id}`. The message
names areas only, never record data, so a page refetches what it shows through the normal API.

- Server: Laravel Reverb (`php artisan reverb:start`, port 8080 in development, 8766 in the installed
  app as `focus-live.service`). `BROADCAST_CONNECTION=reverb` turns it on; anything else turns it off.
- Changes in one request are merged into one message per user, sent after the response. The tab that
  made the change is skipped through its `X-Socket-ID` header.
- Channel auth is `POST /api/broadcasting/auth`, signed in, and only `users.{your id}` is allowed.
- The `broadcast` circuit breaker opens after 3 failed sends and stays open for 60 seconds, so a
  stopped socket server never slows a save. `/live` reports `enabled: false` while it is open.
- Web: `useLiveStore` starts in the app layout and loads Echo only when sockets are on. Use
  `useLiveRefresh(['tasks'], reload)` in a page to refetch when its area changes. Polling stays as
  the fallback.

## Circuit breakers

`App\Shared\Support\CircuitBreaker` wraps calls to anything outside the app. Name each circuit
(`claude`, `broadcast`); after 3 failures in a row it opens for 60 seconds and the fallback runs
without trying the call, then one trial call decides whether it closes. Every new outside call goes
through it.

## Leaks

- Every observer, timer and listener started in `onMounted` stops in `onBeforeUnmount`.
- Debounced saves flush on unmount instead of being dropped.
- Stores abort their requests when the last view detaches.
