<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'role_id', 'phone', 'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function employee()
    {
        return $this->hasOne(Employee::class);
    }

    /** Accounts a user may record customer money into: employees see company accounts and their own custody, never balances. */
    public function canReceiveInto(Account $account): bool
    {
        if (! $this->restrictToOwnCustody()) {
            return true;
        }

        return $account->is_active && $account->type !== 'courier' && ($account->employee_id === null || $account->employee_id === $this->employee?->id);
    }

    /** Employees see only the orders they took or deliver, unless allowed to see all orders. */
    public function seesOnlyOwnOrders(): bool
    {
        return $this->restrictToOwnCustody() && ! $this->can('orders.view_all');
    }

    /** Whether the user may act on (edit, pay, change status of) this order, not only view it. */
    public function worksOnOrder(\App\Models\CustomerOrder $order): bool
    {
        if (! $this->restrictToOwnCustody()) {
            return true;
        }
        $mine = $this->employee?->id;

        return $mine !== null && ($order->sales_employee_id === $mine || $order->delivery_employee_id === $mine);
    }

    public function restrictToOwnCustody(): bool
    {
        return ($this->role?->key === 'employee' || $this->can('custody.own')) && ! $this->can('accounts.view');
    }

    public function partner()
    {
        return $this->hasOne(Partner::class);
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }
}
