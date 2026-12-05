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
            if ($order instanceof CustomerOrder && ! $request->user()->worksOnOrder($order)) {
                // Someone else's order: view only (when allowed to see all orders), never edit or act on it.
                $viewing = $request->isMethod('GET') && in_array($request->route()?->getName(), ['admin.orders.show', 'admin.orders.files.download', 'admin.orders.files.preview'], true);
                abort_unless($viewing && $request->user()->can('orders.view_all'), 403);
                $request->attributes->set('order_view_only', true);
            }
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
