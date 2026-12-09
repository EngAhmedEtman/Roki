<?php

namespace App\Providers;

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsStaff;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Preserve the existing per-file PDF limit when uploading through Livewire.
        config([
            'livewire.temporary_file_upload.disk' => 'local',
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:20480'],
        ]);
        // Date columns are stored as "Y-m-d 00:00:00"; a plain whereBetween with "Y-m-d" drops the last day.
        Builder::macro('whereDateBetween', function (string $column, array $range) {
            [$from, $to] = array_values($range);

            return $this->where($column, '>=', substr((string) $from, 0, 10))->where($column, '<=', substr((string) $to, 0, 10).' 23:59:59');
        });
        Gate::before(function ($user, $ability) {
            if (! $user->isActive()) {
                return false;
            }
            if ($user->role?->key === 'owner') {
                return true;
            }
            // Viewing another employee's order: hide every action on it.
            if (request()->attributes->get('order_view_only') && in_array($ability, ['orders.edit', 'orders.status', 'orders.payments', 'orders.archive', 'orders.revert_delivery'], true)) {
                return false;
            }
            if (in_array($ability, config('permissions.all'), true)) {
                $permissions = $user->role?->permissions ?? [];

                return in_array($ability, $permissions, true)
                    || (in_array($ability, ['simple_orders.view', 'simple_orders.create', 'simple_orders.status'], true) && in_array('simple_orders.manage', $permissions, true));
            }

            return null;
        });
        foreach ([Login::class, Logout::class, Failed::class] as $event) {
            Event::listen($event, function ($event) {
                if ($event instanceof Login) {
                    $event->user->forceFill(['last_login_at' => now()])->save();
                }
                ActivityLogger::log('auth.'.class_basename($event), $event->user, ['email' => $event->credentials['email'] ?? $event->user?->email]);
            });
        }
        Livewire::addPersistentMiddleware([
            EnsureUserIsStaff::class,
            EnsureUserIsActive::class,
        ]);
        // Force HTTPS in production (handles reverse proxy / load balancer)
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }

        // Dynamically set the root URL from the request so that
        // asset(), url(), Storage::url() all generate the correct domain
        // instead of the APP_URL value (which may still be localhost).
        if (request()->getHost() !== 'localhost') {
            $scheme = request()->isSecure() ? 'https' : 'http';
            URL::forceRootUrl($scheme.'://'.request()->getHttpHost());
        }
    }
}
