<?php

use App\Data\CurrentTenant;
use App\Enums\BrandColor;
use App\Enums\TeamRole;
use App\Models\AvailabilityRule;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Phase 5 guided onboarding: seven steps that save as they go and mark the
 * clinic as set up at the end. Owners and admins only.
 */
beforeEach(function () {
    Storage::fake('public');

    $this->owner = User::factory()->create();
    $this->team = Team::factory()->create(['opening_hours' => null]);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);

    app(CurrentTenant::class)->set($this->team);
    $this->actingAs($this->owner);
});

test('the owner sets up a whole clinic through the seven steps', function () {
    $wizard = Livewire::test('pages::onboarding.index', ['current_team' => $this->team])
        ->set('name', 'Clínica Aurora')
        ->set('phone', '(11) 98765-4321')
        ->set('contactEmail', 'contato@aurora.test')
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 2)
        ->set('logo', UploadedFile::fake()->image('logo.png', 300, 300))
        ->call('next')
        ->assertSet('step', 3)
        ->set('addressLine', 'Rua das Flores, 100')
        ->set('addressCity', 'São Paulo')
        ->set('addressState', 'SP')
        ->set('addressPostalCode', '01310-100')
        ->call('next')
        ->assertSet('step', 4)
        ->call('next')
        ->assertSet('step', 5);

    // Moving on without a professional is refused.
    $wizard->call('next')->assertHasErrors('staffName')->assertSet('step', 5);

    $wizard->set('staffName', 'Ana Souza')
        ->set('staffSpecialties', 'Harmonização')
        ->call('addStaff')
        ->assertHasNoErrors()
        ->call('next')
        ->assertSet('step', 6)
        ->call('next')
        ->assertHasErrors('serviceName')
        ->set('serviceName', 'Limpeza de pele')
        ->set('serviceDuration', 60)
        ->set('servicePrice', '180,00')
        ->call('addService')
        ->assertHasNoErrors()
        ->call('next')
        ->assertSet('step', 7)
        ->set('brandColor', BrandColor::Rose->value)
        ->set('description', 'Estética com carinho.')
        ->call('next')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', ['current_team' => $this->team->slug]));

    $team = $this->team->fresh();
    expect($team)
        ->name->toBe('Clínica Aurora')
        ->contact_email->toBe('contato@aurora.test')
        ->address_city->toBe('São Paulo')
        ->brand_color->toBe(BrandColor::Rose)
        ->description->toBe('Estética com carinho.')
        ->onboarding_completed_at->not->toBeNull()
        ->and($team->logo_path)->not->toBeNull();

    Storage::disk('public')->assertExists($team->logo_path);

    $staff = Staff::query()->sole();
    $service = Service::query()->sole();

    expect($service->price_minor)->toBe(18000)
        ->and($service->staff()->pluck('staff.id')->all())->toBe([$staff->id])
        // Default hours (Monday to Friday) become the professional's availability.
        ->and(AvailabilityRule::query()->where('staff_id', $staff->id)->pluck('weekday')->sort()->values()->all())->toBe([1, 2, 3, 4, 5]);
});

test('invalid data is rejected at each step', function () {
    Livewire::test('pages::onboarding.index', ['current_team' => $this->team])
        ->set('name', '')
        ->set('phone', 'abc')
        ->call('next')
        ->assertHasErrors(['name', 'phone'])
        ->assertSet('step', 1)
        ->call('goTo', 4)
        ->set('openingHours.1.open', true)
        ->set('openingHours.1.start', '18:00')
        ->set('openingHours.1.end', '09:00')
        ->call('next')
        ->assertHasErrors('openingHours.1.end')
        ->assertSet('step', 4);
});

test('staff members cannot open the onboarding', function () {
    $staffUser = User::factory()->create();
    $this->team->members()->attach($staffUser, ['role' => TeamRole::Staff->value]);

    $this->actingAs($staffUser)
        ->get(route('onboarding', ['current_team' => $this->team->slug]))
        ->assertForbidden();
});

test('the dashboard invites the owner to the onboarding until it is completed', function () {
    $this->get(route('dashboard', ['current_team' => $this->team->slug]))
        ->assertOk()
        ->assertSee('data-test="onboarding-banner"', false);

    $this->team->forceFill(['onboarding_completed_at' => now()])->save();

    $this->get(route('dashboard', ['current_team' => $this->team->slug]))
        ->assertOk()
        ->assertDontSee('data-test="onboarding-banner"', false);
});
