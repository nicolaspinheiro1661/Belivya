<?php

use App\Actions\Billing\SubscriptionManager;
use App\Actions\WhatsApp\QueueAppointmentWhatsApp;
use App\Data\CurrentTenant;
use App\Enums\SubscriptionStatus;
use App\Enums\TeamRole;
use App\Enums\WhatsAppMessageKind;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Scopes\TenantScope;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * Subscriptions and payments (phase 4) with billing enforced: trial, the
 * Mercado Pago checkout, server-side confirmation (never from the browser
 * return), signed webhooks, delinquency control, cancellation, plan change
 * and plan limits.
 */
beforeEach(function () {
    config([
        'belivya.billing.enforced' => true,
        'belivya.mercadopago.access_token' => 'TEST-ACCESS-TOKEN',
        'belivya.mercadopago.webhook_secret' => 'mp-webhook-secret',
        'belivya.mercadopago.base_url' => 'https://api.mercadopago.test',
        // Three sellable plans without setup fee: these tests cover the
        // subscription mechanics; the launch offer has its own tests.
        'belivya.billing.plans' => [
            'essencial' => ['name' => 'Essencial', 'price_minor' => 9700, 'setup_fee_minor' => 0, 'staff_limit' => 2, 'whatsapp' => false, 'features' => ['online_booking'], 'available' => true],
            'profissional' => ['name' => 'Profissional', 'price_minor' => 19700, 'setup_fee_minor' => 0, 'staff_limit' => 6, 'whatsapp' => true, 'features' => ['online_booking', 'whatsapp'], 'available' => true],
            'premium' => ['name' => 'Premium', 'price_minor' => 34700, 'setup_fee_minor' => 0, 'staff_limit' => null, 'whatsapp' => true, 'features' => ['online_booking', 'whatsapp'], 'available' => true],
        ],
    ]);

    Plan::flush();

    $this->owner = User::factory()->create(['email' => 'dona@clinica.test']);
    $this->staffUser = User::factory()->create();

    $this->team = Team::factory()->create(['slug' => 'clinica-pay']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);
});

function subscriptionOf(Team $team): Subscription
{
    return Subscription::query()->withoutGlobalScope(TenantScope::class)->where('team_id', $team->id)->firstOrFail();
}

/**
 * POST a Mercado Pago notification with a valid (or forged) x-signature.
 *
 * @param  array<string, mixed>  $body
 */
function postMercadoPagoWebhook(mixed $test, string $type, string $dataId, bool $valid = true): mixed
{
    $ts = (string) now()->timestamp;
    $requestId = 'req-'.$dataId;
    $manifest = 'id:'.(ctype_alnum($dataId) ? strtolower($dataId) : $dataId).';request-id:'.$requestId.';ts:'.$ts.';';
    $signature = $valid ? hash_hmac('sha256', $manifest, 'mp-webhook-secret') : str_repeat('0', 64);

    return $test->call('POST', '/webhooks/mercadopago?data.id='.$dataId.'&type='.$type, [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SIGNATURE' => 'ts='.$ts.',v1='.$signature,
        'HTTP_X_REQUEST_ID' => $requestId,
    ], json_encode(['type' => $type, 'action' => 'updated', 'data' => ['id' => $dataId]]));
}

test('a new clinic starts a free trial with access', function () {
    $this->actingAs($this->owner)
        ->get(route('dashboard', ['current_team' => $this->team->slug]))
        ->assertOk();

    expect(subscriptionOf($this->team))
        ->status->toBe(SubscriptionStatus::Trialing)
        ->hasAccess()->toBeTrue()
        ->trial_ends_at->toBeInstanceOf(CarbonInterface::class);
});

test('after the trial the clinic area redirects to the billing page and online booking closes', function () {
    app(SubscriptionManager::class)->for($this->team);
    $this->travel(15)->days();
    app(SubscriptionManager::class)->enforceDeadlines();

    expect(subscriptionOf($this->team)->status)->toBe(SubscriptionStatus::Expired);

    $this->actingAs($this->owner)
        ->get(route('customers.index', ['current_team' => $this->team->slug]))
        ->assertRedirect(route('billing.index', ['current_team' => $this->team->slug]));

    $this->get(route('billing.index', ['current_team' => $this->team->slug]))->assertOk()->assertSee('Expired');

    app(CurrentTenant::class)->clear();
    $this->get('/clinica-pay')->assertOk()->assertSee('Online booking is temporarily unavailable');
});

