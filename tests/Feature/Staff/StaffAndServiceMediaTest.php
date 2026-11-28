<?php

use App\Data\CurrentTenant;
use App\Enums\CalendarColor;
use App\Enums\TeamRole;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Belivya professional and procedure profiles: photo, specialties,
 * procedure image and responsible professionals.
 */
beforeEach(function () {
    Storage::fake('public');

    $this->owner = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);

    app(CurrentTenant::class)->set($this->team);
    $this->actingAs($this->owner);
});

test('a professional is saved with photo and specialties', function () {
    Livewire::test('pages::staff.index', ['current_team' => $this->team])
        ->call('openCreateForm')
        ->set('name', 'Dra. Juliana')
        ->set('specialties', 'Harmonização facial, laser')
        ->set('color', CalendarColor::Rose->value)
        ->set('photo', UploadedFile::fake()->image('juliana.jpg', 300, 300))
        ->call('saveStaff')
        ->assertHasNoErrors();

    $staff = Staff::query()->firstOrFail();

    expect($staff->specialties)->toBe('Harmonização facial, laser')
        ->and($staff->photo_path)->toStartWith("clinics/{$this->team->id}/staff/");
    Storage::disk('public')->assertExists($staff->photo_path);

    $this->get(route('staff.index', ['current_team' => $this->team->slug]))
        ->assertSee('Harmonização facial, laser')
        ->assertSee($staff->photoUrl(), false);
});

test('a professional photo can be removed and invalid files are rejected', function () {
    $staff = Staff::factory()->create(['team_id' => $this->team->id, 'photo_path' => 'clinics/'.$this->team->id.'/staff/old.jpg']);
    Storage::disk('public')->put($staff->photo_path, 'x');

    Livewire::test('pages::staff.index', ['current_team' => $this->team])
        ->call('editStaff', $staff->id)
        ->set('photo', UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf'))
        ->call('saveStaff')
        ->assertHasErrors('photo');

    Livewire::test('pages::staff.index', ['current_team' => $this->team])
        ->call('editStaff', $staff->id)
        ->set('removePhoto', true)
        ->call('saveStaff')
        ->assertHasNoErrors();

    expect($staff->fresh()->photo_path)->toBeNull();
    Storage::disk('public')->assertMissing('clinics/'.$this->team->id.'/staff/old.jpg');
});

test('a procedure is saved with image and responsible professionals', function () {
    $ana = Staff::factory()->create(['team_id' => $this->team->id, 'name' => 'Ana']);
    $bia = Staff::factory()->create(['team_id' => $this->team->id, 'name' => 'Bia']);

    Livewire::test('pages::services.index', ['current_team' => $this->team])
        ->call('openCreateForm')
        ->set('name', 'Microagulhamento')
        ->set('description', 'Estimula colágeno.')
        ->set('durationMinutes', 90)
        ->set('price', '450,00')
        ->set('staffIds', [$ana->id, $bia->id])
        ->set('image', UploadedFile::fake()->image('micro.png', 600, 400))
        ->call('saveService')
        ->assertHasNoErrors();

    $service = Service::query()->firstOrFail();

    expect($service->price_minor)->toBe(45000)
        ->and($service->staff()->pluck('staff.id')->sort()->values()->all())->toBe(collect([$ana->id, $bia->id])->sort()->values()->all())
        ->and($service->image_path)->toStartWith("clinics/{$this->team->id}/services/");
    Storage::disk('public')->assertExists($service->image_path);

    $this->get(route('services.index', ['current_team' => $this->team->slug]))
        ->assertSee('Ana, Bia');
});

test('responsible professionals must belong to the clinic', function () {
    $foreignStaff = (function () {
        app(CurrentTenant::class)->clear();
        $staff = Staff::factory()->create(['team_id' => Team::factory()->create()->id]);
        app(CurrentTenant::class)->set($this->team);

        return $staff;
    })();

    Livewire::test('pages::services.index', ['current_team' => $this->team])
        ->set('name', 'Peeling')
        ->set('durationMinutes', 30)
        ->set('staffIds', [$foreignStaff->id])
        ->call('saveService')
        ->assertHasErrors('staffIds.0');

    expect(Service::query()->count())->toBe(0);
});
