<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * `/admin` is for super admins only (§11); everyone else gets a 404. On the live site a
 * password alone is not enough for it: the account needs two-factor codes or a passkey.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->is_super_admin, 404);

        if (app()->isProduction() && ! $this->hasSecondFactor($request->user())) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('ui.admin.second_factor_needed')]);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }

    private function hasSecondFactor(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null || $user->passkeys()->exists();
    }
}
