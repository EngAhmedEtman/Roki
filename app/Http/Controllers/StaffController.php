<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CustomerOrder;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffController extends Controller
{
    public function users()
    {
        return view('admin.staff.users', [
            'users' => User::with('role')->orderByDesc('is_active')->orderBy('name')->get(),
            'roles' => Role::all(),
            'employees' => Employee::orderBy('name')->get(['id', 'name', 'user_id']),
            'partners' => Partner::orderBy('id')->get(['id', 'name', 'user_id']),
        ]);
    }

    public function saveUser(Request $request, ?User $user = null)
    {
        $data = $request->validate(['name' => 'required|string|max:200', 'email' => ['required', 'email', Rule::unique('users')->ignore($user?->id)], 'phone' => 'nullable|string|max:30', 'role_id' => 'required|exists:roles,id', 'is_active' => 'required|boolean', 'password' => [$user ? 'nullable' : 'required', 'string', 'min:10'], 'employee_id' => 'nullable|exists:employees,id', 'partner_id' => 'nullable|exists:partners,id']);
        DB::transaction(function () use ($request, $user, $data) {
            $owners = User::whereHas('role', fn ($q) => $q->where('key', 'owner'))->where('is_active', true)->lockForUpdate()->get();
            $role = Role::findOrFail($data['role_id']);
            if ($user && (($user->id === $request->user()->id && (! $data['is_active'] || ($user->role?->key === 'owner' && $role->key !== 'owner'))) || ($owners->contains('id', $user->id) && $owners->count() === 1 && (! $data['is_active'] || $role->key !== 'owner')))) {
                throw ValidationException::withMessages(['role_id' => 'لا يمكن إيقاف نفسك أو إزالة آخر مالك.']);
            }
            $before = $user?->only(['name', 'email', 'role_id', 'is_active', 'phone']) ?? [];
            $user ??= new User;
            $values = collect($data)->except(['employee_id', 'partner_id'])->all();
            if (empty($values['password'])) {
                unset($values['password']);
            }
            $user->fill($values)->save();
            foreach (['employee_id' => Employee::class, 'partner_id' => Partner::class] as $field => $model) {
                if (array_key_exists($field, $data)) {
                    $model::where('user_id', $user->id)->update(['user_id' => null]);
                    if ($data[$field]) {
                        $linked = $model::findOrFail($data[$field]);
                        if ($linked->user_id && $linked->user_id !== $user->id) {
                            throw ValidationException::withMessages([$field => 'الحساب ده مربوط بمستخدم تاني بالفعل.']);
                        }
                        $linked->update(['user_id' => $user->id]);
                    }
                }
            }
            ActivityLogger::log('users.saved', $user, ['before' => $before, 'after' => $user->only(['name', 'email', 'role_id', 'is_active', 'phone'])]);
        });

        return back()->with('success', 'تم حفظ المستخدم.');
    }

    public function roles()
    {
        return view('admin.staff.roles', ['roles' => Role::all()]);
    }

    public function saveRole(Request $request, Role $role)
    {
        abort_if($role->key === 'owner', 403);
        $data = $request->validate(['permissions' => 'sometimes|array', 'permissions.*' => ['string', Rule::in(config('permissions.all'))]]);
        DB::transaction(function () use ($role, $data) {
            $before = $role->permissions;
            $role->update(['permissions' => $data['permissions'] ?? []]);
            ActivityLogger::log('roles.updated', $role, ['before' => $before, 'after' => $role->permissions]);
        });

        return back()->with('success', 'تم تحديث الصلاحيات.');
    }

    public function activity(Request $request)
    {
        $filters = $request->validate(['user_id' => 'nullable|integer', 'action' => 'nullable|string|max:100', 'date' => 'nullable|date_format:Y-m-d']);
        $query = ActivityLog::with('user')->latest('id');
        foreach ($filters as $key => $value) {
            if ($value) {
                $key === 'date' ? $query->whereDate('created_at', $value) : $query->where($key, $value);
            }
        }

        return view('admin.staff.activity', [
            'logs' => $query->paginate(40)->withQueryString(),
            'users' => User::orderBy('name')->pluck('name', 'id'),
            'actions' => ActivityLog::query()->distinct()->orderBy('action')->pluck('action', 'action'),
        ]);
    }

    public function search(Request $request)
    {
        $data = $request->validate(['q' => 'required|string|min:2|max:100']);
        $q = $data['q'];
        $query = CustomerOrder::query();
        if (! $request->user()->can('accounts.view')) {
            $query->where('delivery_employee_id', $request->user()->employee?->id ?? 0);
        }
        $orders = $query->where(fn ($b) => $b->where('customer_name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")->orWhere('aramex_code', 'like', "%$q%")->orWhere('id', (int) preg_replace('/\D/', '', $q)))->limit(8)->get();

        return response()->json($orders->map(fn ($o) => ['code' => $o->code, 'name' => $o->customer_name, 'url' => route('admin.orders.show', $o)]));
    }
}
