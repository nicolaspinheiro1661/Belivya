<?php

use App\Data\CurrentTenant;
use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\ClinicPhoto;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * The clinic's public page (Belivya phase 3): personalised hero, procedures
 * with prices, team, gallery, contact and hours, per-clinic SEO metadata
 * and structured data, the sitemap, and the full online booking flow.
 */
beforeEach(function () {
    Mail::fake();

    $this->team = Team::factory()->create([
        'name' => 'Clinica Aurora',
        'slug' => 'clinica-aurora',
        'timezone' => 'America/Sao_Paulo',
        'currency' => 'BRL',
        'description' => "Estética avançada com atendimento acolhedor.\nTecnologia e cuidado em cada detalhe.",
        'whatsapp' => '(11) 98765-4321',
        'phone' => '(11) 3456-7890',
        'address_line' => 'Rua Oscar Freire, 100',
        'address_city' => 'São Paulo',
        'address_state' => 'SP',
        'address_postal_code' => '01426-000',
        'cover_photo_path' => 'clinics/1/cover/cover.jpg',
        'opening_hours' => [1 => ['open' => true, 'start' => '09:00', 'end' => '19:00']],
    ]);

    app(CurrentTenant::class)->set($this->team);

    $this->staff = Staff::factory()->create(['team_id' => $this->team->id, 'name' => 'Dra. Helena', 'specialties' => 'Harmonização facial']);
    $this->service = Service::factory()->create([
        'team_id' => $this->team->id, 'name' => 'Limpeza de pele', 'description' => 'Remove impurezas.',
        'duration_minutes' => 60, 'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0, 'price_minor' => 18000,
    ]);
    $this->service->staff()->attach($this->staff);
    Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Arquivado', 'is_active' => false]);

    ClinicPhoto::query()->create(['path' => 'clinics/1/gallery/a.jpg', 'caption' => 'Sala de procedimentos', 'position' => 1]);

    AvailabilityRule::factory()->window(1, '09:00', '17:00')->create(['team_id' => $this->team->id, 'staff_id' => $this->staff->id]);

    app(CurrentTenant::class)->clear();
});

test('the public page shows the clinic identity, procedures with prices, team, gallery and contact', function () {
    $this->get('/clinica-aurora')
        ->assertOk()
        ->assertSee('Clinica Aurora')
        ->assertSee('Estética avançada com atendimento acolhedor.')
        ->assertSee('Limpeza de pele')
        ->assertSee('180.00')
        ->assertDontSee('Arquivado')
        ->assertSee('Dra. Helena')
        ->assertSee('Harmonização facial')
        ->assertSee('Sala de procedimentos')
        ->assertSee('/storage/clinics/1/cover/cover.jpg', false)
        ->assertSee('https://wa.me/5511987654321', false)
        ->assertSee('Rua Oscar Freire, 100')
        ->assertSee('google.com/maps/search', false)
        ->assertSee('Opening hours');
});

test('opening hours are labelled with the right weekday in Portuguese', function () {
    // Brazilian Portuguese weeks start on Sunday; the labels must still map
    // ISO weekday 1 to Monday.
    app()->setLocale('pt_BR');

    $html = $this->get('/clinica-aurora')->assertOk()->getContent();

    expect($html)->toMatch('/Segunda-feira<\/dt>\s*<dd class="tabular-nums">09:00 - 19:00<\/dd>/')
        ->and($html)->toMatch('/Domingo<\/dt>\s*<dd class="tabular-nums">Fechado<\/dd>/');
});

test('each clinic page carries its own SEO metadata and schema.org data', function () {
    $html = $this->get('/clinica-aurora')->assertOk()->getContent();

    expect($html)
        ->toContain('<title>Clinica Aurora | Aesthetic clinic in São Paulo</title>')
        ->toContain('<meta name="description" content="Estética avançada com atendimento acolhedor. Tecnologia e cuidado em cada detalhe.">')
        ->toContain('<link rel="canonical" href="'.url('/clinica-aurora').'">')
        ->toContain('<meta property="og:image" content="'.url('/storage/clinics/1/cover/cover.jpg').'">')
        ->toContain('<meta property="og:url" content="'.url('/clinica-aurora').'">')
        ->not->toContain('noindex');

    preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $match);
    $data = json_decode($match[1], true);

    expect($data['@type'])->toBe('BeautySalon')
        ->and($data['name'])->toBe('Clinica Aurora')
        ->and($data['address']['addressLocality'])->toBe('São Paulo')
        ->and($data['address']['postalCode'])->toBe('01426-000')
        ->and($data['openingHoursSpecification'][0]['opens'])->toBe('09:00')
        ->and($data['makesOffer'][0]['price'])->toBe('180.00')
        ->and($data['makesOffer'][0]['priceCurrency'])->toBe('BRL')
        ->and($data['potentialAction']['@type'])->toBe('ReserveAction');
});

