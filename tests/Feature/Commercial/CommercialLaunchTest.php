<?php

use App\Actions\Admin\PlatformMetrics;
use App\Actions\Billing\SubscriptionManager;
use App\Data\CurrentTenant;
use App\Enums\SubscriptionStatus;
use App\Enums\TeamRole;
use App\Mail\DemoRequestReceivedMail;
use App\Models\AdminAuditLog;
use App\Models\Customer;
use App\Models\DemoRequest;
use App\Models\Plan;
use App\Models\Scopes\TenantScope;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * Phase 5 commercial launch: the R$ 497 setup fee + R$ 99/month offer,
 * the platform owner's admin panel, demo requests, the isolated demo
 * clinic and the commercial landing page.
 */
beforeEach(function () {
    config([
        'belivya.mercadopago.access_token' => 'TEST-ACCESS-TOKEN',
        'belivya.mercadopago.webhook_secret' => 'mp-webhook-secret',
        'belivya.mercadopago.base_url' => 'https://api.mercadopago.test',
        'belivya.admin.require_two_factor' => false,
    ]);

    Plan::flush();

    $this->admin = User::factory()->create();
    $this->admin->forceFill(['is_platform_admin' => true])->save();

    $this->owner = User::factory()->create(['email' => 'dona@clinica.test']);
    $this->team = Team::factory()->create(['slug' => 'clinica-real']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
});

function launchSubscription(Team $team): Subscription
{
    return Subscription::query()->withoutGlobalScope(TenantScope::class)->where('team_id', $team->id)->firstOrFail();
}

test('the launch offer is one plan for sale: R$ 99 per month plus R$ 497 setup', function () {
    $forSale = Subscription::plansForSale();

    expect($forSale)->toHaveCount(1)
        ->and(reset($forSale))->toMatchArray(['price_minor' => 9900, 'setup_fee_minor' => 49700])
        // Higher plans are prepared but not sold yet.
        ->and(Subscription::plans())->toHaveKeys(['profissional', 'premium']);
});

test('the setup fee is charged first and only a payment read from the API marks it paid', function () {
    Http::fake([
        'api.mercadopago.test/checkout/preferences' => Http::response(['id' => 'pref_1', 'init_point' => 'https://www.mercadopago.com.br/checkout/v1/redirect?pref_id=pref_1'], 201),
        'api.mercadopago.test/v1/payments/555' => Http::response(['id' => 555, 'status' => 'approved', 'transaction_amount' => 497, 'external_reference' => 'setup:team:'.$this->team->id.':plan:essencial']),
    ]);

    $result = app(SubscriptionManager::class)->checkout($this->team, 'essencial', 'dona@clinica.test');

    expect($result['redirect'])->toContain('pref_id=pref_1');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/checkout/preferences')
        && $request['external_reference'] === 'setup:team:'.$this->team->id.':plan:essencial'
        && $request['items'][0]['unit_price'] == 497);

    // The browser coming back says "approved", but nothing changes until
    // the server reads the payment.
    expect(launchSubscription($this->team)->setup_fee_paid_at)->toBeNull();

    $this->actingAs($this->owner)
        ->get(route('billing.return', ['current_team' => $this->team->slug, 'payment_id' => '555', 'status' => 'approved', 'external_reference' => 'setup:team:'.$this->team->id.':plan:essencial']))
        ->assertRedirect(route('billing.index', ['current_team' => $this->team->slug]));

    $subscription = launchSubscription($this->team);
    expect($subscription->setup_fee_paid_at)->not->toBeNull()
        ->and($subscription->setupFeeDue())->toBeFalse();

    $payment = SubscriptionPayment::query()->withoutGlobalScope(TenantScope::class)->sole();
    expect($payment)->kind->toBe('setup')->amount_minor->toBe(49700)->status->toBe('approved');
});