test('checkout creates a Mercado Pago subscription and redirects, without activating anything', function () {
    Http::fake(['api.mercadopago.test/preapproval' => Http::response(['id' => 'pre_123', 'status' => 'pending', 'init_point' => 'https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=pre_123'], 201)]);

    app(CurrentTenant::class)->set($this->team);

    Livewire::actingAs($this->owner)
        ->test('pages::billing.index', ['current_team' => $this->team])
        ->call('choosePlan', 'profissional')
        ->assertRedirect('https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=pre_123');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.mercadopago.test/preapproval'
        && $request->hasHeader('Authorization', 'Bearer TEST-ACCESS-TOKEN')
        && $request->hasHeader('X-Idempotency-Key')
        && $request['external_reference'] === 'team:'.$this->team->id
        && $request['payer_email'] === 'dona@clinica.test'
        && $request['auto_recurring']['transaction_amount'] === 197.0
        && $request['auto_recurring']['currency_id'] === 'BRL');

    expect(subscriptionOf($this->team))
        ->status->toBe(SubscriptionStatus::Pending)
        ->provider_subscription_id->toBe('pre_123')
        ->pending_plan->toBe('profissional');
});

test('returning from checkout does not activate the plan unless Mercado Pago confirms it', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Pending, 'provider_subscription_id' => 'pre_123', 'pending_plan' => 'premium'])->save();

    // The browser claims success, but the API still says "pending"; later
    // the API confirms the authorization.
    Http::fake(['api.mercadopago.test/preapproval/pre_123' => Http::sequence()
        ->push(['id' => 'pre_123', 'status' => 'pending'])
        ->push(['id' => 'pre_123', 'status' => 'authorized', 'next_payment_date' => now()->addMonth()->toIso8601String()])]);

    $this->actingAs($this->owner)
        ->get(route('billing.return', ['current_team' => $this->team->slug, 'preapproval_id' => 'pre_123', 'status' => 'approved', 'collection_status' => 'approved']))
        ->assertRedirect(route('billing.index', ['current_team' => $this->team->slug]));

    expect(subscriptionOf($this->team)->status)->toBe(SubscriptionStatus::Pending);

    // A preapproval id that is not this clinic's is ignored entirely.
    $this->get(route('billing.return', ['current_team' => $this->team->slug, 'preapproval_id' => 'someone_else']));
    Http::assertSentCount(1);

    // When the API confirms, the server activates the plan.
    $this->get(route('billing.return', ['current_team' => $this->team->slug, 'preapproval_id' => 'pre_123']));

    expect(subscriptionOf($this->team))->status->toBe(SubscriptionStatus::Active)->plan->toBe('premium');
});

test('webhooks without a valid signature are rejected and never touch the subscription', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Pending, 'provider_subscription_id' => 'pre_123'])->save();

    Http::fake();

    postMercadoPagoWebhook($this, 'subscription_preapproval', 'pre_123', valid: false)->assertUnauthorized();

    config(['belivya.mercadopago.webhook_secret' => null]);
    postMercadoPagoWebhook($this, 'subscription_preapproval', 'pre_123')->assertUnauthorized();

    Http::assertNothingSent();
    expect(subscriptionOf($this->team)->status)->toBe(SubscriptionStatus::Pending);
});

test('a signed webhook makes the server read the subscription from the API and activate it', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Pending, 'provider_subscription_id' => 'pre_123', 'pending_plan' => 'essencial'])->save();

    Http::fake(['api.mercadopago.test/preapproval/pre_123' => Http::response(['id' => 'pre_123', 'status' => 'authorized', 'external_reference' => 'team:'.$this->team->id, 'next_payment_date' => '2027-01-10T10:00:00.000-03:00'])]);

    postMercadoPagoWebhook($this, 'subscription_preapproval', 'pre_123')->assertOk();

    expect(subscriptionOf($this->team))
        ->status->toBe(SubscriptionStatus::Active)
        ->plan->toBe('essencial')
        ->pending_plan->toBeNull();
});

test('approved and rejected charges are recorded and drive access with a grace period', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Active, 'provider_subscription_id' => 'pre_123', 'plan' => 'profissional'])->save();

    Http::fake([
        'api.mercadopago.test/authorized_payments/7001' => Http::response(['id' => 7001, 'preapproval_id' => 'pre_123', 'transaction_amount' => 197.00, 'status' => 'processed', 'payment' => ['id' => 99, 'status' => 'approved']]),
        'api.mercadopago.test/authorized_payments/7002' => Http::response(['id' => 7002, 'preapproval_id' => 'pre_123', 'transaction_amount' => 197.00, 'status' => 'recycling', 'payment' => ['id' => 100, 'status' => 'rejected']]),
    ]);

    postMercadoPagoWebhook($this, 'subscription_authorized_payment', '7001')->assertOk();
    // Repeated notifications update the same row.
    postMercadoPagoWebhook($this, 'subscription_authorized_payment', '7001')->assertOk();

    expect(SubscriptionPayment::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(SubscriptionPayment::query()->withoutGlobalScopes()->first())->status->toBe('approved')->amount_minor->toBe(19700)
        ->and(subscriptionOf($this->team))->status->toBe(SubscriptionStatus::Active)->last_payment_at->not->toBeNull();

    postMercadoPagoWebhook($this, 'subscription_authorized_payment', '7002')->assertOk();

    $subscription = subscriptionOf($this->team);
    expect($subscription->status)->toBe(SubscriptionStatus::PastDue)
        ->and($subscription->hasAccess())->toBeTrue()
        ->and($subscription->grace_ends_at->isFuture())->toBeTrue();

    // After the grace period the clinic is suspended.
    $this->travel(8)->days();
    app(SubscriptionManager::class)->enforceDeadlines();

    expect(subscriptionOf($this->team))->status->toBe(SubscriptionStatus::Suspended)->hasAccess()->toBeFalse();

    $this->actingAs($this->owner)
        ->get(route('dashboard', ['current_team' => $this->team->slug]))
        ->assertRedirect(route('billing.index', ['current_team' => $this->team->slug]));
});

