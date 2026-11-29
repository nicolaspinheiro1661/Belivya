<?php

use App\Actions\Billing\SubscriptionManager;
use App\Enums\DataRequestStatus;
use App\Models\DataRequest;
use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

// Billing: end grace periods, trials and paid-through cancellations.
Schedule::call(fn () => app(SubscriptionManager::class)->enforceDeadlines())
    ->hourly()
    ->description('Enforce subscription deadlines (delinquency control)');

// Demo environment: recreate Clínica Bella every night with fresh dates.
if (config('belivya.demo.enabled')) {
    Schedule::command('belivya:demo --reset')->dailyAt('03:00')->description('Reset the Clínica Bella demo');
}

// LGPD: data requests never confirmed by email are removed (minimisation).
Schedule::call(function () {
    DataRequest::query()
        ->withoutGlobalScopes()
        ->where('status', DataRequestStatus::Unverified)
        ->where('created_at', '<', now()->subDays((int) config('belivya.privacy.unverified_request_days', 7)))
        ->delete();
})->daily()->description('Delete unconfirmed LGPD data requests');

// FR-COMMS-3: queue reminder mails inside each team's reminder window. The
// command claims each row idempotently, so the cadence only bounds latency.
Schedule::command('appointments:send-reminders')->everyFifteenMinutes();
