# API v2 in Rust

How `/api/v2` moves from Laravel to a Rust server, one operation at a time, while Laravel keeps `/api/v1`, sign-in and the background work. The goals: much faster requests, and the same security the PHP side has today. v2 stops using GET: every v2 call is a POST.

Status: plan. Nothing here is built yet. The rules in [api-v2.md](api-v2.md) stay in force until phase 1 ships. After that, this page wins for v2.

## Why

Measured on the installed app (`localhost:8765`, 40 requests each, 2 January 2027):

| Endpoint | p50 | p90 |
|---|---|---|
| `GET /up` | 14.1 ms | 14.7 ms |
| `GET /api/v1/auth/registration` | 19.4 ms | 32.3 ms |
| `GET /api/v2/live` (no session, 401) | 15.2 ms | 16.1 ms |

Almost all of that is PHP starting Laravel on every request (`php -S` with 4 workers), before any query runs. A Rust server stays loaded between requests, so the same work drops below a millisecond. It also handles many requests at once instead of four.

## Speed targets

Server time, measured with the `Server-Timing` header and `oha` against `127.0.0.1`:

| Kind | p50 | p99 |
|---|---|---|
| Config-only operations (`live.config`) | ≤ 0.5 ms | ≤ 2 ms |
| Single-row reads (`dashboard.layout.show`) | ≤ 1 ms | ≤ 5 ms |
| List and aggregate reads (`goals.list`, `goals.progress`, widgets) | ≤ 3 ms | ≤ 10 ms |
| Commands (writes) | ≤ 5 ms | ≤ 15 ms |
| v1 requests passed through to Laravel | Laravel time + ≤ 0.5 ms | |

A change that misses these is not merged. `cargo bench` and `scripts/bench-v2.sh` (phase 0) record them.

How the server gets there:

- **One process, always warm.** Axum on Tokio, built with `--release`, `lto = "fat"` and `codegen-units = 1`. There is no framework boot per request.
- **SQLite tuned for reads.** WAL is already on (`config/database.php`). Rust opens a pool of read connections (one per CPU core) and a single writer, all with `journal_mode=WAL`, `synchronous=NORMAL`, `foreign_keys=ON`, `busy_timeout=5000`, `mmap_size=268435456`, `cache_size=-20000` and `temp_store=MEMORY`. Writes queue on the writer connection, so the two servers never hold competing write locks longer than needed.
- **Prepared statements, no ORM.** SQLx with compile-time-checked queries (`query_as!`), cached per connection. Each operation runs a fixed, indexed query. `ForeignKeyIndexTest` already guarantees the indexes. There are no N+1 loops: batch operations (`goals.progress`) fetch in one query with `IN (…)`.
- **No per-request session write.** Laravel rewrites the session row on every request. Rust only reads it, and bumps `last_activity` at most once a minute per session, so the session doesn't expire while you only use v2.
- **Auth is read, not cached.** A primary-key lookup on `users` and `roles` takes microseconds in SQLite. Reading them on every request keeps a suspension or role change instant, at no measurable cost.
- **Buffered bookkeeping.** Usage tallies (`access_events` action `usage`) are counted in memory and flushed in one transaction every 5 seconds and on shutdown. Block events are written at once, but at most once per kind, IP and person every 10 minutes, as in Laravel.
- **Small, pre-shaped JSON.** `serde` structs match the response shape exactly. Lists return only the columns the screen shows (the v2 shape rules still apply).
- **Keep-alive and HTTP/1.1 pipelining** on the loopback listener. Compression is off on localhost, where it costs more than it saves.
- **Client side.** The web app keeps its stores and `useWhenVisible` lazy loading, so a page never asks for data it doesn't show, and repeat visits reuse the store.

## Layout

```
127.0.0.1:8765  focus-server (Rust)   ← the browser talks only to this
    /api/v2/*           handled in Rust
    everything else     passed through to Laravel
127.0.0.1:8767  php -S (Laravel)      /api/v1, /sanctum, /up, the SPA, broadcasting auth
127.0.0.1:8766  Reverb                live updates (unchanged)
```

- Rust becomes the front door on the port the app already uses, so `http://localhost:8765` still works, cookies stay on the same origin, and CORS doesn't come into it.
- The pass-through uses a pooled `hyper` client with keep-alive to Laravel, and forwards `X-Forwarded-For` so Laravel still sees the real IP. Phase 0 adds `trustProxies(at: '127.0.0.1')` to `bootstrap/app.php`, so Laravel accepts that header only from the Rust server. Without it, every request would look like it came from loopback.
- `FOCUS_RUST_V2=off` makes Rust pass `/api/v2` through as well: a switch back to the Laravel v2 routes while they still exist (see Rollback).
- In development, Vite proxies `/api/v2` to `cargo run` on port 8001 and everything else to `php artisan serve` on 8000.

