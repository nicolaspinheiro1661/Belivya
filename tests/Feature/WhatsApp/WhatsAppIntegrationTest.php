<?php

use App\Actions\Appointments\TransitionAppointmentStatus;
use App\Actions\WhatsApp\QueueAppointmentWhatsApp;
use App\Data\CurrentTenant;
use App\Enums\AppointmentStatus;
use App\Enums\WhatsAppMessageKind;
use App\Enums\WhatsAppMessageStatus;
use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\WhatsAppMessage;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/**
 * WhatsApp Business Cloud API integration (Belivya phase 3): messages are
 * only queued when the clinic configured the API and the client opted in;
 * "sent" is recorded only with the message id Meta returns; failures keep
 * Meta's error; the status webhook is authenticated and only moves forward.
 */
beforeEach(function () {
    Mail::fake();

    config([
        'services.whatsapp.graph_url' => 'https://graph.facebook.test',
        'services.whatsapp.api_version' => 'v21.0',
        'services.whatsapp.app_secret' => 'app-secret-for-tests',
        'services.whatsapp.webhook_verify_token' => 'verify-me',
    ]);

    $this->team = Team::factory()->create([
        'name' => 'Clinica Lumi',
        'timezone' => 'UTC',
        'whatsapp_enabled' => true,
        'whatsapp_phone_number_id' => '1234567890',
        'whatsapp_access_token' => 'EAAG-test-token',
        'whatsapp_template_confirmation' => 'confirmacao_agendamento',
        'whatsapp_template_reminder' => 'lembrete_agendamento',
        'whatsapp_template_cancellation' => 'cancelamento_agendamento',
    ]);

    app(CurrentTenant::class)->set($this->team);

    $this->staff = Staff::factory()->create(['team_id' => $this->team->id]);
    $this->service = Service::factory()->create(['team_id' => $this->team->id, 'name' => 'Peeling', 'duration_minutes' => 60, 'buffer_before_minutes' => 0, 'buffer_after_minutes' => 0]);
    $this->service->staff()->attach($this->staff);

    $this->customer = Customer::factory()->create([
        'team_id' => $this->team->id, 'name' => 'Lara', 'phone' => '(11) 98765-4321', 'whatsapp_opt_in_at' => now(),
    ]);

    $this->appointment = Appointment::factory()->between('2027-03-08 13:00:00', '2027-03-08 14:00:00')->create([
        'team_id' => $this->team->id, 'staff_id' => $this->staff->id, 'service_id' => $this->service->id, 'customer_id' => $this->customer->id,
    ]);
});

function fakeWhatsAppAccepted(string $id = 'wamid.HBgM-test'): void
{
    Http::fake(['graph.facebook.test/*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => $id]]], 200)]);
}

test('a confirmation is sent through the Cloud API with the template and parameters', function () {
    fakeWhatsAppAccepted();

    $message = app(QueueAppointmentWhatsApp::class)->handle($this->appointment, WhatsAppMessageKind::Confirmation);

    expect($message->fresh())
        ->status->toBe(WhatsAppMessageStatus::Sent)
        ->provider_message_id->toBe('wamid.HBgM-test')
        ->to_phone->toBe('5511987654321')
        ->sent_at->not->toBeNull();

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://graph.facebook.test/v21.0/1234567890/messages'
            && $request->hasHeader('Authorization', 'Bearer EAAG-test-token')
            && $request['to'] === '5511987654321'
            && $request['template']['name'] === 'confirmacao_agendamento'
            && $request['template']['language']['code'] === 'pt_BR'
            && collect($request['template']['components'][0]['parameters'])->pluck('text')->all() === ['Lara', 'Clinica Lumi', 'Peeling', '08/03/2027 às 13:00'];
    });
});

