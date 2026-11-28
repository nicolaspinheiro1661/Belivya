<?php

use App\Data\CurrentTenant;
use App\Enums\BrandColor;
use App\Enums\TeamRole;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Clinic settings (Belivya): profile, logo upload, opening hours and brand
 * accent, owner/admin only; the booking page shows the clinic identity.
 */
beforeEach(function () {
    Storage::fake('public');

    $this->owner = User::factory()->create();
    $this->staffUser = User::factory()->create();

    $this->team = Team::factory()->create(['name' => 'Clinica Aurora']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);

    app(CurrentTenant::class)->set($this->team);
});

test('owners can open clinic settings, staff-role members cannot', function () {
    $this->actingAs($this->owner)->get(route('clinic.settings', ['current_team' => $this->team->slug]))->assertOk();
    $this->actingAs($this->staffUser)->get(route('clinic.settings', ['current_team' => $this->team->slug]))->assertForbidden();
});

test('an owner saves the clinic details', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('name', 'Clinica Aurora Estetica')
        ->set('phone', '(11) 3456-7890')
        ->set('contactEmail', 'contato@aurora.test')
        ->set('addressLine', 'Rua das Flores, 100')
        ->set('addressCity', 'São Paulo')
        ->set('addressState', 'SP')
        ->set('addressPostalCode', '01310-100')
        ->call('saveProfile')
        ->assertHasNoErrors();

    expect($this->team->fresh())
        ->name->toBe('Clinica Aurora Estetica')
        ->phone->toBe('(11) 3456-7890')
        ->contact_email->toBe('contato@aurora.test')
        ->formattedAddress()->toBe('Rua das Flores, 100, São Paulo - SP, 01310-100');
});

test('clinic details are validated', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('name', '')
        ->set('phone', 'abc')
        ->set('contactEmail', 'nope')
        ->set('addressPostalCode', 'XX')
        ->call('saveProfile')
        ->assertHasErrors(['name', 'phone', 'contactEmail', 'addressPostalCode']);
});

test('a logo can be uploaded, replaced and removed', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('logo', UploadedFile::fake()->image('logo.png', 400, 200))
        ->call('saveLogo')
        ->assertHasNoErrors();

    $first = $this->team->fresh()->logo_path;
    expect($first)->toStartWith("clinics/{$this->team->id}/logo/");
    Storage::disk('public')->assertExists($first);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('logo', UploadedFile::fake()->image('new.jpg', 300, 300))
        ->call('saveLogo');

    $second = $this->team->fresh()->logo_path;
    expect($second)->not->toBe($first);
    Storage::disk('public')->assertMissing($first);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])->call('removeLogo');

    expect($this->team->fresh()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

test('only raster images up to 2 MB are accepted as logo', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('logo', UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml'))
        ->call('saveLogo')
        ->assertHasErrors('logo');

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('logo', UploadedFile::fake()->image('huge.png')->size(3000))
        ->call('saveLogo')
        ->assertHasErrors('logo');

    expect($this->team->fresh()->logo_path)->toBeNull();
});

test('opening hours are saved and validated', function () {
    $this->actingAs($this->owner);

    $hours = collect(range(1, 7))->mapWithKeys(fn (int $day): array => [$day => ['open' => $day <= 5, 'start' => '09:00', 'end' => '18:00']])->all();

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('openingHours', $hours)
        ->call('saveOpeningHours')
        ->assertHasNoErrors();

    $team = $this->team->fresh();
    expect($team->hasOpeningHours())->toBeTrue()
        ->and($team->weeklyOpeningHours()[1])->toBe(['open' => true, 'start' => '09:00', 'end' => '18:00'])
        ->and($team->weeklyOpeningHours()[7]['open'])->toBeFalse();

    $hours[2]['end'] = '08:00';

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('openingHours', $hours)
        ->call('saveOpeningHours')
        ->assertHasErrors('openingHours.2.end');
});

test('the brand accent is saved and applied to the app shell', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('brandColor', 'rose')
        ->call('saveBrand')
        ->assertHasNoErrors();

    expect($this->team->fresh()->brand_color)->toBe(BrandColor::Rose);

    $this->get(route('dashboard', ['current_team' => $this->team->slug]))
        ->assertOk()
        ->assertSee('--color-accent: #9c4a5c', false);

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('brandColor', 'neon')
        ->call('saveBrand')
        ->assertHasErrors('brandColor');
});

test('the public booking page shows the clinic identity', function () {
    $this->team->update([
        'phone' => '(11) 3456-7890',
        'address_line' => 'Rua das Flores, 100',
        'address_city' => 'São Paulo',
        'address_state' => 'SP',
        'logo_path' => 'clinics/'.$this->team->id.'/logo/x.png',
        'opening_hours' => [1 => ['open' => true, 'start' => '09:00', 'end' => '18:00']],
        'brand_color' => BrandColor::Sage,
    ]);

    $staff = Staff::factory()->create(['team_id' => $this->team->id, 'specialties' => 'Laser e peeling', 'photo_path' => 'clinics/'.$this->team->id.'/staff/p.jpg']);
    $service = Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Limpeza de pele', 'image_path' => 'clinics/'.$this->team->id.'/services/s.jpg']);
    $service->staff()->attach($staff);

    app(CurrentTenant::class)->clear();

    $this->get('/'.$this->team->slug)
        ->assertOk()
        ->assertSee('Rua das Flores, 100')
        ->assertSee('(11) 3456-7890')
        ->assertSee('/storage/clinics/'.$this->team->id.'/logo/x.png', false)
        ->assertSee('/storage/clinics/'.$this->team->id.'/services/s.jpg', false)
        ->assertSee('Opening hours')
        ->assertSee('--color-brand-600: #4f6b55', false);
});
