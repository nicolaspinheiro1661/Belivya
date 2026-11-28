<?php

namespace App\Actions\Privacy;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\WhatsAppMessage;

/**
 * Everything a clinic holds about one client, as a portable structure
 * (LGPD art. 18, II and V: access and portability). Runs inside the
 * clinic's tenant context, so only that clinic's rows are included.
 */
class ExportCustomerData
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Customer $customer): array
    {
        $customer->loadMissing('team');

        return [
            'generated_at' => now()->toIso8601String(),
            'controller' => [
                'clinic' => $customer->team->name,
                'contact_email' => $customer->team->contact_email,
            ],
            'client' => [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'notes' => $customer->notes,
                'whatsapp_opt_in_at' => $customer->whatsapp_opt_in_at?->toIso8601String(),
                'registered_at' => $customer->created_at?->toIso8601String(),
            ],
            'appointments' => Appointment::query()
                ->with(['service:id,name', 'staff:id,name'])
                ->where('customer_id', $customer->id)
                ->orderBy('starts_at')
                ->get()
                ->map(fn (Appointment $appointment): array => [
                    'starts_at' => $appointment->starts_at->toIso8601String(),
                    'ends_at' => $appointment->ends_at->toIso8601String(),
                    'procedure' => $appointment->service->name,
                    'professional' => $appointment->staff->name,
                    'status' => $appointment->status->value,
                    'notes' => $appointment->notes,
                ])
                ->all(),
            'payments' => FinancialTransaction::query()
                ->where('customer_id', $customer->id)
                ->orderBy('occurred_on')
                ->get()
                ->map(fn (FinancialTransaction $transaction): array => [
                    'date' => $transaction->occurred_on->toDateString(),
                    'description' => $transaction->description,
                    'amount' => number_format($transaction->amount_minor / 100, 2, '.', ''),
                    'currency' => $customer->team->currency,
                    'status' => $transaction->status->value,
                    'method' => $transaction->payment_method?->value,
                ])
                ->all(),
            'whatsapp_messages' => WhatsAppMessage::query()
                ->where('customer_id', $customer->id)
                ->orderBy('id')
                ->get()
                ->map(fn (WhatsAppMessage $message): array => [
                    'kind' => $message->kind->value,
                    'status' => $message->status->value,
                    'sent_at' => $message->sent_at?->toIso8601String(),
                ])
                ->all(),
        ];
    }
}
