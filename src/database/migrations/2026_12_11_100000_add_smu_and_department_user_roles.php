<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// Two user type roles beside the admin and department roles (see App\Models\Role): SMU user and Department
// user. Users who are not admins and were given departments before this are SMU staff, so they become SMU
// users and keep their departments and initiatives as they are.
return new class extends Migration
{
    private const TYPES = ['smu-user', 'department-user'];

    public function up(): void
    {
        foreach (self::TYPES as $name) {
            if (! DB::table('roles')->where('name', $name)->where('guard_name', 'web')->exists()) {
                DB::table('roles')->insert(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    
        $smu = DB::table('roles')->where('name', 'smu-user')->where('guard_name', 'web')->value('id');
        $userModel = 'App\\Models\\User';

        $withDepartments = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $userModel)
            ->whereNotNull('roles.department_id')
            ->distinct()
            ->pluck('model_has_roles.model_id');

        $typed = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $userModel)
            ->whereIn('roles.name', ['admin', ...self::TYPES])
            ->distinct()
            ->pluck('model_has_roles.model_id');

        foreach ($withDepartments->diff($typed) as $userId) {
            DB::table('model_has_roles')->insert(['role_id' => $smu, 'model_type' => $userModel, 'model_id' => $userId]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('roles')->whereIn('name', self::TYPES)->where('guard_name', 'web')->pluck('id');

        DB::table('model_has_roles')->whereIn('role_id', $ids)->delete();
        DB::table('roles')->whereIn('id', $ids)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