test('a payment of another clinic or not approved never marks the setup fee paid', function () {
    $other = Team::factory()->create();

    Http::fake([
        'api.mercadopago.test/v1/payments/600' => Http::response(['id' => 600, 'status' => 'pending', 'transaction_amount' => 497, 'external_reference' => 'setup:team:'.$this->team->id.':plan:essencial']),
        'api.mercadopago.test/v1/payments/601' => Http::response(['id' => 601, 'status' => 'approved', 'transaction_amount' => 1, 'external_reference' => 'something-else']),
    ]);

    app(SubscriptionManager::class)->for($this->team);

    app(SubscriptionManager::class)->recordSetupPayment('600');
    expect(app(SubscriptionManager::class)->recordSetupPayment('601'))->toBeNull()
        ->and(launchSubscription($this->team)->setup_fee_paid_at)->toBeNull();

    // A return URL naming another clinic's reference is not even read.
    $this->actingAs($this->owner)
        ->get(route('billing.return', ['current_team' => $this->team->slug, 'payment_id' => '601', 'external_reference' => 'setup:team:'.$other->id.':plan:essencial']));

    Http::assertSentCount(2);
});

test('the admin panel is invisible to everyone but platform admins', function () {
    $this->actingAs($this->owner)->get(route('admin.dashboard'))->assertNotFound();
    $this->actingAs($this->owner)->get(route('admin.clinics.show', $this->team->id))->assertNotFound();

    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.clinics'))->assertOk()->assertSee('clinica-real');
    $this->actingAs($this->admin)->get(route('admin.payments'))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.plans'))->assertOk();
    $this->actingAs($this->admin)->get(route('admin.leads'))->assertOk();
});

test('the admin panel requires two-factor authentication when configured', function () {
    config(['belivya.admin.require_two_factor' => true]);

    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertRedirect(route('security.edit'));

    $this->admin->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
});

test('suspending and reactivating a clinic follows the contract and is audited', function () {
    app(SubscriptionManager::class)->for($this->team);

    $page = Livewire::actingAs($this->admin)->test('pages::admin.clinic', ['team' => (string) $this->team->id]);

    $page->set('reason', 'x')->call('suspend')->assertHasErrors('reason');

    $page->set('reason', 'Contrato em atraso há 30 dias')->call('suspend')->assertHasNoErrors();

    expect(launchSubscription($this->team))
        ->status->toBe(SubscriptionStatus::Suspended)
        ->hasAccess()->toBeFalse();

    $page->set('reason', 'Pagamento regularizado')->call('reactivate')->assertHasNoErrors();

    expect(launchSubscription($this->team)->status)->not->toBe(SubscriptionStatus::Suspended);

    $page->set('reason', 'Cortesia comercial')->set('trialDays', 10)->call('extendTrial')->assertHasNoErrors();
    $page->set('reason', 'Implantação incluída no contrato')->call('waiveSetupFee')->assertHasNoErrors();

    expect(launchSubscription($this->team)->setupFeeDue())->toBeFalse()
        ->and(AdminAuditLog::query()->where('team_id', $this->team->id)->pluck('action')->all())
        ->toEqualCanonicalizing(['clinic.suspended', 'clinic.reactivated', 'clinic.trial_extended', 'clinic.setup_fee_waived'])
        ->and(AdminAuditLog::query()->pluck('user_id')->unique()->all())->toBe([$this->admin->id]);
});

test('the admin can change plan prices but never take every plan off sale', function () {
    Subscription::plans();
    $plan = Plan::query()->where('key', 'essencial')->firstOrFail();

    Livewire::actingAs($this->admin)
        ->test('pages::admin.plans')
        ->call('edit', $plan->id)
        ->set('price', '119,00')
        ->call('save')
        ->assertHasNoErrors();

    expect(Subscription::plans()['essencial']['price_minor'])->toBe(11900);

    Livewire::actingAs($this->admin)
        ->test('pages::admin.plans')
        ->call('edit', $plan->id)
        ->set('available', false)
        ->call('save')
        ->assertHasErrors();

    expect(Subscription::plansForSale())->toHaveKey('essencial');
});

