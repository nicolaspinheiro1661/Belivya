<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Platform admin panel guard (phase 5): only users flagged as platform
 * admins (set with `php artisan belivya:make-admin`) get in; everyone else
 * receives a 404, so the panel's existence is not revealed. In production
 * the admin must have two-factor authentication enabled.
 */
class EnsurePlatformAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user !== null && $user->is_platform_admin, 404);

        if (config('belivya.admin.require_two_factor') && $user->two_factor_confirmed_at === null) {
            return redirect()
                ->route('security.edit')
                ->with('status', __('Enable two-factor authentication to use the Belivya admin panel.'));
        }

        return $next($request);
    }
}