test('custom SEO title and description override the generated ones', function () {
    $this->team->update(['seo_title' => 'Aurora Estética nos Jardins', 'seo_description' => 'Limpeza de pele e harmonização nos Jardins.']);

    $this->get('/clinica-aurora')
        ->assertSee('<title>Aurora Estética nos Jardins</title>', false)
        ->assertSee('<meta name="description" content="Limpeza de pele e harmonização nos Jardins.">', false);
});

test('the sitemap lists clinics that take bookings and robots.txt points to it', function () {
    $empty = Team::factory()->create(['slug' => 'sem-servicos']);

    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(url('/clinica-aurora'), false)
        ->assertDontSee(url('/'.$empty->slug), false);

    $this->get('/robots.txt')
        ->assertOk()
        ->assertSee('Sitemap: '.url('/sitemap.xml'), false)
        ->assertSee('Disallow: /manage/', false);
});

test('personal confirmation and manage pages are not indexed', function () {
    app(CurrentTenant::class)->set($this->team);
    $appointment = Appointment::factory()->create([
        'team_id' => $this->team->id, 'staff_id' => $this->staff->id, 'service_id' => $this->service->id,
        'customer_id' => Customer::factory()->create(['team_id' => $this->team->id])->id,
        'cancellation_token_hash' => hash('sha256', 'noindex-token'),
    ]);
    app(CurrentTenant::class)->clear();

    $this->get(route('booking.manage', ['token' => 'noindex-token']))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    $this->get(route('booking.confirmed', ['tenant' => $this->team->slug, 'token' => 'noindex-token']))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('https://wa.me/5511987654321', false);
});

test('a client books online from the clinic page to the confirmation', function () {
    $slot = CarbonImmutable::parse('2027-03-08 10:00', 'America/Sao_Paulo')->utc();
    $this->travelTo($slot->subDays(3));

    $component = Livewire::test('pages::booking.show', ['tenant' => 'clinica-aurora'])
        ->assertSee('Limpeza de pele')
        ->call('chooseService', $this->service->id)
        ->assertSet('step', 2)
        ->assertSee('Dra. Helena')
        ->call('chooseStaff', (string) $this->staff->id)
        ->assertSet('step', 3)
        ->call('selectDate', '2027-03-08')
        ->assertSee('10:00')
        ->assertSee('Morning');

    $offered = collect($component->get('timeSlots'))->map(fn ($slot) => $slot->startsAt->toIso8601String());
    expect($offered)->toContain($slot->toIso8601String());

    $component->call('chooseSlot', $slot->toIso8601String())
        ->assertSet('step', 4)
        ->set('name', 'Bruna Cliente')
        ->set('email', 'bruna@example.com')
        ->set('phone', '(11) 91234-5678')
        ->call('submitDetails')
        ->assertSet('step', 5)
        ->assertSee('180.00')
        ->call('confirmBooking')
        ->assertHasNoErrors()
        ->assertRedirectContains('/clinica-aurora/book/confirmed/');

    $appointment = Appointment::query()->withoutGlobalScopes()->firstOrFail();
    expect($appointment->staff_id)->toBe($this->staff->id)
        ->and($appointment->starts_at->equalTo($slot))->toBeTrue();

    // The booked time is no longer offered to the next client.
    $next = Livewire::test('pages::booking.show', ['tenant' => 'clinica-aurora'])
        ->call('chooseService', $this->service->id)
        ->call('chooseStaff', (string) $this->staff->id)
        ->call('selectDate', '2027-03-08');

    expect(collect($next->get('timeSlots'))->map(fn ($slot) => $slot->startsAt->toIso8601String()))
        ->not->toContain($slot->toIso8601String());
});

test('restart and back return to the clinic page', function () {
    Livewire::test('pages::booking.show', ['tenant' => 'clinica-aurora'])
        ->call('chooseService', $this->service->id)
        ->call('restart')
        ->assertSet('step', 1)
        ->assertSet('serviceId', null)
        ->call('chooseService', $this->service->id)
        ->call('back')
        ->assertSet('step', 1)
        ->assertSet('serviceId', null);
});
