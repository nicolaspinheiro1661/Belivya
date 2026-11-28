<?php

use App\Data\CurrentTenant;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Livewire\Livewire;

/**
 * Belivya dashboard indicators: client total, this month's revenue,
 * expenses and balance (owner/admin only), charts and next appointments.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->staffUser = User::factory()->create();

    $this->team = Team::factory()->create(['timezone' => 'UTC', 'currency' => 'BRL']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);

    $this->travelTo(now()->setDate(2026, 11, 16)->setTime(8, 0));

    app(CurrentTenant::class)->set($this->team);

    // Complete setup so the metrics (not the onboarding checklist) render.
    $this->staff = Staff::factory()->create(['team_id' => $this->team->id]);
    $this->service = Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Massagem']);
    AvailabilityRule::factory()->window(1, '09:00', '17:00')->create(['team_id' => $this->team->id, 'staff_id' => $this->staff->id]);
});

test('owners see client total, revenue, expenses, balance and charts', function () {
    Customer::factory()->count(3)->create(['team_id' => $this->team->id]);

    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'amount_minor' => 50000, 'occurred_on' => '2026-11-05']);
    FinancialTransaction::factory()->expense()->create(['team_id' => $this->team->id, 'amount_minor' => 20000, 'occurred_on' => '2026-11-06']);
    FinancialTransaction::factory()->pending()->create(['team_id' => $this->team->id, 'amount_minor' => 7000, 'occurred_on' => '2026-11-07']);
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'amount_minor' => 30000, 'occurred_on' => '2026-09-10']);

    $this->actingAs($this->owner);

    $component = Livewire::test('pages::dashboard.index', ['current_team' => $this->team]);

    expect($component->get('totalCustomers'))->toBe(3)
        ->and($component->get('financeSummary'))->toBe(['income' => 50000, 'expense' => 20000, 'balance' => 30000, 'receivable' => 7000]);

    $chart = $component->get('revenueChart');
    expect($chart)->toHaveCount(6)
        ->and($chart[5]['total'])->toBe(50000)
        ->and($chart[3]['total'])->toBe(30000);

    $component->assertSee('Revenue this month')->assertSee('500.00');
});

test('staff-role members never see financial figures on the dashboard', function () {
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'amount_minor' => 123400, 'occurred_on' => '2026-11-05']);

    $this->actingAs($this->staffUser)
        ->get(route('dashboard', ['current_team' => $this->team->slug]))
        ->assertOk()
        ->assertDontSee('Revenue this month')
        ->assertDontSee('1,234.00')
        ->assertSee('Registered clients');
});

test('the dashboard lists the next appointments and the 7-day chart', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Joana Next']);

    Appointment::factory()->between('2026-11-18 10:00:00', '2026-11-18 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $this->staff->id, 'service_id' => $this->service->id, 'customer_id' => $customer->id,
    ]);

    $this->actingAs($this->owner);

    $component = Livewire::test('pages::dashboard.index', ['current_team' => $this->team])
        ->assertSee('Joana Next')
        ->assertSee('Massagem');

    $chart = $component->get('appointmentsChart');
    expect($chart)->toHaveCount(7)
        ->and($chart[2]['count'])->toBe(1)
        ->and($chart[0]['count'])->toBe(0);
});