Code lives in `apps/api-rs`, a Cargo workspace inside the pnpm monorepo:

| Crate | Holds |
|---|---|
| `focus-server` | The binary: router, listener, pass-through, config, shutdown |
| `focus-laravel` | Laravel compatibility: `APP_KEY`, the encrypter, cookie prefixes, session rows, CSRF |
| `focus-security` | Rate limits, cross-site guard, session IP binding, security headers, JSON escaping, block logging |
| `focus-db` | Pools, pragmas, the writer queue, the ownership rule |
| `focus-contract` | Enums and limits generated from `app/Support/Contract.php` |
| `focus-<module>` | One crate per module moved: `focus-dashboard`, `focus-goals`, `focus-live`, … |

## No GET in v2

Every v2 call is `POST /api/v2/<module>/<operation>` with a JSON body. Each operation is declared as a **query** (reads only) or a **command** (changes data). The server, not the HTTP method, decides which limits and checks apply.

### What changes

| Today (Laravel v2) | Rust v2 | Kind | Body |
|---|---|---|---|
| `GET /dashboard/layout` | `POST /dashboard/layout/show` | query | `{}` |
| `PUT /dashboard/layout` | `POST /dashboard/layout/save` | command | `{ widgets: [{ id, hidden, size }] }` |
| `DELETE /dashboard/layout` | `POST /dashboard/layout/reset` | command | `{}` |
| `GET /dashboard/widgets/{widget}` | `POST /dashboard/widget` | query | `{ widget: "summary" }` |
| `GET /goals` | `POST /goals/list` | query | `{ status?, timeframe?, year?, cursor? }` |
| `GET /goals/progress?ids[]=` | `POST /goals/progress` | query | `{ ids: [1, 2, 3] }` (max 100) |
| `GET /live` | `POST /live/config` | query | `{}` |

Responses keep the v2 shape: `{ "data": … }`, plus `next_cursor` on lists. Errors keep the v1 conventions in [api.md](api.md) (`422` with `errors`, `401`, `403`, `404`, `419`, `429`).

### What this costs, and how it's covered

- **No HTTP caching for reads.** API responses are already `no-store` and the service worker never caches `/api`, so nothing is lost today. Repeat reads are served by the web stores.
- **Every call needs the CSRF token.** The SPA already sends `X-XSRF-TOKEN` on every request through `@focus/api-client`, so this is automatic.
- **Reads and writes look alike to proxies and logs.** The operation name is in the path (`…/show`, `…/save`), and the request log records its kind. Rate limits, usage tallies (`views` vs `changes`) and the idempotency rules use the declared kind, never the method.
- **Retries.** Queries are safe to retry. Commands that create something take an `Idempotency-Key` header, as money transactions do today, and a repeated key returns the first result.

Gained: nothing sensitive in URLs (search terms, filters and ids stay out of browser history, server logs and `Referer`), one input format (JSON) for every operation, and every v2 call is CSRF-checked.

### What must stay GET

These can't be POST because the browser makes them itself:

- Image sources (`<img src>`): task covers, wallpapers, avatars, book images. They stay on v1 until an image operation returns a short-lived signed URL.
- `GET /sanctum/csrf-cookie`: how the SPA gets its token.
- The SPA pages and built assets, and `GET /up` for health checks.
- The WebSocket handshake to Reverb (an HTTP GET upgrade).

v1 keeps its GET routes until each page has moved to v2, as [api-v2.md](api-v2.md) already requires.

## Speaking Laravel's sign-in

Laravel keeps sign-in, sign-out, registration and "keep me signed in". Rust only recognises the session Laravel created. Everything it needs is in the database and `APP_KEY`, so no call to PHP is made.

1. **Key.** Read `APP_KEY` from `apps/api/.env` (`base64:` prefix, 32 bytes). It never leaves the server and is never logged.
2. **Cookie.** The session cookie (`lovincetracker-session`) and `XSRF-TOKEN` are Laravel-encrypted. URL-decode them, base64-decode them to `{ iv, value, mac, tag }`, and check `mac = HMAC-SHA256(key, iv ‖ value)` in constant time. Then decrypt `value` with AES-256-CBC. The plaintext starts with Laravel's cookie prefix, `HMAC-SHA1(key, cookie_name ‖ "v2")` in hex followed by `|`. Check it and strip it: what's left is the 40-character session id.
3. **Session row.** `SELECT user_id, ip_address, last_activity, payload FROM sessions WHERE id = ?`. The session is valid when `last_activity ≥ now − SESSION_LIFETIME × 60`.
4. **Payload.** `SESSION_ENCRYPT=true` and `'serialization' => 'json'` are both set, so the payload is base64 of a Laravel-encrypted string whose plaintext is JSON. No PHP unserialising is needed. Read:
   - `_token`, the CSRF token;
   - `login_web_59ba36addc2b2f9401580f014c7f58ea4e30989d`, the user id (the key is `login_web_` plus `sha1` of `Illuminate\Auth\SessionGuard`), and it must equal `user_id`;
   - `access.ip` (nested as `{ "access": { "ip": … } }`), the IP the session was bound to.
