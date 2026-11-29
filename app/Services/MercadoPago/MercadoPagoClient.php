<?php

namespace App\Services\MercadoPago;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Mercado Pago subscriptions ("preapproval") REST client. Every state that
 * matters (subscription authorized, charge approved) is read from this API
 * on the server; the browser's return from checkout is never trusted.
 *
 * @see https://www.mercadopago.com.br/developers/pt/reference/subscriptions/_preapproval/post
 */
class MercadoPagoClient
{
    /**
     * Create a pending recurring subscription and return Mercado Pago's
     * answer, including the "init_point" checkout URL.
     *
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    public function createSubscription(string $reason, string $externalReference, string $payerEmail, int $amountMinor, string $backUrl): array
    {
        return $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post('/preapproval', [
                'reason' => $reason,
                'external_reference' => $externalReference,
                'payer_email' => $payerEmail,
                'back_url' => $backUrl,
                'status' => 'pending',
                'auto_recurring' => [
                    'frequency' => 1,
                    'frequency_type' => 'months',
                    'transaction_amount' => round($amountMinor / 100, 2),
                    'currency_id' => 'BRL',
                ],
            ]));
    }

    /**
     * Checkout Pro preference for a one-time charge (the setup fee).
     *
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    public function createPreference(string $title, int $amountMinor, string $externalReference, string $payerEmail, string $returnUrl, string $notificationUrl): array
    {
        return $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['X-Idempotency-Key' => (string) Str::uuid()])
            ->post('/checkout/preferences', [
                'items' => [[
                    'title' => $title,
                    'quantity' => 1,
                    'currency_id' => 'BRL',
                    'unit_price' => round($amountMinor / 100, 2),
                ]],
                'external_reference' => $externalReference,
                'payer' => ['email' => $payerEmail],
                'back_urls' => ['success' => $returnUrl, 'pending' => $returnUrl, 'failure' => $returnUrl],
                'auto_return' => 'approved',
                'notification_url' => $notificationUrl,
                'statement_descriptor' => 'BELIVYA',
            ]));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    public function getSubscription(string $id): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/preapproval/'.rawurlencode($id)));
    }

    /**
     * Change the monthly amount (plan change) of an existing subscription.
     *
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    public function updateSubscriptionAmount(string $id, string $reason, int $amountMinor): array
    {
        return $this->send(fn (PendingRequest $http) => $http->put('/preapproval/'.rawurlencode($id), [
            'reason' => $reason,
            'auto_recurring' => [
                'transaction_amount' => round($amountMinor / 100, 2),
                'currency_id' => 'BRL',
            ],
        ]));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    public function cancelSubscription(string $id): array
    {
        return $this->send(fn (PendingRequest $http) => $http->put('/preapproval/'.rawurlencode($id), ['status' => 'cancelled']));
    }

    /**
     * A charge of a subscription ("authorized payment").
     *
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    public function getAuthorizedPayment(string $id): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/authorized_payments/'.rawurlencode($id)));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    public function getPayment(string $id): array
    {
        return $this->send(fn (PendingRequest $http) => $http->get('/v1/payments/'.rawurlencode($id)));
    }

    public function configured(): bool
    {
        return filled(config('belivya.mercadopago.access_token'));
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     *
     * @throws MercadoPagoException
     */
    private function send(callable $request): array
    {
        if (! $this->configured()) {
            throw new MercadoPagoException(__('Mercado Pago is not configured.'));
        }

        $http = Http::baseUrl(rtrim((string) config('belivya.mercadopago.base_url'), '/'))
            ->withToken((string) config('belivya.mercadopago.access_token'))
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('belivya.mercadopago.timeout', 15));

        try {
            $response = $request($http);
        } catch (ConnectionException $exception) {
            throw new MercadoPagoException(__('Could not reach Mercado Pago. Please try again.'), previous: $exception);
        }

        if (! $response->successful()) {
            $message = $response->json('message') ?? $response->json('error') ?? 'HTTP '.$response->status();

            throw new MercadoPagoException(sprintf('Mercado Pago: %s', is_string($message) ? $message : 'HTTP '.$response->status()));
        }

        return (array) $response->json();
    }
}
