<?php

use App\Actions\Privacy\ExportCustomerData;
use App\Data\CurrentTenant;
use App\Enums\DataRequestStatus;
use App\Enums\TeamRole;
use App\Mail\DataRequestVerificationMail;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\FinancialTransaction;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * LGPD (phase 4): consent at sign-up, legal pages, and the data subject
 * request flow from the public form to the clinic's answer (export and
 * anonymization), with email verification and tenant isolation.
 */
beforeEach(function () {
    Mail::fake();

    $this->owner = User::factory()->create();
    $this->staffUser = User::factory()->create();

    $this->team = Team::factory()->create(['name' => 'Clinica Lumi', 'slug' => 'clinica-lumi']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);
});

test('an account can only be created after accepting the terms, and the versions are recorded', function () {
    $this->post(route('register.store'), [
        'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'password-123', 'password_confirmation' => 'password-123',
    ])->assertSessionHasErrors('terms');

    expect(User::query()->where('email', 'ana@example.com')->exists())->toBeFalse();

    $this->post(route('register.store'), [
        'name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'password-123', 'password_confirmation' => 'password-123', 'terms' => '1',
    ])->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'ana@example.com')->firstOrFail())
        ->terms_accepted_at->not->toBeNull()
        ->terms_version->toBe(config('belivya.legal.terms_version'))
        ->privacy_version->toBe(config('belivya.legal.privacy_version'));
});

test('the legal pages show the company data from configuration, or mark it as pending', function () {
    $this->get(route('terms'))->assertOk()->assertSee('Termos de Uso')->assertSee('[to be filled in before launch]');

    config(['belivya.legal.company_name' => 'Belivya Tecnologia LTDA', 'belivya.legal.cnpj' => '12.345.678/0001-90']);

    $this->get(route('privacy'))->assertOk()
        ->assertSee('Política de Privacidade')
        ->assertSee('Belivya Tecnologia LTDA')
        ->assertSee('12.345.678/0001-90');
});

test('a data request reaches the clinic only after the email is confirmed', function () {
    Livewire::test('pages::privacy.request', ['tenant' => 'clinica-lumi'])
        ->set('name', 'Bia Souza')
        ->set('email', 'Bia@Example.com')
        ->set('type', 'deletion')
        ->set('message', 'Quero apagar meus dados.')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('submitted', true);

    $verificationUrl = null;
    Mail::assertQueued(DataRequestVerificationMail::class, function (DataRequestVerificationMail $mail) use (&$verificationUrl): bool {
        $verificationUrl = $mail->verificationUrl;

        return $mail->hasTo('Bia@Example.com') && $mail->clinicName === 'Clinica Lumi';
    });

    $request = DataRequest::query()->withoutGlobalScopes()->firstOrFail();
    expect($request->status)->toBe(DataRequestStatus::Unverified)
        ->and($request->requester_email)->toBe('bia@example.com')
        ->and(DB::table('data_requests')->value('message'))->not->toContain('apagar');

    // Not visible to the clinic yet.
    app(CurrentTenant::class)->set($this->team);
    $this->actingAs($this->owner);
    Livewire::test('pages::privacy.requests', ['current_team' => $this->team])->assertSee('No requests');

    $this->get($verificationUrl)->assertOk()->assertSee('Request confirmed');

    expect($request->fresh())->status->toBe(DataRequestStatus::Open)->verified_at->not->toBeNull();

    Livewire::test('pages::privacy.requests', ['current_team' => $this->team])
        ->assertSee('Bia Souza')
        ->assertSee('Delete my data');
});

test('an expired confirmation link does not open the request', function () {
    app(CurrentTenant::class)->set($this->team);
    $request = DataRequest::query()->create([
        'type' => 'access', 'status' => DataRequestStatus::Unverified, 'requester_name' => 'Old', 'requester_email' => 'old@example.com',
        'verification_token_hash' => hash('sha256', 'old-token'),
    ]);
    app(CurrentTenant::class)->clear();

    $this->travel(8)->days();

    $this->get(route('privacy.request.verify', ['token' => 'old-token']))->assertOk()->assertSee('This link has expired');
    $this->get(route('privacy.request.verify', ['token' => 'unknown']))->assertNotFound();

    expect($request->fresh()->status)->toBe(DataRequestStatus::Unverified);
});

