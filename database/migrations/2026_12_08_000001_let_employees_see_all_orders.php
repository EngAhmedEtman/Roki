<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach (Role::whereIn('key', ['employee', 'partner'])->get() as $role) {
            $permissions = $role->permissions ?? [];
            if (! in_array('orders.view_all', $permissions, true)) {
                $role->forceFill(['permissions' => array_values(array_merge($permissions, ['orders.view_all']))])->save();
            }
        }
    }

    public function down(): void
    {
        foreach (Role::all() as $role) {
            $role->forceFill(['permissions' => array_values(array_diff($role->permissions ?? [], ['orders.view_all']))])->save();
        }
    }
};
