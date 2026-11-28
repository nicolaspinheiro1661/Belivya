<?php

namespace App\Actions\Appointments;

use App\Actions\WhatsApp\QueueAppointmentWhatsApp;
use App\Enums\AppointmentStatus;
use App\Enums\WhatsAppMessageKind;
use App\Mail\AppointmentCancellationMail;
use App\Models\Appointment;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Apply a status transition per the FR-APPT-4 matrix; anything outside it
 * is rejected server-side. Cancelling notifies the customer (FR-APPT-5,
 * FR-COMMS-2) with a queued, branded mailable.
 */
class TransitionAppointmentStatus
{
    public function handle(Appointment $appointment, AppointmentStatus $next): Appointment
    {
        if (! $appointment->status->canTransitionTo($next)) {
            throw ValidationException::withMessages([
                'status' => __('An appointment cannot move from :from to :to.', [
                    'from' => $appointment->status->label(),
                    'to' => $next->label(),
                ]),
            ]);
        }

        $appointment->update(['status' => $next]);

        // Clients registered without email (phone only) get no mail.
        if ($next === AppointmentStatus::Cancelled && $appointment->customer->email !== null) {
            Mail::to($appointment->customer->email)
                ->queue(new AppointmentCancellationMail($appointment));
        }

        // WhatsApp notices for clients who opted in (no-op otherwise): a
        // pending request that gets approved is confirmed now.
        match ($next) {
            AppointmentStatus::Cancelled => app(QueueAppointmentWhatsApp::class)->handle($appointment, WhatsAppMessageKind::Cancellation),
            AppointmentStatus::Confirmed => app(QueueAppointmentWhatsApp::class)->handle($appointment, WhatsAppMessageKind::Confirmation),
            default => null,
        };

        return $appointment;
    }
}
