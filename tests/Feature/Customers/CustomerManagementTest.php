<?php

use App\Data\CurrentTenant;
use App\Enums\AppointmentStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

/**
 * Customers module (Belivya): list, search, create/edit with phone-or-email
 * validation, per-clinic email uniqueness, client history, role rules and
 * tenant isolation.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->staffUser = User::factory()->create();

    $this->team = Team::factory()->create(['timezone' => 'UTC', 'currency' => 'BRL']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);

    app(CurrentTenant::class)->set($this->team);
});

/**
 * Create a record that belongs to another clinic: the tenant guard refuses
 * cross-tenant creates while a context is active, so it is lifted briefly.
 *
 * @template T
 *
 * @param  callable(): T  $create
 * @return T
 */
function asForeignTenant(callable $create): mixed
{
    $tenant = app(CurrentTenant::class)->get();
    app(CurrentTenant::class)->clear();

    try {
        return $create();
    } finally {
        app(CurrentTenant::class)->set($tenant);
    }
}

test('every member can open the client list', function () {
    Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Marina Souza']);

    $this->actingAs($this->staffUser)
        ->get(route('customers.index', ['current_team' => $this->team->slug]))
        ->assertOk()
        ->assertSee('Marina Souza');
});

test('an owner can register a client known only by phone', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->call('openCreateForm')
        ->set('name', 'Beatriz Lima')
        ->set('phone', '(11) 98765-4321')
        ->set('notes', 'Prefers afternoon appointments.')
        ->call('saveCustomer')
        ->assertHasNoErrors();

    expect(Customer::query()->firstOrFail())
        ->name->toBe('Beatriz Lima')
        ->phone->toBe('(11) 98765-4321')
        ->email->toBeNull()
        ->notes->toBe('Prefers afternoon appointments.')
        ->team_id->toBe($this->team->id);
});

test('a phone or an email is required', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->set('name', 'No Contact')
        ->call('saveCustomer')
        ->assertHasErrors(['phone', 'email']);

    expect(Customer::query()->count())->toBe(0);
});

test('invalid phone and email formats are rejected', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->set('name', 'Bad Data')
        ->set('phone', 'call me')
        ->set('email', 'not-an-email')
        ->call('saveCustomer')
        ->assertHasErrors(['phone', 'email']);
});

test('an email can be used by one client per clinic, case-insensitively', function () {
    Customer::factory()->create(['team_id' => $this->team->id, 'email' => 'ana@example.com']);

    asForeignTenant(fn () => Customer::factory()->create(['team_id' => Team::factory()->create()->id, 'email' => 'bia@example.com']));

    $this->actingAs($this->owner);

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->set('name', 'Duplicate')
        ->set('email', 'ANA@example.com')
        ->call('saveCustomer')
        ->assertHasErrors(['email' => 'unique']);

    // Another clinic using the same email does not block this clinic.
    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->set('name', 'Bia')
        ->set('email', 'bia@example.com')
        ->call('saveCustomer')
        ->assertHasNoErrors();
});

test('an owner can edit a client', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Old', 'email' => 'old@example.com']);

    $this->actingAs($this->owner);

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->call('editCustomer', $customer->id)
        ->assertSet('name', 'Old')
        ->set('name', 'New Name')
        ->set('phone', '11 3456-7890')
        ->call('saveCustomer')
        ->assertHasNoErrors();

    expect($customer->fresh())->name->toBe('New Name')->phone->toBe('11 3456-7890');
});

test('staff-role members cannot create or edit clients', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id]);

    $this->actingAs($this->staffUser);

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->call('openCreateForm')
        ->assertForbidden();

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->call('editCustomer', $customer->id)
        ->assertForbidden();
});

test('the search matches name, email and phone digits', function () {
    Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Carla Mendes', 'phone' => '(21) 99876-5432', 'email' => 'carla@example.com']);
    Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Daniela Rocha', 'phone' => null, 'email' => 'dani@example.com']);

    $this->actingAs($this->owner);

    Livewire::test('pages::customers.index', ['current_team' => $this->team])
        ->set('search', 'mendes')
        ->assertSee('Carla Mendes')
        ->assertDontSee('Daniela Rocha')
        ->set('search', '998765')
        ->assertSee('Carla Mendes')
        ->assertDontSee('Daniela Rocha')
        ->set('search', 'dani@')
        ->assertSee('Daniela Rocha')
        ->assertDontSee('Carla Mendes')
        ->set('search', 'zzz-nobody')
        ->assertSee('No client found');
});

test('the client page shows history and payments to the owner', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Elisa Prado', 'notes' => 'Sensitive skin.']);
    $staff = Staff::factory()->create(['team_id' => $this->team->id, 'name' => 'Dra. Ana']);
    $service = Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Peeling']);

    Appointment::factory()->status(AppointmentStatus::Completed)->between('2026-01-10 10:00:00', '2026-01-10 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'customer_id' => $customer->id,
    ]);

    FinancialTransaction::factory()->create([
        'team_id' => $this->team->id, 'customer_id' => $customer->id, 'description' => 'Peeling payment', 'amount_minor' => 25000,
    ]);

    $this->actingAs($this->owner)
        ->get(route('customers.show', ['current_team' => $this->team->slug, 'customer' => $customer->id]))
        ->assertOk()
        ->assertSee('Elisa Prado')
        ->assertSee('Sensitive skin.')
        ->assertSee('Peeling')
        ->assertSee('Dra. Ana')
        ->assertSee('Peeling payment')
        ->assertSee('250.00');
});

test('staff-role members see only their own appointments and no payments on the client page', function () {
    $membership = $this->team->memberships()->where('user_id', $this->staffUser->id)->firstOrFail();
    $ownStaff = Staff::factory()->create(['team_id' => $this->team->id, 'membership_id' => $membership->id]);
    $otherStaff = Staff::factory()->create(['team_id' => $this->team->id]);
    $customer = Customer::factory()->create(['team_id' => $this->team->id]);

    $ownService = Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Own Facial']);
    $otherService = Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Other Laser']);

    Appointment::factory()->between('2027-01-10 10:00:00', '2027-01-10 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $ownStaff->id, 'service_id' => $ownService->id, 'customer_id' => $customer->id,
    ]);
    Appointment::factory()->between('2027-01-11 10:00:00', '2027-01-11 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $otherStaff->id, 'service_id' => $otherService->id, 'customer_id' => $customer->id,
    ]);
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'customer_id' => $customer->id, 'description' => 'Secret payment']);

    $this->actingAs($this->staffUser)
        ->get(route('customers.show', ['current_team' => $this->team->slug, 'customer' => $customer->id]))
        ->assertOk()
        ->assertSee('Own Facial')
        ->assertDontSee('Other Laser')
        ->assertDontSee('Secret payment')
        ->assertDontSee('Payment history');
});

test('a client of another clinic is a plain 404', function () {
    $foreign = asForeignTenant(fn () => Customer::factory()->create(['team_id' => Team::factory()->create()->id]));

    $this->actingAs($this->owner)
        ->get(route('customers.show', ['current_team' => $this->team->slug, 'customer' => $foreign->id]))
        ->assertNotFound();

    // The tenant scope hides foreign rows: Livewire actions fail with a
    // not-found, rendered as a 404 over HTTP.
    expect(fn () => Livewire::actingAs($this->owner)
        ->test('pages::customers.index', ['current_team' => $this->team])
        ->call('editCustomer', $foreign->id))
        ->toThrow(ModelNotFoundException::class);
});
