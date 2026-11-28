<?php

namespace App\Http\Controllers;

use App\Actions\Billing\SubscriptionManager;
use App\Enums\SubscriptionStatus;
use App\Models\Team;
use App\Services\MercadoPago\MercadoPagoException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Where Mercado Pago sends the owner back after checkout. The query string
 * is NOT trusted: if it names this clinic's subscription, the server reads
 * the subscription from the Mercado Pago API and applies what the API says;
 * otherwise it waits for the webhook. Either way the page only reports the
 * state stored on the server.
 */
class BillingReturnController extends Controller
{
    public function __invoke(Request $request, Team $current_team, SubscriptionManager $subscriptions): RedirectResponse
    {
        Gate::authorize('update', $current_team);

        $subscription = $subscriptions->for($current_team);
        $returnedId = (string) $request->query('preapproval_id', '');

        if ($returnedId !== '' && hash_equals((string) $subscription->provider_subscription_id, $returnedId)) {
            try {
                $subscription = $subscriptions->syncFromProvider($returnedId) ?? $subscription;
            } catch (MercadoPagoException) {
                // The webhook will bring the confirmation.
            }
        }

        $message = $subscription->status === SubscriptionStatus::Active
            ? __('Payment confirmed by Mercado Pago. Your subscription is active.')
            : __('We are waiting for Mercado Pago to confirm your payment. This page updates as soon as it does.');

        return redirect()
            ->route('billing.index', ['current_team' => $current_team->slug])
            ->with('billing_notice', $message);
    }
}
