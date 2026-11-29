<?php

use App\Http\Controllers\BillingReturnController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\DataRequestVerificationController;
use App\Http\Controllers\FinanceExportController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\MercadoPagoWebhookController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\ResolvePublicTenant;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;

Route::view('/', 'marketing.home')->name('home');
Route::view('pricing', 'marketing.pricing')->name('pricing');
Route::view('docs', 'marketing.docs')->name('docs');
Route::view('open-source', 'marketing.open-source')->name('open-source');
Route::view('privacy', 'marketing.privacy')->name('privacy');
Route::view('terms', 'marketing.terms')->name('terms');
Route::livewire('demonstracao', 'pages::marketing.demo-request')->name('demo-request');
Route::view('imprint', 'marketing.imprint')->name('imprint');

Route::get('health', HealthController::class)->name('health');

// Scheduler + queue trigger for serverless hosting (Vercel Schedules).
Route::get('internal/cron', CronController::class)->name('internal.cron');

// Search engines (phase 3): robots.txt and the clinic sitemap.
Route::get('robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

// WhatsApp Cloud API webhook (Meta): subscription check and status updates.
Route::get('webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])
    ->middleware('throttle:240,1')
    ->name('webhooks.whatsapp.receive');

// Mercado Pago subscription notifications (signature verified in the controller).
Route::post('webhooks/mercadopago', MercadoPagoWebhookController::class)
    ->middleware('throttle:240,1')
    ->name('webhooks.mercadopago');

// Customer self-service entry point: the token is the credential, no auth
// and no tenant slug involved (SEC-TOKEN, pages.md §Customer self-service).
Route::livewire('manage/{token}', 'pages::booking.manage')->name('booking.manage');

// LGPD: confirm a data subject request from the emailed link.
Route::get('privacy-request/verify/{token}', DataRequestVerificationController::class)
    ->middleware('throttle:20,1')
    ->name('privacy.request.verify');

// Re-register Fortify's reset-link endpoint with an IP throttle (SEC-RATE-1);
// Fortify only consults its limiter config for login and two-factor. This
// route replaces the package route because it shares the exact URI + method.
Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
    ->middleware(['guest:web', 'throttle:password-reset'])
    ->name('password.email');

// Belivya platform admin panel (platform owner only; 404 for everyone else).
Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'verified', EnsurePlatformAdmin::class])
    ->group(function () {
        Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
        Route::livewire('clinics', 'pages::admin.clinics')->name('clinics');
        Route::livewire('clinics/{team}', 'pages::admin.clinic')->whereNumber('team')->name('clinics.show');
        Route::livewire('payments', 'pages::admin.payments')->name('payments');
        Route::livewire('plans', 'pages::admin.plans')->name('plans');
        Route::livewire('leads', 'pages::admin.leads')->name('leads');
    });

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class, EnsureActiveSubscription::class])
    ->group(function () {
        Route::livewire('billing', 'pages::billing.index')->name('billing.index');
        Route::get('billing/return', BillingReturnController::class)->name('billing.return');
        Route::livewire('dashboard', 'pages::dashboard.index')->name('dashboard');
        Route::livewire('staff', 'pages::staff.index')->name('staff.index');
        Route::livewire('staff/{staff}/availability', 'pages::staff.availability')->name('staff.availability');
        Route::livewire('services', 'pages::services.index')->name('services.index');
        Route::livewire('appointments', 'pages::appointments.index')->name('appointments.index');
        Route::livewire('calendar', 'pages::appointments.calendar')->name('calendar.index');
        Route::livewire('customers', 'pages::customers.index')->name('customers.index');
        Route::livewire('customers/{customer}', 'pages::customers.show')->whereNumber('customer')->name('customers.show');
        Route::livewire('finance', 'pages::finance.index')->name('finance.index');
        Route::get('finance/export', FinanceExportController::class)->name('finance.export');
        Route::livewire('clinic', 'pages::clinic.settings')->name('clinic.settings');
        Route::livewire('onboarding', 'pages::onboarding.index')->name('onboarding');
        Route::livewire('privacy', 'pages::privacy.requests')->name('privacy.requests');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('invitations/{invitation}/accept', 'pages::teams.accept-invitation')->name('invitations.accept');
});

require __DIR__.'/settings.php';

// Public booking: the tenant-slug catch-all is registered LAST so every
// static and authenticated route above wins (ARCH-ROUTING-3); reserved
// slugs additionally guarantee a tenant can never shadow a static page
// (ARCH-ROUTING-4/5, App\Rules\TeamName).
Route::middleware(ResolvePublicTenant::class)->group(function () {
    Route::livewire('{tenant}', 'pages::booking.show')->name('booking.show');
    Route::livewire('{tenant}/privacy-request', 'pages::privacy.request')->name('privacy.request');
    Route::livewire('{tenant}/book/confirmed/{token}', 'pages::booking.confirmed')->name('booking.confirmed');
});
