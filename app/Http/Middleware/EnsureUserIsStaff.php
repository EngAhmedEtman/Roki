<?php

namespace App\Http\Middleware;

use App\Models\CustomerOrder;
use Closure;
use Illuminate\Http\Request;

class EnsureUserIsStaff
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->isActive() && $request->user()?->role_id, 403);
        abort_if($request->user()->employee && ! $request->user()->employee->is_active, 403);
        abort_if($request->user()->restrictToOwnCustody() && ! $request->user()->employee, 403);
        if ($request->user()->restrictToOwnCustody()) {
            $order = $request->route('order');
            if ($order instanceof CustomerOrder) {
                abort_unless($order->delivery_employee_id === $request->user()->employee?->id, 403);
            }
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
