<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;

/**
 * Phase 4 in a real browser, on a phone and on desktop: sign-up with the
 * LGPD consent, login, the subscription page, the LGPD request form and
 * the legal pages all work, without JavaScript errors and passing the
 * accessibility audit.
 */
function finishLaunchAnimations(mixed $page): void
{
    $page->script('document.getAnimations().forEach((animation) => { try { animation.finish() } catch (error) { animation.cancel() } })');
}

test('a clinic owner signs up on a phone, accepting the terms', function () {
    $page = visit('/register')->on()->mobile()->assertSee('Create an account');

    $page->fill('name', 'Dona Clínica')
        ->fill('email', 'dona@clinica-mobile.test')
        ->fill('password', 'Sup3r-Secret-Pass!')
        ->fill('password_confirmation', 'Sup3r-Secret-Pass!')
        ->check('@register-terms')
        ->click('@register-user-button')
        ->assertSee('verify')
        ->assertNoJavascriptErrors();

    $user = User::query()->where('email', 'dona@clinica-mobile.test')->firstOrFail();

    expect($user->terms_accepted_at)->not->toBeNull()
        ->and($user->terms_version)->toBe(config('belivya.legal.terms_version'));
});

test('an owner logs in on a phone and reaches the dashboard', function () {
    $user = User::factory()->create(['email' => 'login@clinica.test']);
    $team = Team::factory()->create();
    $team->members()->attach($user, ['role' => TeamRole::Owner->value]);
    $user->switchTeam($team);

    visit('/login')->on()->mobile()
        ->fill('email', 'login@clinica.test')
        ->fill('password', 'password')
        ->click('@login-button')
        ->assertPathIs('/'.$team->slug.'/dashboard')
        ->assertNoJavascriptErrors();
});

test('the subscription page is accessible and error free', function () {
    config(['belivya.billing.enforced' => true]);

    $owner = User::factory()->create();
    $team = Team::factory()->create();
    $team->members()->attach($owner, ['role' => TeamRole::Owner->value]);
    $owner->switchTeam($team);
    $this->actingAs($owner);

    $page = visit(route('billing.index', ['current_team' => $team->slug], absolute: false))
        ->assertSee('Free trial')
        ->assertSee('Essencial')
        ->assertSee('Profissional')
        ->assertSee('Premium')
        ->assertNoJavascriptErrors();

    finishLaunchAnimations($page);
    $page->assertNoAccessibilityIssues();
});

test('the LGPD request form and the legal pages are accessible on a phone', function () {
    $team = Team::factory()->create(['slug' => 'clinica-lgpd']);

    $page = visit('/clinica-lgpd/privacy-request')->on()->mobile()
        ->assertSee('Privacy and your data')
        ->assertNoJavascriptErrors();

    finishLaunchAnimations($page);
    $page->assertNoAccessibilityIssues();

    visit('/terms')->on()->mobile()->assertSee('Termos de Uso')->assertNoJavascriptErrors()->assertNoAccessibilityIssues();
    visit('/privacy')->on()->mobile()->assertSee('Política de Privacidade')->assertNoJavascriptErrors()->assertNoAccessibilityIssues();
    visit('/pricing')->on()->mobile()->assertSee('Profissional')->assertNoJavascriptErrors()->assertNoAccessibilityIssues();
});
