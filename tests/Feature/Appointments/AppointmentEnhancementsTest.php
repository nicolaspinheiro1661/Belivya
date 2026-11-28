<?php

use App\Data\CurrentTenant;
use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\TeamRole;
use App\Enums\TransactionType;
use App\Mail\AppointmentCancellationMail;
use App\Mail\AppointmentConfirmationMail;
use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Belivya appointment enhancements: booking an existing client, phone-only
 * clients (no mail), editing notes, registering payments into finance,
 * double-booking protection through the admin form, and the week/month
 * calendar views.
 */
beforeEach(function () {
    Mail::fake();

    $this->owner = User::factory()->create();
    $this->staffUser = User::factory()->create();

    $this->team = Team::factory()->create(['timezone' => 'UTC', 'currency' => 'BRL']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);

    $this->staff = Staff::factory()->create(['team_id' => $this->team->id, 'name' => 'Dra. Paula']);
    $this->service = Service::factory()->create([
        'team_id' => $this->team->id, 'name' => 'Drenagem', 'duration_minutes' => 60,
        'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0, 'price_minor' => 18000,
    ]);
    $this->service->staff()->attach($this->staff);

    AvailabilityRule::factory()->window(1, '09:00', '17:00')->create(['team_id' => $this->team->id, 'staff_id' => $this->staff->id]);

    // 2027-03-08 is a Monday; "now" is the preceding Friday.
    $this->slotStart = CarbonImmutable::parse('2027-03-08T09:00:00', 'UTC');
    $this->travelTo($this->slotStart->subDays(3));

    app(CurrentTenant::class)->set($this->team);
});

function enhancementsCreate(Team $team, Service $service, Staff $staff, CarbonImmutable $slot): Testable
{
    return Livewire::test('pages::appointments.index', ['current_team' => $team])
        ->call('openCreateForm')
        ->set('newServiceId', $service->id)
        ->set('newStaffId', $staff->id)
        ->set('newDate', $slot->format('Y-m-d'))
        ->call('selectNewSlot', $slot->toIso8601String());
}

test('an appointment can be booked for an already registered client', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Gabriela', 'email' => 'gabi@example.com', 'phone' => '11999990000']);

    $this->actingAs($this->owner);

    enhancementsCreate($this->team, $this->service, $this->staff, $this->slotStart)
        ->set('customerLookup', 'Gabi')
        ->call('selectExistingCustomer', $customer->id)
        ->call('createAppointment')
        ->assertHasNoErrors();

    expect(Appointment::query()->firstOrFail()->customer_id)->toBe($customer->id)
        ->and(Customer::query()->count())->toBe(1)
        ->and($customer->fresh()->name)->toBe('Gabriela');

    Mail::assertQueued(AppointmentConfirmationMail::class, fn ($mail): bool => $mail->hasTo('gabi@example.com'));
});

test('a new phone-only client can be booked without sending email', function () {
    $this->actingAs($this->owner);

    enhancementsCreate($this->team, $this->service, $this->staff, $this->slotStart)
        ->set('customerName', 'Helena Dias')
        ->set('customerPhone', '(11) 91234-5678')
        ->call('createAppointment')
        ->assertHasNoErrors();

    $customer = Customer::query()->firstOrFail();
    expect($customer)->name->toBe('Helena Dias')->email->toBeNull()->phone->toBe('(11) 91234-5678');

    Mail::assertNothingQueued();

    // Cancelling the phone-only client's appointment sends no mail either.
    Livewire::test('pages::appointments.index', ['current_team' => $this->team])
        ->call('openCancelModal', Appointment::query()->firstOrFail()->id)
        ->call('confirmCancel');

    Mail::assertNotQueued(AppointmentCancellationMail::class);
});

test('a new client needs a phone or an email', function () {
    $this->actingAs($this->owner);

    enhancementsCreate($this->team, $this->service, $this->staff, $this->slotStart)
        ->set('customerName', 'No Contact')
        ->call('createAppointment')
        ->assertHasErrors(['customerEmail', 'customerPhone']);

    expect(Appointment::query()->count())->toBe(0);
});

test('a taken time is never offered again and a stale pick is refused', function () {
    $this->actingAs($this->owner);

    enhancementsCreate($this->team, $this->service, $this->staff, $this->slotStart)
        ->set('customerName', 'First')
        ->set('customerPhone', '11911112222')
        ->call('createAppointment')
        ->assertHasNoErrors();

    $component = Livewire::test('pages::appointments.index', ['current_team' => $this->team])
        ->call('openCreateForm')
        ->set('newServiceId', $this->service->id)
        ->set('newStaffId', $this->staff->id)
        ->set('newDate', '2027-03-08');

    $offered = collect($component->get('newSlots'))->map(fn ($slot) => $slot->startsAt->toIso8601String());

    expect($offered)->not->toContain($this->slotStart->toIso8601String());

    $component->call('selectNewSlot', $this->slotStart->toIso8601String())
        ->assertHasErrors('newSlot');

    expect(Appointment::query()->count())->toBe(1);
});

