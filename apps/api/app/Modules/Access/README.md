# Access

Who can use the app and what they can do in it.

- Owns `roles` (each a named list of permissions), `access_events` (the activity log, including resource use) and `access_settings` (the sign-up rule), and adds `role_id` and the `role` relation to users.
- `AccessControl` answers every permission check. A name with a dot (`tasks.view`) is a permission and goes to the user's role; the super admin role has all of them. Names without a dot stay with the policies, so **no role, the super admin included, can open another person's records**.
- Routes ask for permissions with `can:tasks.log_work`, or `module:tasks`, which maps GET, POST, PUT/PATCH and DELETE to `view`, `create`, `update` and `delete`. `PermissionTest` fails when a route has neither.
- `access_events` keeps sign-ins, failed attempts, password changes and every account, role and sign-up change, with who did it, their role then, IP address and device. An attempt with an unknown email is logged without that email.
- Resource use lives in `access_events` too: one `usage` entry per person, day, area, address and device counts how often that part of the app was viewed or changed. It never holds titles or contents, and usage entries are pruned after 90 days.
- `/api/v1/admin` manages accounts, roles, sign-ups and reads the log. It returns account details only: name, email, status, role, sign-ins, open sessions and resource counts.
- You can only manage people, and give roles and permissions, within your own access. Nobody manages their own account here.
- There is one super admin. Nobody can delete, suspend, edit or reset that account, or give its role to another one; database triggers on `users` refuse it too. They disappear if a later migration rebuilds that table, and `UserManagementTest` fails when they do.
- New and reset accounts get a temporary password, shown once, and must choose their own before doing anything else.
- `php artisan focus:super-admin {email}` makes an existing account the super admin, only while there is none.

## Protection against bots and stolen sessions

Limits and switches live in `Config/protection.php` (read as `config('protection.*')`), each with a `FOCUS_*` env override.

- **Rate limits per address.** Every `/api` request counts against `per-ip` (600 a minute per IP). Signed-in routes also use `api`: 180 a minute per person, plus 60 writes (POST, PUT, PATCH, DELETE) a minute. Sign-in is 10 a minute per IP. Sign-up is 5 a minute and 30 a day. All limits are defined with `RateLimiter::for` in `AccessServiceProvider`. Going over returns 429 with `Retry-After`.
- **Failed sign-ins.** `LoginRequest` counts failures three ways: 5 a minute per email and IP, 20 per 15 minutes per IP across any emails (password spraying), and 20 an hour per account from any IP (a botnet guessing one password). The lockout answers 429 with `Retry-After`. Only a successful sign-in clears the email and account counters. The per-IP counter runs its course.
- **Scripted clients.** The `humans` middleware on sign-in, sign-up and the sign-up rule refuses requests with no user agent, or with a known tool or headless browser agent (curl, python-requests, Go, Java, HeadlessChrome, sqlmap…), with 403. `FOCUS_BLOCK_SCRIPTED_CLIENTS=false` turns it off. This stops lazy bots only, since a user agent is easy to fake. The rate limits do the real work.
- **Sessions are tied to the IP they signed in from.** On sign-in, `SessionAddress` stores the IP in the session. `BindSessionToAddress` signs out any request that brings the same session cookie from another IP: it invalidates the session, rotates the remember token and answers 401. 127.0.0.1, ::1 and other loopback addresses count as one, so the installed app at `http://localhost:8765` is unaffected. Mobile networks change IPs often, so turn it off with `FOCUS_BIND_SESSION_TO_IP=false`. A stolen "keep me signed in" cookie used alone still starts a new session. That session is bound to its own IP.
- **Row-level security.** SQLite has no RLS, so the app enforces it instead. Every model with a `user_id` (except `access_events`) uses `OwnedByUser`. While an `/api` request is handled, `ScopeRowsToOwner` sets the signed-in person, and `OwnerScope` then adds `user_id = them` to every read, update and delete of those models. Creating or saving a row for someone else throws. A forgotten `whereBelongsTo` can't leak rows, and another person's id in a URL is a 404. Console commands, queued jobs and tests outside a request are unscoped. Use `OwnerScope::bypass()` for deliberate cross-account work. The policies and `whereBelongsTo` stay as the first check.
- **SQL injection.** Queries go through Eloquent or the query builder with bound values. Raw fragments hold only code constants. Sort columns and directions come from a whitelist in the form request and again in the controller, and `Like::any` refuses anything that isn't a plain column name. `ProtectionTest` sends injection strings through search and sort.
- **CSRF.** Sanctum's stateful API checks the `X-XSRF-TOKEN` header against the session on every POST, PUT, PATCH and DELETE and answers 419 without it. The session cookie is HttpOnly and `SameSite=Lax`. `RejectCrossSiteWrites` adds a second layer: a write with `Sec-Fetch-Site: cross-site`, or an `Origin` or `Referer` outside `sanctum.stateful`, gets 403 before it reaches a controller. Requests with neither header get no session, so they can't use anyone's sign-in. `CrossSiteTest` runs with CSRF checking switched on.
- **XSS.** Text is stored as typed and escaped where it is shown. Vue bindings escape, and a web test (`src/__tests__/html-sinks.test.ts`) fails on `v-html`, `innerHTML`, `insertAdjacentHTML`, `eval`, `new Function`, `javascript:` URLs and similar sinks in the web app and the shared packages. API JSON is encoded with `JSON_HEX_TAG`, `JSON_HEX_AMP`, `JSON_HEX_APOS` and `JSON_HEX_QUOT`, so no response carries a raw `<`, `>`, `&` or quote, and `nosniff` stops a browser from reading it as HTML. Links accept only `http` and `https`. Uploads accept only JPEG, PNG and WebP and are re-encoded. In production a strict Content-Security-Policy (`script-src 'self'`, `object-src 'none'`, `frame-ancestors 'none'`) blocks inline and foreign scripts.
- **Security headers.** `SecurityHeaderPolicy` defines the headers once, and the `SecurityHeaders` middleware sends them on every response:
  - `nosniff`, `X-Frame-Options: DENY`, `X-XSS-Protection: 0`, `Referrer-Policy: same-origin` and `Origin-Agent-Cluster`.
  - Same-origin `Cross-Origin-Opener-Policy` and `Cross-Origin-Resource-Policy`.
  - A `Permissions-Policy` that allows only fullscreen and clipboard writes.
  - `no-store` on API JSON.
  - The strict CSP in production and HSTS over HTTPS.
  - No `X-Powered-By` or `Server` header.

  `php artisan focus:security-headers [url]` requests the running app (APP_URL by default) and checks every header, CSP directive and cookie flag. It exits non-zero on any failure. `SecurityHeadersTest` runs the same audit on guest, signed-in, error and health responses.
- **Logged blocks.** Blocked clients (`auth.blocked_client`), cross-site writes (`auth.cross_site_blocked`), rate limits (`auth.rate_limited`) and IP changes (`auth.ip_changed`) go to `access_events` under Sign-ins, along with the existing `auth.failed` and `auth.locked_out`. Each kind is logged once per IP (and person) every 10 minutes, so a flood can't fill the log.
- No password-reset-by-email endpoint exists. Admin resets sit behind sign-in and the write limit, and changing your own password is limited to 6 a minute.

Depends on Users.
