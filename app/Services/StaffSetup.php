<?php

namespace App\Services;

use App\Models\Role;

class StaffSetup
{
    public function roles(): void
    {
        $all = config('permissions.all');
        $accountant = ['dashboard.view', 'dashboard.finance', 'orders.view', 'orders.view_costs', 'orders.payments', 'customers.view', 'courier.view', 'courier.settle', 'accounts.view', 'transactions.view', 'transactions.reverse', 'expenses.create', 'income.create', 'transfers.create', 'employees.view', 'salaries.pay', 'inventory.view', 'inventory.view_costs', 'inventory.purchase', 'inventory.transfer', 'suppliers.view', 'suppliers.pay', 'custody.manage', 'reports.view', 'reports.daily', 'reports.export'];
        $employee = ['dashboard.view', 'orders.view', 'orders.view_all', 'orders.create', 'orders.edit', 'orders.status', 'orders.payments', 'customers.view', 'inventory.view', 'custody.own', 'site.designs', 'site.messages', 'site.print_studio'];
        foreach (['owner' => ['المالك', $all], 'partner' => ['شريك', array_values(array_diff($all, ['users.manage', 'orders.edit_costs', 'periods.unlock', 'courier.reverse', 'orders.revert_delivery', 'custody.own']))], 'accountant' => ['محاسب', $accountant], 'employee' => ['موظف', $employee]] as $key => [$name, $permissions]) {
            Role::firstOrCreate(['key' => $key], ['name' => $name, 'permissions' => $permissions, 'is_system' => true]);
        }
    }
}