test('nothing is queued or sent when the client did not opt in, has no phone, or the clinic is not configured', function () {
    Http::fake();

    $this->customer->update(['whatsapp_opt_in_at' => null]);
    expect(app(QueueAppointmentWhatsApp::class)->handle($this->appointment->fresh(), WhatsAppMessageKind::Confirmation))->toBeNull();

    $this->customer->update(['whatsapp_opt_in_at' => now(), 'phone' => null]);
    expect(app(QueueAppointmentWhatsApp::class)->handle($this->appointment->fresh(), WhatsAppMessageKind::Confirmation))->toBeNull();

    $this->customer->update(['phone' => '11987654321']);
    $this->team->update(['whatsapp_enabled' => false]);
    expect(app(QueueAppointmentWhatsApp::class)->handle($this->appointment->fresh(), WhatsAppMessageKind::Confirmation))->toBeNull();

    $this->team->update(['whatsapp_enabled' => true, 'whatsapp_template_reminder' => null]);
    expect(app(QueueAppointmentWhatsApp::class)->handle($this->appointment->fresh(), WhatsAppMessageKind::Reminder))->toBeNull();

    expect(WhatsAppMessage::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('an API rejection is recorded as failed with the error from Meta, never as sent', function () {
    Http::fake(['graph.facebook.test/*' => Http::response(['error' => ['message' => 'Template name does not exist in the translation', 'code' => 132001]], 400)]);

    $message = app(QueueAppointmentWhatsApp::class)->handle($this->appointment, WhatsAppMessageKind::Confirmation);

    expect($message->fresh())
        ->status->toBe(WhatsAppMessageStatus::Failed)
        ->provider_message_id->toBeNull()
        ->sent_at->toBeNull()
        ->error->toContain('132001')
        ->error->toContain('Template name does not exist');
});

test('each appointment gets at most one message per kind', function () {
    fakeWhatsAppAccepted();

    app(QueueAppointmentWhatsApp::class)->handle($this->appointment, WhatsAppMessageKind::Confirmation);
    $second = app(QueueAppointmentWhatsApp::class)->handle($this->appointment, WhatsAppMessageKind::Confirmation);

    expect($second)->toBeNull()
        ->and(WhatsAppMessage::query()->count())->toBe(1);
    Http::assertSentCount(1);
});

test('cancelling an appointment sends the cancellation notice', function () {
    fakeWhatsAppAccepted('wamid.cancel');

    app(TransitionAppointmentStatus::class)->handle($this->appointment, AppointmentStatus::Cancelled);

    expect(WhatsAppMessage::query()->where('kind', WhatsAppMessageKind::Cancellation)->firstOrFail())
        ->status->toBe(WhatsAppMessageStatus::Sent)
        ->template->toBe('cancelamento_agendamento');
});

test('the reminder command sends WhatsApp reminders to clients who opted in', function () {
    fakeWhatsAppAccepted('wamid.reminder');

    $this->travelTo(CarbonImmutable::parse('2027-03-07 14:00:00', 'UTC'));
    app(CurrentTenant::class)->clear();

    Artisan::call('appointments:send-reminders');

    expect(WhatsAppMessage::query()->withoutGlobalScopes()->where('kind', WhatsAppMessageKind::Reminder)->firstOrFail())
        ->status->toBe(WhatsAppMessageStatus::Sent)
        ->template->toBe('lembrete_agendamento');
});

test('a client who books online with WhatsApp consent receives the confirmation there', function () {
    fakeWhatsAppAccepted('wamid.public');

    AvailabilityRule::factory()->window(1, '09:00', '17:00')->create(['team_id' => $this->team->id, 'staff_id' => $this->staff->id]);
    $slot = CarbonImmutable::parse('2027-03-08T09:00:00', 'UTC');
    $this->travelTo($slot->subDays(3));
    app(CurrentTenant::class)->clear();

    Livewire::test('pages::booking.show', ['tenant' => $this->team->slug])
        ->call('chooseService', $this->service->id)
        ->call('chooseStaff', (string) $this->staff->id)
        ->call('selectDate', '2027-03-08')
        ->call('chooseSlot', $slot->toIso8601String())
        ->set('name', 'Nina Online')
        ->set('email', 'nina@example.com')
        ->set('phone', '(21) 99876-5432')
        ->set('whatsappOptIn', true)
        ->call('submitDetails')
        ->assertHasNoErrors()
        ->call('confirmBooking')
        ->assertHasNoErrors();

    $customer = Customer::query()->withoutGlobalScopes()->where('email', 'nina@example.com')->firstOrFail();
    expect($customer->whatsapp_opt_in_at)->not->toBeNull();

    $message = WhatsAppMessage::query()->withoutGlobalScopes()->where('customer_id', $customer->id)->firstOrFail();
    expect($message)->status->toBe(WhatsAppMessageStatus::Sent)->to_phone->toBe('5521998765432');
});

test('WhatsApp consent requires a valid phone number', function () {
    AvailabilityRule::factory()->window(1, '09:00', '17:00')->create(['team_id' => $this->team->id, 'staff_id' => $this->staff->id]);
    $slot = CarbonImmutable::parse('2027-03-08T09:00:00', 'UTC');
    $this->travelTo($slot->subDays(3));
    app(CurrentTenant::class)->clear();

    Livewire::test('pages::booking.show', ['tenant' => $this->team->slug])
        ->call('chooseService', $this->service->id)
        ->call('chooseStaff', 'any')
        ->call('selectDate', '2027-03-08')
        ->call('chooseSlot', $slot->toIso8601String())
        ->set('name', 'Nina')
        ->set('email', 'nina@example.com')
        ->set('whatsappOptIn', true)
        ->call('submitDetails')
        ->assertHasErrors('phone')
        ->set('phone', '123')
        ->call('submitDetails')
        ->assertHasErrors('phone')
        ->assertSet('step', 4);
});

test('the webhook verification handshake checks the verify token', function () {
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=12345')
        ->assertOk()
        ->assertSee('12345');

    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')
        ->assertForbidden();
});

test('status webhooks must carry a valid signature and only move a message forward', function () {
    $message = WhatsAppMessage::query()->create([
        'team_id' => $this->team->id, 'appointment_id' => $this->appointment->id, 'customer_id' => $this->customer->id,
        'kind' => WhatsAppMessageKind::Confirmation, 'to_phone' => '5511987654321', 'template' => 'confirmacao_agendamento',
        'status' => WhatsAppMessageStatus::Sent, 'provider_message_id' => 'wamid.abc', 'sent_at' => now(),
    ]);

    $payload = fn (string $status, ?array $errors = null): array => ['object' => 'whatsapp_business_account', 'entry' => [[
        'changes' => [['field' => 'messages', 'value' => ['statuses' => [array_filter([
            'id' => 'wamid.abc', 'status' => $status, 'timestamp' => (string) now()->timestamp, 'errors' => $errors,
        ])]]]],
    ]]];

    $post = function (array $body, ?string $signature = null) {
        $json = json_encode($body);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature ?? 'sha256='.hash_hmac('sha256', $json, 'app-secret-for-tests'),
        ], $json);
    };

    $post($payload('read'), 'sha256=forged')->assertForbidden();
    expect($message->fresh()->status)->toBe(WhatsAppMessageStatus::Sent);

    $post($payload('read'))->assertOk();
    expect($message->fresh())->status->toBe(WhatsAppMessageStatus::Read)->read_at->not->toBeNull();

    // A late "delivered" never downgrades a read message.
    $post($payload('delivered'))->assertOk();
    expect($message->fresh()->status)->toBe(WhatsAppMessageStatus::Read);

    $post($payload('failed', [['code' => 131026, 'title' => 'Message undeliverable']]))->assertOk();
    expect($message->fresh())->status->toBe(WhatsAppMessageStatus::Failed)->error->toBe('Message undeliverable');
});