test('the clinic exports and anonymizes a client and closes the request', function () {
    app(CurrentTenant::class)->set($this->team);

    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Bia Souza', 'email' => 'bia@example.com', 'phone' => '11999998888', 'notes' => 'Pele sensível', 'whatsapp_opt_in_at' => now()]);
    $staff = Staff::factory()->create(['team_id' => $this->team->id]);
    $service = Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Peeling']);
    $appointment = Appointment::factory()->create(['team_id' => $this->team->id, 'staff_id' => $staff->id, 'service_id' => $service->id, 'customer_id' => $customer->id, 'notes' => 'Sem maquiagem']);
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'customer_id' => $customer->id, 'amount_minor' => 15000]);

    $request = DataRequest::query()->create([
        'type' => 'deletion', 'status' => DataRequestStatus::Open, 'requester_name' => 'Bia', 'requester_email' => 'bia@example.com',
        'verification_token_hash' => hash('sha256', 't'), 'verified_at' => now(),
    ]);

    $this->actingAs($this->owner);

    $export = Livewire::test('pages::privacy.requests', ['current_team' => $this->team])
        ->assertSee('Bia Souza')
        ->call('exportCustomer', $customer->id);

    $export->assertFileDownloaded('dados-cliente-'.$customer->id.'.json');

    $data = app(ExportCustomerData::class)->handle($customer);
    expect($data['client']['email'])->toBe('bia@example.com')
        ->and($data['client']['notes'])->toBe('Pele sensível')
        ->and($data['appointments'][0]['procedure'])->toBe('Peeling')
        ->and($data['payments'][0]['amount'])->toBe('150.00');

    Livewire::test('pages::privacy.requests', ['current_team' => $this->team])
        ->call('anonymizeCustomer', $customer->id)
        ->call('openResolve', $request->id)
        ->set('resolutionNote', '')
        ->call('resolve')
        ->assertHasErrors('resolutionNote')
        ->set('resolutionNote', 'Dados anonimizados em atendimento ao art. 18.')
        ->call('resolve')
        ->assertHasNoErrors();

    expect($customer->fresh())
        ->email->toBeNull()->phone->toBeNull()->notes->toBeNull()->whatsapp_opt_in_at->toBeNull()
        ->name->toContain('Anonymized client')
        ->and($appointment->fresh()->notes)->toBeNull()
        ->and(Appointment::query()->count())->toBe(1)
        ->and(FinancialTransaction::query()->count())->toBe(1)
        ->and($request->fresh())->status->toBe(DataRequestStatus::Completed)->resolved_by->toBe($this->owner->id);
});

test('staff-role members cannot open the LGPD inbox, and clinics only see their own requests', function () {
    $this->actingAs($this->staffUser)->get(route('privacy.requests', ['current_team' => $this->team->slug]))->assertForbidden();

    $other = Team::factory()->create();
    app(CurrentTenant::class)->clear();
    DataRequest::query()->create([
        'team_id' => $other->id, 'type' => 'access', 'status' => DataRequestStatus::Open, 'requester_name' => 'Outra Clínica',
        'requester_email' => 'x@example.com', 'verification_token_hash' => hash('sha256', 'x'), 'verified_at' => now(),
    ]);

    app(CurrentTenant::class)->set($this->team);
    $this->actingAs($this->owner);

    Livewire::test('pages::privacy.requests', ['current_team' => $this->team, 'show' => 'all'])->assertDontSee('Outra Clínica');
});

test('booking pages inform about the privacy policy and link to the data request form', function () {
    $this->get('/clinica-lumi')
        ->assertOk()
        ->assertSee(route('privacy.request', ['tenant' => 'clinica-lumi']), false);
});
