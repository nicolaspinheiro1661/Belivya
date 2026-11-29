<?php

namespace App\Actions\WhatsApp;

use App\Actions\Billing\SubscriptionManager;
use App\Enums\WhatsAppMessageKind;
use App\Enums\WhatsAppMessageStatus;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Appointment;
use App\Models\Subscription;
use App\Models\Team;
use App\Models\WhatsAppMessage;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Queue a WhatsApp template message about an appointment (confirmation,
 * reminder, cancellation) when, and only when, it can really be sent:
 *
 * - the clinic enabled the Cloud API and entered its credentials,
 * - a template is configured for this kind of message,
 * - the client opted in to WhatsApp messages and has a valid number.
 *
 * Otherwise nothing is recorded and null is returned: Belivya never shows
 * a WhatsApp message that was not handed to Meta. Each appointment gets at
 * most one message per kind (unique index), so retries never duplicate.
 */
class QueueAppointmentWhatsApp
{
    public function handle(Appointment $appointment, WhatsAppMessageKind $kind): ?WhatsAppMessage
    {
        $appointment->loadMissing(['team', 'customer', 'service', 'staff']);

        /** @var Team $team */
        $team = $appointment->team;
        $customer = $appointment->customer;
        $template = $team->whatsAppTemplate($kind);
        $to = PhoneNumber::toWhatsApp($customer->phone);

        // Demo clinics never send WhatsApp messages.
        if ($team->is_demo || config('belivya.demo.enabled')) {
            return null;
        }

        if (! $team->whatsAppApiReady() || $template === null || $customer->whatsapp_opt_in_at === null || $to === null) {
            return null;
        }

        // Automatic WhatsApp messages are a feature of the paid plans that
        // include it; with access lapsed, nothing is sent.
        if (Subscription::enforced()) {
            $subscription = app(SubscriptionManager::class)->for($team);

            if (! $subscription->hasAccess() || ! $subscription->planConfig()['whatsapp']) {
                return null;
            }
        }

        $startsAt = CarbonImmutable::parse($appointment->starts_at)->setTimezone($team->timezone);

        // Template body: {{1}} client, {{2}} clinic, {{3}} procedure,
        // {{4}} date and time (docs/whatsapp.md).
        $parameters = [
            $customer->name,
            $team->name,
            $appointment->service->name,
            $startsAt->format('d/m/Y').' às '.$startsAt->format('H:i'),
        ];

        $alreadyQueued = WhatsAppMessage::query()
            ->where('appointment_id', $appointment->id)
            ->where('kind', $kind)
            ->exists();

        if ($alreadyQueued) {
            return null;
        }

        try {
            // A savepoint, so a lost race on the unique index never aborts a
            // surrounding transaction (PostgreSQL poisons it otherwise).
            $message = DB::transaction(fn (): WhatsAppMessage => WhatsAppMessage::query()->create([
                'team_id' => $team->id,
                'appointment_id' => $appointment->id,
                'customer_id' => $customer->id,
                'kind' => $kind,
                'to_phone' => $to,
                'template' => $template,
                'status' => WhatsAppMessageStatus::Queued,
            ]));
        } catch (QueryException $exception) {
            // Already queued for this appointment and kind (unique index).
            if ($exception->getCode() === '23505') {
                return null;
            }

            throw $exception;
        }

        SendWhatsAppMessage::dispatch($message->id, $parameters)->afterCommit();

        return $message;
    }
}
