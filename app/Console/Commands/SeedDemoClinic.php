<?php

namespace App\Console\Commands;

use App\Data\CurrentTenant;
use App\Enums\AppointmentStatus;
use App\Enums\BrandColor;
use App\Enums\CalendarColor;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Enums\TeamRole;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Appointment;
use App\Models\AvailabilityRule;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Scopes\TenantScope;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Subscription;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates (or recreates) the fictitious "Clínica Bella" for demonstrations
 * (phase 5). Everything is fictitious and marked as demo: the clinic is
 * flagged is_demo, emails use the non-existent ".demo" domain, there are no
 * real phone numbers, and the clinic is excluded from platform indicators.
 *
 * Separation: the command refuses to run in a production deployment unless
 * that deployment IS the demo environment (BELIVYA_DEMO_MODE=true, its own
 * database). Real clinics never share a database with the demo.
 */
#[Signature('belivya:demo {--reset : Delete and recreate the demo clinic}')]
#[Description('Create the fictitious Clínica Bella demo clinic (demo environment only)')]
class SeedDemoClinic extends Command
{
    private const string SLUG = 'clinica-bella';

    public function handle(): int
    {
        if (app()->isProduction() && ! config('belivya.demo.enabled')) {
            $this->error('Refused: this is a production deployment with real clinics. Run the demo in its own environment (BELIVYA_DEMO_MODE=true, separate database).');

            return self::FAILURE;
        }

        $existing = Team::query()->where('slug', self::SLUG)->first();

        if ($existing !== null && ! $existing->is_demo) {
            $this->error('Refused: a real clinic already uses the slug "'.self::SLUG.'".');

            return self::FAILURE;
        }

        if ($existing !== null && ! $this->option('reset')) {
            $this->info('Clínica Bella already exists. Use --reset to recreate it with fresh dates.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($existing): void {
            if ($existing !== null) {
                $existing->forceDelete();
            }

            $this->seed();
        });

        $this->info('Clínica Bella is ready at /'.self::SLUG.'. Login: '.config('belivya.demo.login_email'));

        return self::SUCCESS;
    }

