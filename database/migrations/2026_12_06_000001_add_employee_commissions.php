<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $t) {
            // none | fixed (value in cents per order) | percent (value in basis points of the order value after discount, without shipping)
            $t->string('commission_type', 20)->default('none');
            $t->unsignedInteger('commission_value')->default(0);
            // delivery | biweekly | monthly — when an earned commission becomes payable
            $t->string('commission_schedule', 20)->default('monthly');
        });
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->foreignId('sales_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $t->unsignedInteger('commission_cents')->nullable();
            $t->index(['sales_employee_id', 'delivered_on']);
        });

        // Orders created by a user linked to an employee belong to that employee.
        $owners = DB::table('customer_order_revisions')
            ->join('employees', 'employees.user_id', '=', 'customer_order_revisions.user_id')
            ->where('customer_order_revisions.version', 1)
            ->pluck('employees.id', 'customer_order_revisions.customer_order_id');
        foreach ($owners as $order => $employee) {
            DB::table('customer_orders')->where('id', $order)->whereNull('sales_employee_id')->update(['sales_employee_id' => $employee]);
        }
    }

    public function down(): void
    {
        Schema::table('customer_orders', function (Blueprint $t) {
            $t->dropIndex(['sales_employee_id', 'delivered_on']);
            $t->dropConstrainedForeignId('sales_employee_id');
            $t->dropColumn('commission_cents');
        });
        Schema::table('employees', function (Blueprint $t) {
            $t->dropColumn(['commission_type', 'commission_value', 'commission_schedule']);
        });
    }
};
