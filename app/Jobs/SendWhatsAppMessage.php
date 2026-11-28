<?php

namespace App\Jobs;

use App\Enums\WhatsAppMessageStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Team;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\WhatsAppCloudClient;
use App\Services\WhatsApp\WhatsAppException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Hand one queued WhatsApp message to the Cloud API. The row is marked
 * "sent" only with the message id Meta returns; an API rejection marks it
 * "failed" with Meta's error text. Transient errors are retried.
 *
 * Queue workers have no tenant context, so rows are read by primary key
 * without the tenant scope; the message row itself names its clinic.
 */
class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * @param  list<string>  $parameters  template body values, captured at queue time
     */
    public function __construct(public int $messageId, public array $parameters) {}

    public function handle(WhatsAppCloudClient $client): void
    {
        $message = WhatsAppMessage::query()->withoutGlobalScope(TenantScope::class)->find($this->messageId);

        if ($message === null || $message->status !== WhatsAppMessageStatus::Queued) {
            return;
        }

        $team = Team::query()->find($message->team_id);

        if ($team === null || ! $team->whatsAppApiReady()) {
            $this->fail($message, __('WhatsApp is not configured for this clinic anymore.'));

            return;
        }

        try {
            $providerId = $client->sendTemplate(
                (string) $team->whatsapp_phone_number_id,
                (string) $team->whatsapp_access_token,
                $message->to_phone,
                $message->template,
                $team->whatsapp_template_language,
                $this->parameters,
            );
        } catch (WhatsAppException $exception) {
            if ($exception->retryable && $this->attempts() < $this->tries) {
                $this->release($this->backoff[$this->attempts() - 1] ?? 120);

                return;
            }

            $this->fail($message, $exception->getMessage());

            return;
        }

        $message->forceFill([
            'status' => WhatsAppMessageStatus::Sent,
            'provider_message_id' => $providerId,
            'sent_at' => now(),
            'error' => null,
        ])->save();
    }

    private function fail(WhatsAppMessage $message, string $error): void
    {
        $message->forceFill([
            'status' => WhatsAppMessageStatus::Failed,
            'error' => mb_substr($error, 0, 1000),
            'failed_at' => now(),
        ])->save();

        Log::warning('WhatsApp message failed', ['message_id' => $message->id, 'team_id' => $message->team_id, 'error' => $error]);
    }
}
