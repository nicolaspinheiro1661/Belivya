<?php

namespace App\Actions\Privacy;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\WhatsAppMessage;
use Illuminate\Support\Facades\DB;

/**
 * Remove a client's personal data while keeping the clinic's operational
 * and fiscal history consistent (LGPD art. 16 and 18, IV/VI): identity,
 * contact, notes and consent are erased; appointments and payments remain
 * as anonymous records (payments may be required by tax law).
 */
class AnonymizeCustomer
{
    public function handle(Customer $customer): Customer
    {
        return DB::transaction(function () use ($customer): Customer {
            $customer->forceFill([
                'name' => __('Anonymized client #:id', ['id' => $customer->id]),
                'email' => null,
                'phone' => null,
                'notes' => null,
                'whatsapp_opt_in_at' => null,
            ])->save();

            Appointment::query()
                ->where('customer_id', $customer->id)
                ->update(['notes' => null]);

            WhatsAppMessage::query()
                ->where('customer_id', $customer->id)
                ->update(['to_phone' => '-']);

            return $customer;
        });
    }
}
