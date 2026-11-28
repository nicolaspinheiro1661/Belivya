<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * Validated input for booking an appointment (FR-BOOK-2/5). The start
 * instant is UTC; customer fields are already validated by the caller.
 * Internal bookings may target an existing customer by id, and may omit
 * the email for clients known only by phone; public booking always sends
 * an email. $whatsappOptIn records the client's consent to WhatsApp
 * messages (null leaves the stored consent unchanged).
 */
final readonly class BookingRequest
{
    public function __construct(
        public int $serviceId,
        public ?int $staffId,
        public CarbonImmutable $startsAt,
        public string $customerName,
        public ?string $customerEmail,
        public ?string $customerPhone,
        public ?string $notes,
        public ?int $customerId = null,
        public ?bool $whatsappOptIn = null,
    ) {}
}
