# Access

Who can use the app and what they can do in it.

- Owns `roles` (each a named list of permissions), `access_events` (the activity log) and `access_settings` (the sign-up rule), and adds `role_id` and the `role` relation to users.
- `AccessControl` answers every permission check. A name with a dot (`tasks.view`) is a permission and goes to the user's role; the super admin role has all of them. Names without a dot stay with the policies, so **no role, the super admin included, can open another person's records**.
- Routes ask for permissions with `can:tasks.log_work`, or `module:tasks`, which maps GET, POST, PUT/PATCH and DELETE to `view`, `create`, `update` and `delete`. `PermissionTest` fails when a route has neither.
- `/api/v1/admin` manages accounts, roles, sign-ups and reads the log. It returns account details only: name, email, status, role and last sign-in.
- You can only manage people, and give roles and permissions, within your own access. Nobody manages their own account here, and one active super admin always remains.
- New and reset accounts get a temporary password, shown once, and must choose their own before doing anything else.
- `php artisan focus:super-admin {email}` gives an existing account full access if nobody can sign in as super admin.

Depends on Users.
