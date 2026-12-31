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

Depends on Users.