5. **No valid session** returns 401. Today `@focus/api-client` answers any 401 with `onUnauthorized` (back to sign-in). Phase 1 changes this for v2 calls: on a 401 the client calls `GET /api/v1/auth/me` once. If Laravel signs in again from the remember cookie, the client retries the v2 call. Only if that also fails does it call `onUnauthorized`.

`focus-laravel` is tested against cookies and session rows produced by the real Laravel app (fixtures generated by an Artisan test helper), so a Laravel upgrade that changes the format fails CI instead of signing everyone out.

## Security: the same layers, ported

Each Laravel layer has a Rust counterpart in `focus-security`, configured from the same environment variables (`Config/protection.php` names). The Rust layers run in this order:

1. **Security headers** on every response, from the same policy as `SecurityHeaderPolicy`: the strict CSP, `nosniff`, `DENY` framing, `X-XSS-Protection: 0`, `Origin-Agent-Cluster`, the narrowed `Permissions-Policy`, `no-store` on JSON and no `Server` header. `php artisan focus:security-headers` gains a v2 operation to audit, and must pass against the Rust server.
2. **Per-IP cap** (`FOCUS_LIMIT_PER_IP`) on everything, including requests passed through to Laravel. As the front door, Rust can drop a flood before PHP starts. This uses the `governor` crate with in-memory counters.
3. **Cross-site guard.** Every v2 call is a POST, so every one is checked. Refuse `Sec-Fetch-Site: cross-site`, and any `Origin` or `Referer` outside the Sanctum stateful domains, with 403.
4. **Session** (above), then **CSRF.** Decrypt `X-XSRF-TOKEN` the same way as the cookie (or take `X-CSRF-TOKEN` as is) and compare it with `_token` in constant time, or return 419.
5. **IP binding** (`FOCUS_BIND_SESSION_TO_IP`). Compare the request IP with `access.ip`, with every loopback address counting as `loopback`. On a mismatch: delete the session row, rotate the user's `remember_token`, log `auth.ip_changed` and return 401.
6. **Account checks.** The account must be `active`, and `must_change_password` returns 403 with "Choose your own password first."
7. **Per-person limits.** `FOCUS_LIMIT_API` for every operation, plus `FOCUS_LIMIT_WRITES` for commands. Over the limit returns 429 with `Retry-After`, and logs `auth.rate_limited`.
8. **Permission.** Each operation declares one (`dashboard.view`, `goals.view`, …). Super admins pass. Everyone else needs it in their role's `permissions` JSON, exactly as `AccessControl` decides.
9. **Ownership (row-level security).** Every query on an owned table goes through `focus-db`'s `Owned` wrapper, which only accepts SQL with a bound `user_id = ?` for the signed-in person. A unit test scans the query files and fails on any owned-table query without it. Another person's id in a body returns 404, never 403.
10. **Input.** Every body is a `serde` struct with `deny_unknown_fields`, with limits from `focus-contract` (max lengths, `ids` max 100, cursor max 512), and returns 422 in the Laravel error shape. All SQL values are bound. No query is built from strings.
11. **Output.** JSON is written with `<`, `>`, `&`, `'` and `"` inside strings escaped as `<`… (a custom `serde_json` formatter), matching Laravel's `JSON_HEX_*` flags.
12. **Logging.** Blocks go to `access_events` with the same actions (`auth.blocked_client`, `auth.cross_site_blocked`, `auth.rate_limited`, `auth.ip_changed`), and usage tallies upsert on the same `tally` key, so the admin activity log shows both servers as one.

`CrossSiteTest`, `ProtectionTest`, `IsolationTest` and `SecurityHeadersTest` each get a Rust twin that runs the same cases against `focus-server`.

## Live updates

- `live.config` reads the `REVERB_*` settings and returns the same `{ enabled, key, host, port, scheme, channel }` as `LiveController` (`channel` is `users.{id}`).
- A command that changes a watched area (tasks, goals, planner, money, journal, timer) publishes `records.changed` with `{ areas }` on the private channel `users.{id}` through Reverb's Pusher-compatible HTTP API (`POST /apps/{app_id}/events`, signed with the app secret). It sends after the response, merges one message per user per request, and skips the `X-Socket-ID` that made the change, the same as `LiveUpdates`.
- Channel authorisation (`/api/broadcasting/auth`) stays in Laravel.

