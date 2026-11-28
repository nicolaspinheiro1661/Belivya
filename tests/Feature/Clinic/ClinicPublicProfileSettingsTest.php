<?php

use App\Data\CurrentTenant;
use App\Enums\TeamRole;
use App\Models\ClinicPhoto;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Phase 3 clinic settings: public page text and WhatsApp contact, cover
 * photo (downscaled), gallery (limit, captions, order, removal), SEO
 * fields and the WhatsApp Business API credentials (token encrypted and
 * never shown back).
 */
beforeEach(function () {
    Storage::fake('public');

    $this->owner = User::factory()->create();
    $this->team = Team::factory()->create();
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);

    app(CurrentTenant::class)->set($this->team);
    $this->actingAs($this->owner);
});

test('the public page text and WhatsApp contact are saved and validated', function () {
    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('description', 'Clínica boutique de estética.')
        ->set('whatsapp', '(11) 98765-4321')
        ->call('savePublicPage')
        ->assertHasNoErrors();

    expect($this->team->fresh())
        ->description->toBe('Clínica boutique de estética.')
        ->whatsAppLink()->toStartWith('https://wa.me/5511987654321');

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('whatsapp', '1234')
        ->call('savePublicPage')
        ->assertHasErrors('whatsapp');
});

test('a large cover photo is stored downscaled for fast loading', function () {
    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('cover', UploadedFile::fake()->image('cover.jpg', 3200, 1200))
        ->call('saveCover')
        ->assertHasNoErrors();

    $path = $this->team->fresh()->cover_photo_path;
    Storage::disk('public')->assertExists($path);

    [$width, $height] = getimagesizefromstring(Storage::disk('public')->get($path));
    expect($width)->toBe(2000)->and($height)->toBe(750);
});

test('gallery photos can be added, captioned, reordered and removed', function () {
    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('newPhotos', [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.png', 800, 600)])
        ->call('uploadPhotos')
        ->assertHasNoErrors();

    [$first, $second] = ClinicPhoto::query()->orderBy('position')->get()->all();

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->call('updatePhotoCaption', $first->id, 'Recepção')
        ->call('movePhoto', $second->id, 'up');

    $ordered = ClinicPhoto::query()->orderBy('position')->pluck('id')->all();
    expect($ordered)->toBe([$second->id, $first->id])
        ->and($first->fresh()->caption)->toBe('Recepção');

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])->call('deletePhoto', $first->id);

    expect(ClinicPhoto::query()->count())->toBe(1);
    Storage::disk('public')->assertMissing($first->path);
});

test('the gallery is limited per clinic', function () {
    foreach (range(1, ClinicPhoto::MAX_PER_CLINIC) as $position) {
        ClinicPhoto::query()->create(['path' => "clinics/x/{$position}.jpg", 'position' => $position]);
    }

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('newPhotos', [UploadedFile::fake()->image('extra.jpg')])
        ->call('uploadPhotos')
        ->assertHasErrors('newPhotos');

    expect(ClinicPhoto::query()->count())->toBe(ClinicPhoto::MAX_PER_CLINIC);
});

test('SEO fields are saved with length limits', function () {
    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('seoTitle', 'Aurora Estética')
        ->set('seoDescription', 'Limpeza de pele em São Paulo.')
        ->call('saveSeo')
        ->assertHasNoErrors();

    expect($this->team->fresh())->seo_title->toBe('Aurora Estética')->seoTitle()->toBe('Aurora Estética');

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('seoTitle', str_repeat('a', 71))
        ->call('saveSeo')
        ->assertHasErrors('seoTitle');
});

test('WhatsApp API credentials are validated, stored encrypted and never shown back', function () {
    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('whatsappEnabled', true)
        ->set('whatsappPhoneNumberId', '1234567890')
        ->call('saveWhatsAppApi')
        ->assertHasErrors('whatsappToken');

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('whatsappEnabled', true)
        ->set('whatsappPhoneNumberId', '1234567890')
        ->set('whatsappToken', 'EAAG-secret-token')
        ->set('whatsappTemplateConfirmation', 'confirmacao_agendamento')
        ->call('saveWhatsAppApi')
        ->assertHasNoErrors()
        ->assertSet('whatsappToken', '');

    $team = $this->team->fresh();
    expect($team->whatsAppApiReady())->toBeTrue()
        ->and($team->whatsapp_access_token)->toBe('EAAG-secret-token')
        ->and(DB::table('teams')->where('id', $team->id)->value('whatsapp_access_token'))->not->toContain('EAAG-secret-token')
        ->and($team->toArray())->not->toHaveKey('whatsapp_access_token');

    // The settings page never renders the stored token.
    $this->get(route('clinic.settings', ['current_team' => $this->team->slug]))
        ->assertOk()
        ->assertDontSee('EAAG-secret-token');

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])
        ->set('whatsappTemplateReminder', 'Lembrete Inválido!')
        ->call('saveWhatsAppApi')
        ->assertHasErrors('whatsappTemplateReminder');

    Livewire::test('pages::clinic.settings', ['current_team' => $this->team])->call('removeWhatsAppToken');

    expect($this->team->fresh())->whatsapp_access_token->toBeNull()->whatsapp_enabled->toBeFalse();
});
