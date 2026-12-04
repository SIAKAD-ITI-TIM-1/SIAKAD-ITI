<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PermissionGate;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        // Sign-in is limited per client and per identifier. One bucket alone is
        // wrong for this campus: every student behind the same NAT would share six
        // attempts a minute, while a distributed guess against one NIM would not be
        // slowed down at all.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(6)->by($request->ip()),
            Limit::perMinute(6)->by(Str::lower((string) $request->input('username'))),
        ]);

        // Authorization asks for a permission code from now on, never for a role name
        // (CR-2026-10 Paket A). The answer comes from `role_permission` on every request,
        // so the matrix an admin edits takes effect without a deploy or a restart.
        //
        // Only dotted names are permission codes: every code in the catalogue has a dot
        // (`krs.submit`, `rbac.roles.manage`). Anything else — a policy ability from a
        // future module — is left unanswered here, so a policy still gets to decide it.
        Gate::before(function (?User $user, string $ability): ?bool {
            if ($user === null || ! str_contains($ability, '.')) {
                return null;
            }

            $matrix = app(PermissionGate::class);

            // CR-2026-10 §9 decision 1: SUPERADMIN arranges authority and nothing else.
            // It may open a code under `rbac.` that the matrix has not seeded yet, and it
            // is still refused an academic code it does not hold.
            if (str_starts_with($ability, 'rbac.') && $matrix->holdsRole($user, 'SUPERADMIN')) {
                return true;
            }

            return $matrix->allows($user, $ability);
        });
    }
}