## Keeping the answers identical

- **Parity harness.** `scripts/parity-v2.sh` signs in a test account on a throwaway copy of the database, then sends the same inputs to the Laravel v2 route and the Rust operation and diffs the JSON (ignoring timing fields). Each operation has to match for every fixture before the web app switches to it.
- **Contract.** `php artisan focus:types` also writes `apps/api-rs/crates/focus-contract/src/generated.rs`, so enums and limits can't drift between PHP, TypeScript and Rust.
- **Tests.** `cargo test` (unit and in-process HTTP tests with `tower::ServiceExt`) plus the twins above. `pnpm test:rs` runs them, and `pnpm test:api` keeps covering Laravel.
- **Web client.** `api.v2.*` endpoints switch from `http.get(…, { version: 2 })` to `http.post('/<module>/<operation>', body, { version: 2 })`. Components don't change.

## Phases

### Phase 0: front door (no behaviour change)

- Create `apps/api-rs`, with `focus-server` passing every request through to Laravel.
- Move `php -S` to 8767 and put Rust on 8765 in `scripts/local-app.sh`, with a new `focus-rust.service`. `focus:doctor` checks for `cargo` and that the release binary is newer than its sources.
- Add `trustProxies(at: '127.0.0.1')` to Laravel, so its rate limits, IP binding and logs keep the real IP.
- Move the per-IP cap and the security headers into Rust, and keep them in Laravel too.
- Done when: the whole app works through Rust, pass-through adds ≤ 0.5 ms, and `focus:security-headers` passes.

### Phase 1: compatibility and the first operation

- Build `focus-laravel` (key, cookies, session, CSRF) with fixture tests from real Laravel output.
- Build the `focus-security` layers 3–12.
- Ship `POST /api/v2/live/config` and switch `api.v2.live` to it.
- Done when: the twins of the Laravel security tests pass, parity is clean, and the speed target is met.

### Phase 2: the existing v2 routes

- `dashboard/layout/show`, `save`, `reset`, then `goals/list` and `goals/progress`, then the 12 dashboard widgets one by one (`summary` first, as the only widget loaded eagerly).
- Once an operation has run in the installed app for two weeks without a parity diff or an error, remove its Laravel v2 route in its own commit.

### Phase 3: module by module out of v1

In order of how often the app calls them: tasks and task notes, planner (time blocks, schedules), goals (writes), journal, money, then the rest. For each module:

1. Design its v2 operations (queries and commands, with bodies).
2. Port them, with parity and security twins.
3. Switch the web pages to them.
4. Remove the v1 routes and tests once no page calls them.

### What stays in PHP

This is the "some PHP" part:

- Sign-in, sign-out, registration and the remember cookie.
- Admin (`/api/v1/admin`).
- Broadcasting auth.
- The scheduler and queue workers (daily reports, journal drafts, recurring money, suggestions, backups, usage pruning).
- Artisan commands, migrations and the Contract.

Laravel stays the owner of the database schema. Rust never runs migrations.

## Rollback

- **Per deployment:** `FOCUS_RUST_V2=off` in `apps/api/.env`, then `pnpm app:update`. Rust passes `/api/v2` through to Laravel, which serves the old routes for every operation whose Laravel route hasn't been removed yet.
- **Per operation:** `FOCUS_RUST_SKIP=dashboard.widget,goals.list` passes just those through. For the seven operations that replace existing Laravel v2 routes, Rust translates the POST back to the old GET or PUT call, so the web app keeps working unchanged.
- **Whole layer:** stop `focus-rust.service` and move `php -S` back to 8765 (`scripts/local-app.sh rollback-rust`).

## Risks

| Risk | Guard |
|---|---|
| Laravel changes its cookie or session format | `focus-laravel` fixture tests regenerate from the real app in CI, and the Laravel version is pinned in `composer.lock` |
| Both servers write to SQLite at once | WAL, `busy_timeout`, a single Rust writer, short transactions |
| A Rust query forgets the owner | The `Owned` wrapper, the query-scan test, and the `IsolationTest` twin |
| The two sides drift on responses | Parity harness, and the generated contract in all three languages |
| Rate-limit counters split across two servers | Rust enforces the per-IP cap for everything, as the front door. Per-person limits count v1 in Laravel and v2 in Rust, each at the configured number |
| Harder install | One release binary, built by `pnpm app:update`, checked by `focus:doctor` |
