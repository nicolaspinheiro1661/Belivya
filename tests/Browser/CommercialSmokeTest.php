<?php

use App\Enums\TeamRole;
use App\Models\DemoRequest;
use App\Models\Team;
use App\Models\User;

/**
 * Phase 5 in a real browser: the commercial landing page, the demo request
 * form on a phone, the guided onboarding and the platform admin panel load
 * without JavaScript errors and pass the axe accessibility audit.
 */
function finishCommercialAnimations(mixed $page): void
{
    $page->script('document.getAnimations().forEach((animation) => { try { animation.finish() } catch (error) { animation.cancel() } })');
}

test('the landing page sells the launch offer and is accessible', function () {
    $page = visit('/')
        ->assertSee('497')
        ->assertVisible('@cta-demo');

    finishCommercialAnimations($page);

    $page->assertNoJavascriptErrors()->assertNoAccessibilityIssues();
});

test('a clinic requests a demonstration from a phone', function () {
    $page = visit('/demonstracao')->on()->mobile()
        ->type('@demo-name', 'Maria Souza');

    $page->type('@demo-clinic', 'Studio Maria')
        ->type('@demo-email', 'maria@studio.test')
        ->type('@demo-phone', '(21) 99876-5432')
        ->check('#demo-consent')
        ->click('@demo-request-submit')
        ->assertSee('Request received')
        ->assertNoJavascriptErrors();

    expect(DemoRequest::query()->where('email', 'maria@studio.test')->exists())->toBeTrue();
});

test('the guided onboarding and the admin panel are accessible', function () {
    $owner = User::factory()->create();
    $owner->forceFill(['is_platform_admin' => true])->save();
    $team = Team::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $owner->switchTeam($team);

    config(['belivya.admin.require_two_factor' => false]);

    $this->actingAs($owner);

    visit(route('onboarding', ['current_team' => $team->slug], absolute: false))
        ->assertSee('Set up your clinic')
        ->assertVisible('@onboarding-next')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();

    visit(route('admin.dashboard', absolute: false))
        ->assertSee('Real figures only')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();

    foreach (['admin.clinics', 'admin.payments', 'admin.plans', 'admin.leads'] as $route) {
        visit(route($route, absolute: false))
            ->assertNoJavascriptErrors()
            ->assertNoAccessibilityIssues();
    }

    visit(route('admin.clinics.show', $team->id, absolute: false))
        ->assertSee($team->name)
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();
});