    private function seed(): void
    {
        mt_srand(20261128);

        $owner = User::query()->updateOrCreate(
            ['email' => (string) config('belivya.demo.login_email')],
            [
                'name' => 'Demonstração Bella',
                'password' => Hash::make((string) config('belivya.demo.password')),
                'terms_accepted_at' => now(),
                'terms_version' => config('belivya.legal.terms_version'),
                'privacy_version' => config('belivya.legal.privacy_version'),
            ],
        );
        $owner->forceFill(['email_verified_at' => now()])->save();

        $team = Team::query()->create([
            'name' => 'Clínica Bella',
            'slug' => self::SLUG,
            'timezone' => 'America/Sao_Paulo',
            'locale' => 'pt_BR',
            'currency' => 'BRL',
            'contact_email' => 'contato@clinicabella.demo',
            'description' => "Clínica fictícia criada para demonstrar a Belivya.\nEstética facial e corporal com atendimento acolhedor, protocolos personalizados e agendamento online.",
            'address_line' => 'Rua Exemplo, 100 (endereço fictício)',
            'address_city' => 'São Paulo',
            'address_state' => 'SP',
            'brand_color' => BrandColor::Gold,
            'minimum_lead_time_minutes' => 60,
            'opening_hours' => collect(range(1, 7))->mapWithKeys(fn (int $day): array => [$day => [
                'open' => $day <= 6,
                'start' => '09:00',
                'end' => $day === 6 ? '13:00' : '19:00',
            ]])->all(),
        ]);
        $team->forceFill(['is_demo' => true, 'onboarding_completed_at' => now()])->save();

        $team->members()->syncWithoutDetaching([$owner->id => ['role' => TeamRole::Owner->value]]);
        $owner->switchTeam($team);

        app(CurrentTenant::class)->set($team);

        Subscription::query()->withoutGlobalScope(TenantScope::class)->create([
            'team_id' => $team->id,
            'plan' => (string) array_key_first(Subscription::plansForSale()),
            'status' => SubscriptionStatus::Active,
            'current_period_end' => now()->addYear(),
            'setup_fee_waived_at' => now(),
        ]);

        $staff = collect([
            ['Dra. Helena Duarte', 'Harmonização facial e toxina botulínica', CalendarColor::Violet],
            ['Camila Rocha', 'Estética corporal e drenagem linfática', CalendarColor::Teal],
            ['Juliana Alves', 'Limpeza de pele, peeling e microagulhamento', CalendarColor::Rose],
        ])->map(fn (array $row): Staff => Staff::query()->create([
            'name' => $row[0],
            'specialties' => $row[1],
            'color' => $row[2],
            'is_active' => true,
        ]));

        foreach ($staff as $member) {
            foreach (range(1, 5) as $weekday) {
                AvailabilityRule::query()->create(['staff_id' => $member->id, 'weekday' => $weekday, 'start_time' => '09:00', 'end_time' => '18:00']);
            }
            AvailabilityRule::query()->create(['staff_id' => $member->id, 'weekday' => 6, 'start_time' => '09:00', 'end_time' => '13:00']);
        }

        [$helena, $camila, $juliana] = $staff->all();

        $services = collect([
            ['Limpeza de pele profunda', 'Higienização, extração e hidratação para uma pele renovada.', 60, 18000, CalendarColor::Sky, [$juliana]],
            ['Peeling químico', 'Renovação celular para manchas, textura e viço.', 45, 25000, CalendarColor::Amber, [$juliana]],
            ['Microagulhamento', 'Estímulo de colágeno para cicatrizes e firmeza.', 90, 45000, CalendarColor::Orange, [$juliana, $helena]],
            ['Drenagem linfática', 'Massagem que reduz inchaço e melhora a circulação.', 60, 15000, CalendarColor::Emerald, [$camila]],
            ['Massagem modeladora', 'Técnica manual para contorno corporal.', 60, 16000, CalendarColor::Teal, [$camila]],
            ['Toxina botulínica', 'Aplicação para linhas de expressão, com avaliação prévia.', 45, 120000, CalendarColor::Violet, [$helena]],
            ['Avaliação facial', 'Consulta para montar seu plano de tratamento.', 30, 0, CalendarColor::Indigo, [$helena, $juliana]],
        ])->map(function (array $row): Service {
            $service = Service::query()->create([
                'name' => $row[0],
                'description' => $row[1],
                'duration_minutes' => $row[2],
                'buffer_before_minutes' => 0,
                'buffer_after_minutes' => 15,
                'price_minor' => $row[3] > 0 ? $row[3] : null,
                'color' => $row[4],
                'is_active' => true,
            ]);
            $service->staff()->sync(collect($row[5])->pluck('id')->all());

            return $service;
        });

        $firstNames = ['Ana', 'Beatriz', 'Carla', 'Daniela', 'Eduarda', 'Fernanda', 'Gabriela', 'Helena', 'Isabela', 'Jéssica', 'Karina', 'Larissa', 'Mariana', 'Natália', 'Olívia', 'Patrícia', 'Rafaela', 'Sabrina', 'Tatiane', 'Vanessa', 'Yasmin', 'Lúcia', 'Renata', 'Paula'];
        $lastNames = ['Silva', 'Souza', 'Oliveira', 'Santos', 'Lima', 'Pereira', 'Costa', 'Ferreira', 'Almeida', 'Ribeiro', 'Carvalho', 'Gomes', 'Martins', 'Araújo'];

        $customers = collect($firstNames)->map(fn (string $first, int $index): Customer => Customer::query()->create([
            'name' => $first.' '.$lastNames[$index % count($lastNames)].' (fictícia)',
            'email' => Str::slug($first).'.'.($index + 1).'@clinicabella.demo',
            'phone' => null,
            'notes' => $index % 5 === 0 ? 'Cliente fictícia de demonstração. Prefere horários pela manhã.' : null,
        ]));

        $this->seedAppointments($team, $services, $customers);
        $this->seedExpenses($team);
    }

