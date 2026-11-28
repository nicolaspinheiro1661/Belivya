<?php

namespace App\Services\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the WhatsApp Business Platform Cloud API (Meta Graph
 * API). Sends approved template messages, the only message type allowed
 * to open a conversation with a client (confirmations, reminders and
 * cancellations are business-initiated).
 *
 * @see https://developers.facebook.com/docs/whatsapp/cloud-api/reference/messages
 */
class WhatsAppCloudClient
{
    /**
     * Send a template message and return the WhatsApp message id ("wamid")
     * that Meta assigned. Throws when the API does not accept it.
     *
     * @param  list<string>  $bodyParameters  values for the template {{1}}, {{2}}...
     *
     * @throws WhatsAppException
     */
    public function sendTemplate(
        string $phoneNumberId,
        string $accessToken,
        string $to,
        string $template,
        string $language,
        array $bodyParameters,
    ): string {
        $url = sprintf(
            '%s/%s/%s/messages',
            rtrim((string) config('services.whatsapp.graph_url'), '/'),
            config('services.whatsapp.api_version'),
            rawurlencode($phoneNumberId),
        );

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $language],
                'components' => $bodyParameters === [] ? [] : [[
                    'type' => 'body',
                    'parameters' => array_map(
                        fn (string $value): array => ['type' => 'text', 'text' => $value],
                        $bodyParameters,
                    ),
                ]],
            ],
        ];

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout((int) config('services.whatsapp.timeout', 15))
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            throw new WhatsAppException(__('Could not reach the WhatsApp API: :message', ['message' => $exception->getMessage()]), retryable: true, previous: $exception);
        }

        $messageId = $response->json('messages.0.id');

        if ($response->successful() && is_string($messageId) && $messageId !== '') {
            return $messageId;
        }

        $error = $response->json('error.message') ?? $response->body();
        $code = $response->json('error.code');

        throw new WhatsAppException(
            trim(sprintf('[%s] %s', $code ?? $response->status(), is_string($error) ? $error : 'Unknown error')),
            // Rate limits and Meta outages are worth retrying; invalid
            // numbers, templates or tokens are not.
            retryable: $response->status() >= 500 || in_array($code, [4, 80007, 130429, 131016], true),
        );
    }
}