test('API errors while processing a webhook ask Mercado Pago to retry', function () {
    Http::fake(['api.mercadopago.test/*' => Http::response(['message' => 'internal'], 500)]);

    postMercadoPagoWebhook($this, 'subscription_preapproval', 'pre_999')->assertStatus(503);
});

test('the owner cancels at Mercado Pago and keeps access until the end of the paid period', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Active, 'provider_subscription_id' => 'pre_123', 'current_period_end' => now()->addDays(20)])->save();

    Http::fake([
        'api.mercadopago.test/preapproval/pre_123' => Http::sequence()
            ->push(['id' => 'pre_123', 'status' => 'cancelled'])
            ->push(['id' => 'pre_123', 'status' => 'cancelled']),
    ]);

    app(CurrentTenant::class)->set($this->team);

    Livewire::actingAs($this->owner)
        ->test('pages::billing.index', ['current_team' => $this->team])
        ->call('cancelSubscription')
        ->assertHasNoErrors();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request['status'] === 'cancelled');

    $subscription = subscriptionOf($this->team);
    expect($subscription->status)->toBe(SubscriptionStatus::Canceled)
        ->and($subscription->hasAccess())->toBeTrue()
        ->and($subscription->ends_at->isFuture())->toBeTrue();

    $this->travel(21)->days();
    app(SubscriptionManager::class)->enforceDeadlines();

    expect(subscriptionOf($this->team)->status)->toBe(SubscriptionStatus::Expired);
});

test('an active clinic changes plan through the API', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Active, 'provider_subscription_id' => 'pre_123', 'plan' => 'essencial'])->save();

    Http::fake(['api.mercadopago.test/preapproval/pre_123' => Http::response(['id' => 'pre_123', 'status' => 'authorized'])]);

    app(CurrentTenant::class)->set($this->team);

    Livewire::actingAs($this->owner)
        ->test('pages::billing.index', ['current_team' => $this->team])
        ->call('choosePlan', 'premium')
        ->assertHasNoErrors()
        ->assertNoRedirect();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT' && $request['auto_recurring']['transaction_amount'] === 347.0);

    expect(subscriptionOf($this->team)->plan)->toBe('premium');
});

test('checkout errors are shown, unknown plans are refused and staff cannot manage billing', function () {
    Http::fake(['api.mercadopago.test/*' => Http::response(['message' => 'invalid payer_email'], 400)]);

    app(CurrentTenant::class)->set($this->team);

    Livewire::actingAs($this->owner)
        ->test('pages::billing.index', ['current_team' => $this->team])
        ->call('choosePlan', 'profissional')
        ->assertHasErrors('plan')
        ->call('choosePlan', 'gratis')
        ->assertHasErrors('plan');

    $this->actingAs($this->staffUser)
        ->get(route('billing.index', ['current_team' => $this->team->slug]))
        ->assertForbidden();
});

test('the Essencial plan limits active professionals', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Active, 'plan' => 'essencial'])->save();

    app(CurrentTenant::class)->set($this->team);
    Staff::factory()->count(2)->create(['team_id' => $this->team->id]);

    Livewire::actingAs($this->owner)
        ->test('pages::staff.index', ['current_team' => $this->team])
        ->call('openCreateForm')
        ->set('name', 'Terceira')
        ->call('saveStaff')
        ->assertHasErrors('name');

    expect(Staff::query()->count())->toBe(2);
});

test('automatic WhatsApp messages need a plan that includes them', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Active, 'plan' => 'essencial'])->save();

    $this->team->update([
        'whatsapp_enabled' => true, 'whatsapp_phone_number_id' => '123456', 'whatsapp_access_token' => 'tok',
        'whatsapp_template_confirmation' => 'confirmacao',
    ]);

    app(CurrentTenant::class)->set($this->team);
    $staff = Staff::factory()->create(['team_id' => $this->team->id]);
    $appointment = Appointment::factory()->create([
        'team_id' => $this->team->id, 'staff_id' => $staff->id,
        'service_id' => Service::factory()->create(['team_id' => $this->team->id])->id,
        'customer_id' => Customer::factory()->create(['team_id' => $this->team->id, 'phone' => '11987654321', 'whatsapp_opt_in_at' => now()])->id,
    ]);

    expect(app(QueueAppointmentWhatsApp::class)->handle($appointment, WhatsAppMessageKind::Confirmation))->toBeNull();
});
