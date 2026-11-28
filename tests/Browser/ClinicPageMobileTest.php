<?php

use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use Illuminate\Support\Facades\Storage;

/**
 * Phase 3 end to end on a phone: a rich clinic page (cover, description,
 * team, WhatsApp) renders without errors, passes the accessibility audit,
 * and a client completes the whole booking on a mobile viewport.
 */
beforeEach(function () {
    $this->team = Team::factory()->create([
        'name' => 'Clinica Aurora',
        'slug' => 'clinica-aurora-mobile',
        'timezone' => 'America/Sao_Paulo',
        'currency' => 'BRL',
        'description' => 'Estética avançada com atendimento acolhedor e tecnologia de ponta.',
        'whatsapp' => '(11) 98765-4321',
        'address_line' => 'Rua Oscar Freire, 100',
        'address_city' => 'São Paulo',
        'address_state' => 'SP',
        'opening_hours' => collect(range(1, 7))->mapWithKeys(fn (int $day): array => [$day => ['open' => true, 'start' => '08:00', 'end' => '20:00']])->all(),
    ]);

    $this->staff = Staff::factory()->create(['team_id' => $this->team->id, 'name' => 'Dra. Helena', 'specialties' => 'Harmonização facial']);
    $this->service = Service::factory()->create([
        'team_id' => $this->team->id, 'name' => 'Limpeza de pele', 'description' => 'Remove impurezas e renova a pele.',
        'duration_minutes' => 30, 'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0, 'price_minor' => 18000,
    ]);
    $this->service->staff()->attach($this->staff);

    foreach (range(1, 7) as $weekday) {
        AvailabilityRule::factory()->window($weekday, '00:00', '24:00')->create(['team_id' => $this->team->id, 'staff_id' => $this->staff->id]);
    }

    // A real (tiny) cover image so the hero renders its photo state.
    $cover = imagecreatetruecolor(1200, 500);
    imagefill($cover, 0, 0, imagecolorallocate($cover, 120, 96, 60));
    ob_start();
    imagejpeg($cover, null, 80);
    Storage::disk('public')->put('clinics/test/cover.jpg', (string) ob_get_clean());
    $this->team->update(['cover_photo_path' => 'clinics/test/cover.jpg']);
});

afterEach(function () {
    Storage::disk('public')->deleteDirectory('clinics/test');
});

/**
 * Headless Chrome renders no animation frames, so entrance animations would
 * stay mid-way; finish them so axe audits the visible end state.
 */
function finishPageAnimations(mixed $page): void
{
    $page->script('document.getAnimations().forEach((animation) => { try { animation.finish() } catch (error) { animation.cancel() } })');
}

test('the clinic page is accessible and error free on a phone', function () {
    $page = visit('/clinica-aurora-mobile')
        ->on()->mobile()
        ->assertSee('Clinica Aurora')
        ->assertSee('Limpeza de pele')
        ->assertSee('Dra. Helena')
        ->assertSee('Talk on WhatsApp')
        ->assertNoJavascriptErrors();

    finishPageAnimations($page);
    $page->assertNoAccessibilityIssues();
});

test('a client books from the clinic page to the confirmation on a phone', function () {
    // Calls on the device proxy open a new page each time; keep the page the
    // first assertion returns and drive that one.
    $page = visit('/clinica-aurora-mobile')->on()->mobile()->assertSee('Limpeza de pele');

    $page->click('@booking-service-button')
        ->assertSee('Who should it be with?')
        ->assertSee('Step 2 of 5')
        ->click('@booking-staff-button')
        ->assertSee('Pick a day and time')
        ->assertNoJavascriptErrors();

    finishPageAnimations($page);
    $page->assertNoAccessibilityIssues()
        ->click('@booking-slot-button')
        ->assertSee('Your details')
        ->fill('@booking-name-input', 'Bruna Mobile')
        ->fill('@booking-email-input', 'bruna@example.com')
        ->fill('@booking-phone-input', '(11) 91234-5678')
        ->click('@booking-details-continue')
        ->assertSee('Confirm your booking')
        ->assertSee('180.00');

    finishPageAnimations($page);
    $page->assertNoAccessibilityIssues()
        ->click('@booking-confirm-button')
        ->assertSee('Booking confirmed')
        ->assertSee('Talk to the clinic on WhatsApp')
        ->assertNoJavascriptErrors();

    $appointment = Appointment::query()->withoutGlobalScopes()->sole();

    expect($appointment->staff_id)->toBe($this->staff->id)
        ->and($appointment->service_id)->toBe($this->service->id);
});
