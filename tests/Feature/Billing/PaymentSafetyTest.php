<?php

use App\Actions\Billing\SubscriptionManager;
use App\Data\CurrentTenant;
use App\Enums\SubscriptionStatus;
use App\Enums\TeamRole;
use App\Models\Plan;
use App\Models\Scopes\TenantScope;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * Pre-launch payment audit: no double subscriptions at Mercado Pago, no way
 * around the grace period, manual suspensions and cancellations survive
 * late notifications, and the setup fee must actually be paid in full.
 */
beforeEach(function () {
    config([
        'belivya.billing.enforced' => true,
        'belivya.mercadopago.access_token' => 'TEST-ACCESS-TOKEN',
        'belivya.mercadopago.webhook_secret' => 'mp-webhook-secret',
        'belivya.mercadopago.base_url' => 'https://api.mercadopago.test',
        'belivya.billing.plans' => [
            'essencial' => ['name' => 'Belivya', 'price_minor' => 9900, 'setup_fee_minor' => 49700, 'staff_limit' => null, 'whatsapp' => true, 'features' => ['online_booking'], 'available' => true],
        ],
    ]);

    Plan::flush();

    $this->owner = User::factory()->create(['email' => 'dona@clinica.test']);
    $this->team = Team::factory()->create(['slug' => 'clinica-segura']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
});

function safetySubscription(Team $team): Subscription
{
    return Subscription::query()->withoutGlobalScope(TenantScope::class)->where('team_id', $team->id)->firstOrFail();
}

function signedMercadoPagoWebhook(mixed $test, string $type, string $dataId): mixed
{
    $ts = (string) now()->timestamp;
    $requestId = 'req-'.$dataId;
    $manifest = 'id:'.(ctype_alnum($dataId) ? strtolower($dataId) : $dataId).';request-id:'.$requestId.';ts:'.$ts.';';

    return $test->call('POST', '/webhooks/mercadopago?data.id='.$dataId.'&type='.$type, [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SIGNATURE' => 'ts='.$ts.',v1='.hash_hmac('sha256', $manifest, 'mp-webhook-secret'),
        'HTTP_X_REQUEST_ID' => $requestId,
    ], json_encode(['type' => $type, 'data' => ['id' => $dataId]]));
}

test('a new checkout cancels the abandoned subscription first, so the clinic is never charged twice', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Pending, 'provider_subscription_id' => 'pre_old', 'setup_fee_paid_at' => now()])->save();

    Http::fake([
        'api.mercadopago.test/preapproval/pre_old' => Http::sequence()
            ->push(['id' => 'pre_old', 'status' => 'pending'])
            ->push(['id' => 'pre_old', 'status' => 'cancelled']),
        'api.mercadopago.test/preapproval' => Http::response(['id' => 'pre_new', 'status' => 'pending', 'init_point' => 'https://mp.test/checkout/pre_new'], 201),
    ]);

    app(CurrentTenant::class)->set($this->team);

    Livewire::actingAs($this->owner)
        ->test('pages::billing.index', ['current_team' => $this->team])
        ->call('choosePlan', 'essencial')
        ->assertRedirect('https://mp.test/checkout/pre_new');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && $request->url() === 'https://api.mercadopago.test/preapproval/pre_old'
        && $request['status'] === 'cancelled');

    expect(safetySubscription($this->team)->provider_subscription_id)->toBe('pre_new');
});

test('an already authorized subscription is applied instead of creating a second one', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Pending, 'provider_subscription_id' => 'pre_live', 'pending_plan' => 'essencial', 'setup_fee_paid_at' => now()])->save();

    Http::fake(['api.mercadopago.test/preapproval/pre_live' => Http::response(['id' => 'pre_live', 'status' => 'authorized'])]);

    app(CurrentTenant::class)->set($this->team);

    Livewire::actingAs($this->owner)
        ->test('pages::billing.index', ['current_team' => $this->team])
        ->call('choosePlan', 'essencial')
        ->assertNoRedirect();

    Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
    expect(safetySubscription($this->team))->status->toBe(SubscriptionStatus::Active)->provider_subscription_id->toBe('pre_live');
});