test('appointment notes can be edited by authorised members', function () {
    $appointment = Appointment::factory()->between('2027-03-08 10:00:00', '2027-03-08 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $this->staff->id, 'service_id' => $this->service->id,
        'customer_id' => Customer::factory()->create(['team_id' => $this->team->id])->id, 'notes' => null,
    ]);

    $this->actingAs($this->owner);

    Livewire::test('pages::appointments.index', ['current_team' => $this->team])
        ->call('openNotesModal', $appointment->id)
        ->set('editNotes', 'Allergic to latex.')
        ->call('saveNotes')
        ->assertHasNoErrors();

    expect($appointment->fresh()->notes)->toBe('Allergic to latex.');

    // A staff-role member without a linked record cannot edit others' appointments.
    $this->actingAs($this->staffUser);

    Livewire::test('pages::appointments.index', ['current_team' => $this->team])
        ->call('openNotesModal', $appointment->id)
        ->assertForbidden();
});

test('an owner registers a payment for an appointment into finance', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id]);
    $appointment = Appointment::factory()->status(AppointmentStatus::Completed)->between('2027-03-04 10:00:00', '2027-03-04 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $this->staff->id, 'service_id' => $this->service->id, 'customer_id' => $customer->id,
    ]);

    $this->actingAs($this->owner);

    Livewire::test('pages::appointments.index', ['current_team' => $this->team])
        ->set('fromDate', '2027-03-01')
        ->call('openPaymentModal', $appointment->id)
        ->assertSet('paymentAmount', '180,00')
        ->set('paymentMethod', 'credit_card')
        ->call('savePayment')
        ->assertHasNoErrors()
        ->assertSee('180.00');

    expect(FinancialTransaction::query()->firstOrFail())
        ->type->toBe(TransactionType::Income)
        ->amount_minor->toBe(18000)
        ->payment_method->toBe(PaymentMethod::CreditCard)
        ->appointment_id->toBe($appointment->id)
        ->customer_id->toBe($customer->id)
        ->staff_id->toBe($this->staff->id)
        ->description->toBe('Drenagem');
});

test('payment amounts are validated and staff-role members cannot register payments', function () {
    $appointment = Appointment::factory()->between('2027-03-08 10:00:00', '2027-03-08 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $this->staff->id, 'service_id' => $this->service->id,
        'customer_id' => Customer::factory()->create(['team_id' => $this->team->id])->id,
    ]);

    $this->actingAs($this->owner);

    Livewire::test('pages::appointments.index', ['current_team' => $this->team])
        ->call('openPaymentModal', $appointment->id)
        ->set('paymentAmount', '0')
        ->call('savePayment')
        ->assertHasErrors('paymentAmount');

    $this->actingAs($this->staffUser);

    Livewire::test('pages::appointments.index', ['current_team' => $this->team])
        ->call('openPaymentModal', $appointment->id)
        ->assertForbidden();

    expect(FinancialTransaction::query()->count())->toBe(0);
});

test('the calendar offers day, week and month views', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Isabela Week']);
    Appointment::factory()->between('2027-03-09 10:00:00', '2027-03-09 11:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $this->staff->id, 'service_id' => $this->service->id, 'customer_id' => $customer->id,
    ]);

    $this->actingAs($this->owner);

    $calendar = Livewire::test('pages::appointments.calendar', ['current_team' => $this->team])
        ->set('day', '2027-03-08')
        ->call('setView', 'week')
        ->assertSee('Isabela Week');

    $week = $calendar->get('weekColumns');
    expect($week)->toHaveCount(7)
        ->and($week[0]['date'])->toBe('2027-03-08')
        ->and($week[1]['blocks'])->toHaveCount(1);

    $calendar->call('goToNextDay')->assertSet('day', '2027-03-15')
        ->call('goToPreviousDay')->assertSet('day', '2027-03-08');

    $calendar->call('setView', 'month')->assertSee('Isabela Week');

    $month = collect($calendar->get('monthWeeks'))->flatten(1)->keyBy('date');
    expect($month['2027-03-09']['total'])->toBe(1)
        ->and($month['2027-03-01']['inMonth'])->toBeTrue();

    $calendar->call('openDay', '2027-03-09')
        ->assertSet('view', 'day')
        ->assertSet('day', '2027-03-09');

    $calendar->call('setView', 'invalid')->assertSet('view', 'day');
});
