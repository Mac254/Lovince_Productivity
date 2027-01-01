# Security

## Authentication and sessions

- Laravel Sanctum stateful (cookie) authentication. The SPA is first-party: requests are stateful when their `Origin`/`Referer` matches the host serving the app (`Sanctum::currentRequestHost()`), or a host in `SANCTUM_STATEFUL_DOMAINS`.
- Login requests without a first-party origin get `403` — there is no token login.
- Passwords hashed with bcrypt. Passwords need 12+ characters, mixed case and a number.
- People can sign up at `/register`. The super admin chooses whether sign-ups are closed, need approval (the default) or are open. Sign-ups are throttled per IP (5/min, 30/day) and always get the Member role.
- Accounts an administrator creates or resets get a temporary password, shown once, and can’t do anything until it is replaced. Suspending an account, resetting its password or changing its email ends its sessions everywhere.
- Login is throttled per email+IP (5 failures/min) and per IP (10/min). Sessions are regenerated on login and invalidated with a fresh CSRF token on logout.
- Session cookies are HTTP-only, `SameSite=Lax`, encrypted at rest, and `Secure` when `SESSION_SECURE_COOKIE=true`.
- “Keep me signed in” uses Laravel’s encrypted, HTTP-only remember cookie for `FOCUS_REMEMBER_DAYS` (default 30), renewed whenever it restores a session; logout clears it and rotates the user’s remember token.

## Authorization and data isolation

- Two separate checks: the role’s permission says whether someone may use a feature, and the owner check says whose records they reach. The super admin passes every permission but never the owner check, so administrators see accounts (name, email, status, role, sign-ins with IP address and device, and how often each area was used) and never anyone’s records.
- An administrator can’t manage, or hand out, more access than their own, and can’t change their own account from the admin pages. There is one super admin: nobody can delete, suspend, edit or reset that account or give its role to someone else, and database triggers enforce the same.
- `IsolationTest` fills an account in every table and checks every route as another member, an administrator and the super admin. It fails when a new table or route isn’t covered.
- Unsent offline changes, the timer and unsaved settings belong to the account that made them; the app drops them when someone else signs in on the same browser.
- Lists are built from `whereBelongsTo($user)`; single records go through `TaskPolicy` / `GoalPolicy`, which respond **404** for records you don’t own.
- Update requests authorize before validating, so other users’ records can’t be probed through validation messages.
- `user_id` is never fillable; `goal_id` must reference one of your goals.
- Feature tests cover cross-user reads, updates and deletes.

## Input and output

- Every request validated with Form Requests: enums, `Y-m-d` dates, lengths, date ordering.
- Eloquent / bound parameters only; raw SQL fragments are built from enum constants, never input.
- The frontend renders user text with interpolation; `v-html` fails lint.

## Browser

- CSRF protection on all writes (`X-XSRF-TOKEN`).
- Headers on every response, defined once in `SecurityHeaderPolicy`: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `X-XSS-Protection: 0`, `Referrer-Policy: same-origin`, `Origin-Agent-Cluster`, same-origin `Cross-Origin-Opener-Policy` and `Cross-Origin-Resource-Policy`, and a `Permissions-Policy` that allows only fullscreen and clipboard writes. API JSON is sent `no-store`. `X-Powered-By` and `Server` are removed.
- `php artisan focus:security-headers [url]` audits a running copy's headers, CSP and cookie flags, and exits non-zero on a failure.
- Production adds a strict `Content-Security-Policy` (self-only scripts, fonts, connections; no framing) and HSTS over HTTPS.
- Fonts and icons are bundled — no third-party requests. `noindex` and `robots.txt` keep the app out of search engines.
- No secrets in frontend environment variables; the SPA has none.

## Operations checklist

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true`.
- Web root `apps/api/public`; run `pnpm build`, then `php artisan config:cache route:cache`.
- `.env` is never committed; `.env.example` holds placeholders only.
- Back up the database (for SQLite, `apps/api/database/database.sqlite`) and test a restore.
- Keep dependencies updated (`composer audit`, `pnpm audit`). `.npmrc` disables install scripts.
