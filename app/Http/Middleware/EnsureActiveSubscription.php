<?php

namespace App\Http\Middleware;

use App\Actions\Billing\SubscriptionManager;
use App\Data\CurrentTenant;
use App\Models\Subscription;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Delinquency control for the clinic area (phase 4): when the clinic has no
 * access (trial over, payment overdue past the grace period, suspended or
 * expired), every tenant page redirects to the billing page, which stays
 * reachable so the owner can pay. Data is kept; nothing is deleted.
 * Runs after EnsureTeamMembership, which sets the tenant.
 */
class EnsureActiveSubscription
{
    public function __construct(private SubscriptionManager $subscriptions) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $team = app(CurrentTenant::class)->get();

        if (! Subscription::enforced() || $team === null || $request->routeIs('billing.*')) {
            return $next($request);
        }

        if ($this->subscriptions->for($team)->hasAccess()) {
            return $next($request);
        }

        return redirect()
            ->route('billing.index', ['current_team' => $team->slug])
            ->with('billing_notice', __('Your subscription is not active. Choose a plan to keep using Belivya. Your data is safe.'));
    }
}