    /**
     * Past appointments (completed, with payments) over the last 90 days
     * and upcoming ones over the next 14 days, without overlaps: each
     * professional gets at most a few fixed slots per day.
     *
     * @param  Collection<int, Service>  $services
     * @param  Collection<int, Customer>  $customers
     */
    private function seedAppointments(Team $team, $services, $customers): void
    {
        $today = CarbonImmutable::now($team->timezone)->startOfDay();
        $slotHours = [9, 11, 14, 16];
        $methods = [PaymentMethod::Pix, PaymentMethod::CreditCard, PaymentMethod::Pix, PaymentMethod::DebitCard, PaymentMethod::Cash];

        for ($offset = -90; $offset <= 14; $offset++) {
            $day = $today->addDays($offset);

            if ($day->dayOfWeekIso === 7) {
                continue;
            }

            foreach ($services->flatMap(fn (Service $service) => $service->staff)->unique('id') as $staffMember) {
                foreach ($slotHours as $hour) {
                    if ($day->dayOfWeekIso === 6 && $hour > 11) {
                        continue;
                    }

                    // Roughly 45% occupancy in the past, 35% ahead.
                    if (mt_rand(1, 100) > ($offset < 0 ? 45 : 35)) {
                        continue;
                    }

                    $service = $services->filter(fn (Service $candidate): bool => $candidate->staff->contains('id', $staffMember->id))->values();
                    $service = $service[mt_rand(0, $service->count() - 1)];
                    $customer = $customers[mt_rand(0, $customers->count() - 1)];

                    $startsLocal = $day->setTime($hour, 0);
                    $startsAt = $startsLocal->utc();
                    $endsAt = $startsAt->addMinutes($service->duration_minutes);

                    if ($offset === 0 && $startsLocal->isPast()) {
                        $status = AppointmentStatus::Completed;
                    } else {
                        $status = $offset < 0
                            ? (mt_rand(1, 100) <= 92 ? AppointmentStatus::Completed : (mt_rand(0, 1) ? AppointmentStatus::NoShow : AppointmentStatus::Cancelled))
                            : AppointmentStatus::Confirmed;
                    }

                    $appointment = Appointment::query()->create([
                        'staff_id' => $staffMember->id,
                        'service_id' => $service->id,
                        'customer_id' => $customer->id,
                        'status' => $status,
                        'starts_at' => $startsAt,
                        'ends_at' => $endsAt,
                        'buffered_starts_at' => $startsAt,
                        'buffered_ends_at' => $endsAt->addMinutes($service->buffer_after_minutes),
                        'cancellation_token_hash' => hash('sha256', Str::random(64)),
                    ]);

                    if ($status === AppointmentStatus::Completed && $service->price_minor !== null) {
                        FinancialTransaction::query()->create([
                            'type' => TransactionType::Income,
                            'status' => TransactionStatus::Paid,
                            'category' => 'Procedimento',
                            'description' => $service->name,
                            'amount_minor' => $service->price_minor,
                            'occurred_on' => $day->toDateString(),
                            'payment_method' => $methods[mt_rand(0, count($methods) - 1)],
                            'appointment_id' => $appointment->id,
                            'customer_id' => $customer->id,
                            'staff_id' => $staffMember->id,
                        ]);
                    }
                }
            }
        }
    }

    private function seedExpenses(Team $team): void
    {
        $month = CarbonImmutable::now($team->timezone)->startOfMonth();

        for ($back = 5; $back >= 0; $back--) {
            $start = $month->subMonths($back);

            foreach ([
                ['Aluguel', 'Aluguel do espaço (fictício)', 450000, 5],
                ['Insumos', 'Compra de insumos e descartáveis (fictício)', mt_rand(120000, 220000), 10],
                ['Marketing', 'Anúncios em redes sociais (fictício)', mt_rand(40000, 90000), 15],
                ['Contas (água, luz, internet)', 'Contas do mês (fictício)', mt_rand(60000, 90000), 20],
            ] as [$category, $description, $amount, $day]) {
                $date = $start->setDay($day);

                FinancialTransaction::query()->create([
                    'type' => TransactionType::Expense,
                    'status' => $date->isFuture() ? TransactionStatus::Pending : TransactionStatus::Paid,
                    'category' => $category,
                    'description' => $description,
                    'amount_minor' => $amount,
                    'occurred_on' => $date->toDateString(),
                    'payment_method' => PaymentMethod::BankTransfer,
                ]);
            }
        }
    }
}
