<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TRIGGERS = ['super_admin_not_deleted', 'super_admin_not_demoted', 'super_admin_not_given', 'super_admin_not_added'];

    public function up(): void
    {
        $role = "(SELECT id FROM roles WHERE key = 'super_admin')";
        $taken = "EXISTS (SELECT 1 FROM users WHERE role_id = {$role} AND id <> NEW.id)";

        DB::unprepared("CREATE TRIGGER super_admin_not_deleted BEFORE DELETE ON users
            WHEN OLD.role_id = {$role}
            BEGIN SELECT RAISE(ABORT, 'The super admin cannot be deleted.'); END");
        DB::unprepared("CREATE TRIGGER super_admin_not_demoted BEFORE UPDATE OF role_id, status ON users
            WHEN OLD.role_id = {$role} AND (NEW.role_id IS NOT OLD.role_id OR NEW.status <> 'active')
            BEGIN SELECT RAISE(ABORT, 'The super admin cannot be suspended or given another role.'); END");
        DB::unprepared("CREATE TRIGGER super_admin_not_given BEFORE UPDATE OF role_id ON users
            WHEN NEW.role_id = {$role} AND OLD.role_id IS NOT NEW.role_id AND {$taken}
            BEGIN SELECT RAISE(ABORT, 'There is already a super admin.'); END");
        DB::unprepared("CREATE TRIGGER super_admin_not_added BEFORE INSERT ON users
            WHEN NEW.role_id = {$role} AND EXISTS (SELECT 1 FROM users WHERE role_id = {$role})
            BEGIN SELECT RAISE(ABORT, 'There is already a super admin.'); END");
    }

    public function down(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
    }
};