test('an overdue clinic is not reactivated by a subscription notice while its charge is still rejected', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['status' => SubscriptionStatus::Active, 'provider_subscription_id' => 'pre_123', 'setup_fee_paid_at' => now()])->save();

    Http::fake([
        'api.mercadopago.test/authorized_payments/8001' => Http::response(['id' => 8001, 'preapproval_id' => 'pre_123', 'transaction_amount' => 99, 'status' => 'recycling', 'payment' => ['status' => 'rejected']]),
        'api.mercadopago.test/authorized_payments/8002' => Http::response(['id' => 8002, 'preapproval_id' => 'pre_123', 'transaction_amount' => 99, 'status' => 'processed', 'payment' => ['status' => 'approved']]),
        'api.mercadopago.test/preapproval/pre_123' => Http::response(['id' => 'pre_123', 'status' => 'authorized']),
    ]);

    signedMercadoPagoWebhook($this, 'subscription_authorized_payment', '8001')->assertOk();
    $graceEndsAt = safetySubscription($this->team)->grace_ends_at;

    signedMercadoPagoWebhook($this, 'subscription_preapproval', 'pre_123')->assertOk();

    expect(safetySubscription($this->team))
        ->status->toBe(SubscriptionStatus::PastDue)
        ->grace_ends_at->toEqual($graceEndsAt);

    // The retry is approved: now the clinic is Active again.
    signedMercadoPagoWebhook($this, 'subscription_authorized_payment', '8002')->assertOk();

    expect(safetySubscription($this->team))->status->toBe(SubscriptionStatus::Active)->grace_ends_at->toBeNull();
});

test('an approved charge keeps a manual suspension and does not revive a cancelled subscription', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill([
        'status' => SubscriptionStatus::Suspended,
        'suspension_reason' => 'Contrato em revisão',
        'status_before_suspension' => SubscriptionStatus::PastDue->value,
        'provider_subscription_id' => 'pre_123',
    ])->save();

    Http::fake(['api.mercadopago.test/authorized_payments/*' => Http::response(['preapproval_id' => 'pre_123', 'transaction_amount' => 99, 'status' => 'processed', 'payment' => ['status' => 'approved']])]);

    signedMercadoPagoWebhook($this, 'subscription_authorized_payment', '9001')->assertOk();

    expect(safetySubscription($this->team))
        ->status->toBe(SubscriptionStatus::Suspended)
        ->status_before_suspension->toBe(SubscriptionStatus::Active->value);

    $subscription->refresh()->forceFill(['status' => SubscriptionStatus::Canceled, 'suspension_reason' => null, 'ends_at' => now()->subDay()])->save();

    signedMercadoPagoWebhook($this, 'subscription_authorized_payment', '9002')->assertOk();

    expect(safetySubscription($this->team)->status)->toBe(SubscriptionStatus::Canceled)
        ->and(SubscriptionPayment::query()->withoutGlobalScopes()->count())->toBe(2);
});

test('an approved setup payment below the fee or in another currency does not settle the fee', function () {
    app(SubscriptionManager::class)->for($this->team);
    $reference = 'setup:team:'.$this->team->id.':plan:essencial';

    Http::fake([
        'api.mercadopago.test/v1/payments/701' => Http::response(['id' => 701, 'status' => 'approved', 'transaction_amount' => 1.00, 'currency_id' => 'BRL', 'external_reference' => $reference]),
        'api.mercadopago.test/v1/payments/702' => Http::response(['id' => 702, 'status' => 'approved', 'transaction_amount' => 497.00, 'currency_id' => 'USD', 'external_reference' => $reference]),
        'api.mercadopago.test/v1/payments/703' => Http::response(['id' => 703, 'status' => 'approved', 'transaction_amount' => 497.00, 'currency_id' => 'BRL', 'external_reference' => $reference]),
    ]);

    signedMercadoPagoWebhook($this, 'payment', '701')->assertOk();
    signedMercadoPagoWebhook($this, 'payment', '702')->assertOk();

    expect(safetySubscription($this->team)->setup_fee_paid_at)->toBeNull();

    signedMercadoPagoWebhook($this, 'payment', '703')->assertOk();

    expect(safetySubscription($this->team))->setup_fee_paid_at->not->toBeNull()->setup_payment_id->toBe('703');
});

test('a second paid setup fee is recorded and flagged for refund without changing the first', function () {
    $subscription = app(SubscriptionManager::class)->for($this->team);
    $subscription->forceFill(['setup_fee_paid_at' => now()->subHour(), 'setup_payment_id' => '801'])->save();
    $reference = 'setup:team:'.$this->team->id.':plan:essencial';

    Http::fake(['api.mercadopago.test/v1/payments/802' => Http::response(['id' => 802, 'status' => 'approved', 'transaction_amount' => 497.00, 'currency_id' => 'BRL', 'external_reference' => $reference])]);
    Log::spy();

    signedMercadoPagoWebhook($this, 'payment', '802')->assertOk();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'Duplicate setup fee'))->once();
    expect(safetySubscription($this->team)->setup_payment_id)->toBe('801')
        ->and(SubscriptionPayment::query()->withoutGlobalScopes()->where('provider_payment_id', 'payment:802')->value('status'))->toBe('approved');
});
