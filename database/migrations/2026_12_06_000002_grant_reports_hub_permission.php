<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Roles that can open any report also get the new reports hub page. */
    public function up(): void
    {
        $reports = ['reports.daily', 'reports.profit', 'reports.partners', 'courier.view', 'inventory.view_costs', 'custody.manage', 'suppliers.view', 'salaries.pay'];
        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            if (array_intersect($reports, $permissions) && ! in_array('reports.view', $permissions, true)) {
                $permissions[] = 'reports.view';
                DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($permissions))]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->get(['id', 'permissions']) as $role) {
            $permissions = array_values(array_diff(json_decode((string) $role->permissions, true) ?: [], ['reports.view']));
            DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
