<?php

namespace App\Http\Controllers;

use App\Actions\Billing\SubscriptionManager;
use App\Services\MercadoPago\MercadoPagoException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Mercado Pago notifications (subscriptions). Each request must carry a
 * valid "x-signature" HMAC (secret configured in Mercado Pago > Webhooks);
 * the notification body is never trusted: it only says WHICH resource
 * changed, and the current state is read from the Mercado Pago API.
 *
 * @see https://www.mercadopago.com.br/developers/pt/docs/your-integrations/notifications/webhooks
 */
class MercadoPagoWebhookController extends Controller
{
    public function __invoke(Request $request, SubscriptionManager $subscriptions): Response
    {
        $dataId = (string) ($request->query('data_id') ?? $request->input('data.id') ?? '');

        abort_unless($dataId !== '' && $this->validSignature($request, $dataId), 401);

        $type = (string) ($request->input('type') ?? $request->query('type') ?? $request->input('topic') ?? '');

        try {
            match ($type) {
                'subscription_preapproval', 'preapproval' => $subscriptions->syncFromProvider($dataId),
                'subscription_authorized_payment', 'authorized_payment' => $subscriptions->recordAuthorizedPayment($dataId),
                'payment' => $subscriptions->recordSetupPayment($dataId),
                default => null,
            };
        } catch (MercadoPagoException $exception) {
            // Reading the resource failed: answer non-2xx so Mercado Pago
            // retries the notification later.
            Log::warning('Mercado Pago webhook could not be processed', ['type' => $type, 'data_id' => $dataId, 'error' => $exception->getMessage()]);

            return response('', 503);
        }

        return response('', 200);
    }

    /**
     * x-signature: "ts=1704908010,v1=hex". The signed manifest is
     * "id:{data.id};request-id:{x-request-id};ts:{ts};" (data.id lowercased
     * when alphanumeric), HMAC-SHA256 with the webhook secret.
     */
    private function validSignature(Request $request, string $dataId): bool
    {
        $secret = (string) config('belivya.mercadopago.webhook_secret');
        $header = (string) $request->header('x-signature');

        if ($secret === '' || $header === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        if (! isset($parts['ts'], $parts['v1']) || $parts['ts'] === '' || $parts['v1'] === '') {
            return false;
        }

        $id = ctype_alnum($dataId) ? strtolower($dataId) : $dataId;
        $manifest = 'id:'.$id.';';

        if ($request->header('x-request-id') !== null) {
            $manifest .= 'request-id:'.$request->header('x-request-id').';';
        }

        $manifest .= 'ts:'.$parts['ts'].';';

        return hash_equals(hash_hmac('sha256', $manifest, $secret), $parts['v1']);
    }
}
