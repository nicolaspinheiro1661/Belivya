<?php

namespace App\Http\Controllers;

use App\Enums\WhatsAppMessageStatus;
use App\Models\Scopes\TenantScope;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * WhatsApp Cloud API webhook (Meta). GET answers Meta's subscription
 * verification; POST receives message status updates (sent, delivered,
 * read, failed) and is authenticated with the X-Hub-Signature-256 HMAC of
 * the raw body, keyed with the Belivya app secret.
 *
 * @see https://developers.facebook.com/docs/graph-api/webhooks/getting-started
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $expected = (string) config('services.whatsapp.webhook_verify_token');

        abort_if(
            $expected === ''
            || $request->query('hub_mode') !== 'subscribe'
            || ! hash_equals($expected, (string) $request->query('hub_verify_token')),
            403,
        );

        return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request): Response
    {
        $secret = (string) config('services.whatsapp.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');

        abort_if(
            $secret === ''
            || ! hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature),
            403,
        );

        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                foreach ((array) data_get($change, 'value.statuses', []) as $status) {
                    $this->applyStatus((array) $status);
                }
            }
        }

        // Meta retries anything that is not a 200, so always acknowledge.
        return response('', 200);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function applyStatus(array $status): void
    {
        $providerId = data_get($status, 'id');
        $next = WhatsAppMessageStatus::tryFrom((string) data_get($status, 'status'));

        if (! is_string($providerId) || $next === null || $next === WhatsAppMessageStatus::Queued) {
            return;
        }

        // Webhooks carry no tenant context: the message is found by Meta's
        // globally unique message id.
        $message = WhatsAppMessage::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('provider_message_id', $providerId)
            ->first();

        if ($message === null || $next->rank() <= $message->status->rank()) {
            return;
        }

        $timestamp = is_numeric(data_get($status, 'timestamp'))
            ? Carbon::createFromTimestamp((int) data_get($status, 'timestamp'))
            : now();

        $attributes = ['status' => $next];

        match ($next) {
            WhatsAppMessageStatus::Sent => $attributes['sent_at'] = $message->sent_at ?? $timestamp,
            WhatsAppMessageStatus::Delivered => $attributes['delivered_at'] = $timestamp,
            WhatsAppMessageStatus::Read => $attributes['read_at'] = $timestamp,
            WhatsAppMessageStatus::Failed => [
                $attributes['failed_at'] = $timestamp,
                $attributes['error'] = mb_substr((string) (data_get($status, 'errors.0.title') ?? data_get($status, 'errors.0.message') ?? 'Failed'), 0, 1000),
            ],
        };

        $message->forceFill($attributes)->save();
    }
}