test('platform metrics count real clinics and approved payments only', function () {
    app(SubscriptionManager::class)->for($this->team);

    $demo = Team::factory()->create();
    $demo->forceFill(['is_demo' => true])->save();
    app(SubscriptionManager::class)->for($demo);

    $subscription = launchSubscription($this->team);
    SubscriptionPayment::query()->withoutGlobalScope(TenantScope::class)->create(['team_id' => $this->team->id, 'subscription_id' => $subscription->id, 'provider_payment_id' => 'payment:1', 'amount_minor' => 49700, 'status' => 'approved', 'paid_at' => now(), 'kind' => 'setup']);
    SubscriptionPayment::query()->withoutGlobalScope(TenantScope::class)->create(['team_id' => $this->team->id, 'subscription_id' => $subscription->id, 'provider_payment_id' => 'payment:2', 'amount_minor' => 9900, 'status' => 'rejected', 'paid_at' => null, 'kind' => 'monthly']);

    $metrics = app(PlatformMetrics::class)->compute();

    expect($metrics['clinics'])->toBe(1)
        ->and($metrics['setup_fees_minor'])->toBe(49700)
        ->and($metrics['revenue_30d_minor'])->toBe(49700)
        ->and($metrics['mrr_minor'])->toBe(0);
});

test('a demo request is stored with consent and sent to sales', function () {
    Mail::fake();
    config(['belivya.sales.email' => 'vendas@belivya.test']);

    Livewire::test('pages::marketing.demo-request')
        ->set('name', 'Maria')
        ->set('clinicName', 'Studio Maria')
        ->set('email', 'Maria@Studio.test')
        ->set('phone', '(21) 99876-5432')
        ->call('submit')
        ->assertHasErrors('consent')
        ->set('consent', true)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('sent', true);

    expect(DemoRequest::query()->sole())
        ->email->toBe('maria@studio.test')
        ->status->toBe('new')
        ->contact_consent_at->not->toBeNull();

    Mail::assertQueued(DemoRequestReceivedMail::class);
});

test('the honeypot silently drops bot submissions', function () {
    Livewire::test('pages::marketing.demo-request')
        ->set('website', 'http://spam.test')
        ->call('submit')
        ->assertSet('sent', true);

    expect(DemoRequest::query()->count())->toBe(0);
});

test('the demo clinic is seeded fictitious, marked as demo and kept apart from real data', function () {
    $this->artisan('belivya:demo')->assertSuccessful();

    $demo = Team::query()->where('slug', 'clinica-bella')->sole();
    app(CurrentTenant::class)->set($demo);

    expect($demo->is_demo)->toBeTrue()
        ->and(Customer::query()->count())->toBeGreaterThan(0)
        ->and(Customer::query()->whereNotNull('phone')->count())->toBe(0)
        ->and(Customer::query()->where('email', 'not like', '%@clinicabella.demo')->count())->toBe(0);

    app(CurrentTenant::class)->clear();

    // The demo never shows up in the platform numbers or the sitemap.
    expect(app(PlatformMetrics::class)->compute()['clinics'])->toBe(0);
    $this->get(route('sitemap'))->assertDontSee('clinica-bella');
    $this->get(route('booking.show', ['tenant' => 'clinica-bella']))->assertOk()->assertSee('noindex', false);
});

test('the demo command refuses to run in production without demo mode', function () {
    app()->detectEnvironment(fn (): string => 'production');
    config(['belivya.demo.enabled' => false]);

    $this->artisan('belivya:demo')->assertFailed();

    app()->detectEnvironment(fn (): string => 'testing');

    expect(Team::query()->where('slug', 'clinica-bella')->exists())->toBeFalse();
});

test('the landing page sells with real content only', function () {
    config(['belivya.sales.whatsapp' => null]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-test="cta-demo"', false)
        ->assertSee('497')
        ->assertSee('99')
        ->assertDontSee('wa.me/', false);

    config(['belivya.sales.whatsapp' => '5511999990000']);

    $this->get(route('home'))->assertOk()->assertSee('wa.me/5511999990000', false);
});
