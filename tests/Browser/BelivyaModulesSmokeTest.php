<?php

use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;

/**
 * Real-browser smoke tests for the Belivya modules: every new page renders
 * without JavaScript errors and passes the axe accessibility audit, and
 * the main create flows work end to end in the browser.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->team = Team::factory()->create(['currency' => 'BRL']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->owner->switchTeam($this->team);

    $staff = Staff::factory()->create(['team_id' => $this->team->id, 'specialties' => 'Laser']);
    $service = Service::factory()->create(['team_id' => $this->team->id, 'price_minor' => 15000]);
    $service->staff()->attach($staff);
    AvailabilityRule::factory()->window(1, '09:00', '17:00')->create(['team_id' => $this->team->id, 'staff_id' => $staff->id]);

    $this->customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Larissa Smoke', 'phone' => '(11) 90000-0000']);

    Appointment::factory()->create([
        'team_id' => $this->team->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'customer_id' => $this->customer->id,
    ]);

    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'customer_id' => $this->customer->id, 'description' => 'Smoke income']);
    FinancialTransaction::factory()->expense()->create(['team_id' => $this->team->id, 'description' => 'Smoke expense']);

    $this->actingAs($this->owner);
});

/**
 * Headless Chrome renders no animation frames, so Flux dialogs stay at
 * opacity 0; finish the transitions so axe audits the visible end state.
 */
function finishDialogAnimations(mixed $page): void
{
    $page->script('document.querySelectorAll("dialog[open]").forEach((dialog) => dialog.getAnimations({subtree: true}).forEach((animation) => { try { animation.finish() } catch (error) { animation.cancel() } }))');
}

test('the clients page and client profile are accessible and error free', function () {
    visit(route('customers.index', ['current_team' => $this->team->slug], absolute: false))
        ->assertSee('Larissa Smoke')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();

    visit(route('customers.show', ['current_team' => $this->team->slug, 'customer' => $this->customer->id], absolute: false))
        ->assertSee('Appointment history')
        ->assertSee('Smoke income')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();
});

test('a client can be registered through the browser', function () {
    $page = visit(route('customers.index', ['current_team' => $this->team->slug], absolute: false))
        ->click('@add-customer-button')
        ->assertSee('Phone or email is required');

    finishDialogAnimations($page);

    $page->assertNoAccessibilityIssues()
        ->fill('[data-test="customer-name-input"] input, input[data-test="customer-name-input"]', 'Nova Cliente')
        ->fill('[data-test="customer-phone-input"] input, input[data-test="customer-phone-input"]', '(21) 98888-7777')
        ->click('@customer-save-button')
        ->assertSee('Nova Cliente')
        ->assertNoJavascriptErrors();

    expect(Customer::query()->where('name', 'Nova Cliente')->exists())->toBeTrue();
});

test('the finance page and transaction form are accessible and error free', function () {
    $page = visit(route('finance.index', ['current_team' => $this->team->slug], absolute: false))
        ->assertSee('Smoke expense')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues()
        ->click('@add-income-button')
        ->assertSee('Only paid transactions count in the indicators.');

    finishDialogAnimations($page);

    $page->assertNoJavascriptErrors()->assertNoAccessibilityIssues();
});

test('the clinic settings page is accessible and error free', function () {
    visit(route('clinic.settings', ['current_team' => $this->team->slug], absolute: false))
        ->assertSee('Clinic details')
        ->assertSee('Opening hours')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();
});

test('the week and month calendar views are accessible and error free', function () {
    visit(route('calendar.index', ['current_team' => $this->team->slug, 'view' => 'week'], absolute: false))
        ->assertSee('Week')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();

    visit(route('calendar.index', ['current_team' => $this->team->slug, 'view' => 'month'], absolute: false))
        ->assertSee('Month')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();
});

test('the dashboard with financial indicators is accessible and error free', function () {
    visit(route('dashboard', ['current_team' => $this->team->slug], absolute: false))
        ->assertSee('Revenue this month')
        ->assertSee('Next appointments')
        ->assertNoJavascriptErrors()
        ->assertNoAccessibilityIssues();
});
