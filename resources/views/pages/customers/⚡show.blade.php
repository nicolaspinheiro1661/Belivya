<?php

use App\Actions\Privacy\AnonymizeCustomer;
use App\Actions\Privacy\ExportCustomerData;
use App\Enums\AppointmentStatus;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Team;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Client profile (Belivya customers module): contact data, administrative
 * notes, appointment history and payment history. Staff-role members see
 * only the appointments they delivered themselves (FR-APPT-2) and never
 * see payments (finance is owner/admin only).
 */
new #[Title('Client')] class extends Component
{
    use WithPagination;

    private const int PER_PAGE = 15;

    #[Locked]
    public Team $team;

    #[Locked]
    public int $customerId;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $notes = '';

    /** The client agreed to receive WhatsApp messages about appointments. */
    public bool $whatsappOptIn = false;

    public function mount(Team $current_team, string $customer): void
    {
        $this->team = $current_team->refresh();

        // Resolved here, after EnsureTeamMembership set the tenant context,
        // so a foreign tenant's client is a plain 404 (ADR-0002 pattern).
        $record = Customer::query()->findOrFail((int) $customer);

        Gate::authorize('view', $record);

        $this->customerId = $record->id;
    }

    #[Computed]
    public function customer(): Customer
    {
        return Customer::query()->findOrFail($this->customerId);
    }

    public function openEditForm(): void
    {
        Gate::authorize('update', $this->customer);

        $this->name = $this->customer->name;
        $this->phone = $this->customer->phone ?? '';
        $this->email = $this->customer->email ?? '';
        $this->notes = $this->customer->notes ?? '';
        $this->whatsappOptIn = $this->customer->whatsapp_opt_in_at !== null;
        $this->resetErrorBag();

        Flux::modal('customer-form')->show();
    }

    public function saveCustomer(): void
    {
        $customer = $this->customer;

        Gate::authorize('update', $customer);

        $this->email = mb_strtolower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32', 'regex:/^[0-9+()\-\s.]{8,32}$/'],
            'email' => [
                'nullable',
                'required_without:phone',
                'string',
                'email',
                'max:255',
                Rule::unique('customers', 'email')->where('team_id', $this->team->id)->ignore($customer->id),
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
            'whatsappOptIn' => ['boolean'],
        ], [
            'phone.required_without' => __('Enter a phone number or an email.'),
            'email.required_without' => __('Enter a phone number or an email.'),
            'phone.regex' => __('Enter a valid phone number, for example (11) 98765-4321.'),
            'email.unique' => __('Another client already uses this email.'),
        ]);

        $customer->update([
            'name' => trim($validated['name']),
            'phone' => filled($validated['phone']) ? trim($validated['phone']) : null,
            'email' => filled($validated['email']) ? $validated['email'] : null,
            'notes' => filled($validated['notes']) ? $validated['notes'] : null,
            'whatsapp_opt_in_at' => $validated['whatsappOptIn'] && filled($validated['phone'])
                ? ($customer->whatsapp_opt_in_at ?? now())
                : null,
        ]);

        unset($this->customer);

        Flux::modal('customer-form')->close();
        Flux::toast(variant: 'success', text: __('Client saved.'));
    }

    /**
     * LGPD access/portability: everything the clinic holds about the client.
     */
    public function exportData(): StreamedResponse
    {
        Gate::authorize('update', $this->customer);

        $data = app(ExportCustomerData::class)->handle($this->customer);

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'dados-cliente-'.$this->customerId.'.json',
            ['Content-Type' => 'application/json'],
        );
    }

    /**
     * LGPD deletion: erase identity, contact, notes and consent; history is
     * kept without personal data.
     */
    public function anonymize(): void
    {
        Gate::authorize('update', $this->customer);

        app(AnonymizeCustomer::class)->handle($this->customer);

        unset($this->customer, $this->appointments);

        Flux::toast(variant: 'success', text: __('Client data anonymized. Appointments and payments were kept without personal data.'));
    }

    /**
     * Appointment history, newest first; staff-role members see only their
     * own appointments with this client (FR-APPT-2, in the query).
     *
     * @return LengthAwarePaginator<int, Appointment>
     */
    #[Computed]
    public function appointments(): LengthAwarePaginator
    {
        return $this->visibleAppointments()
            ->with(['staff', 'service'])
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, pageName: 'appointmentsPage');
    }

    /**
     * Visit counters for the summary cards, as one grouped aggregate.
     *
     * @return array{total: int, completed: int, upcoming: int, noShow: int}
     */
    #[Computed]
    public function stats(): array
    {
        $byStatus = $this->visibleAppointments()
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status');

        $upcoming = $this->visibleAppointments()
            ->reservingTime()
            ->where('starts_at', '>=', now())
            ->count();

        return [
            'total' => (int) $byStatus->sum(),
            'completed' => (int) $byStatus->get(AppointmentStatus::Completed->value, 0),
            'upcoming' => $upcoming,
            'noShow' => (int) $byStatus->get(AppointmentStatus::NoShow->value, 0),
        ];
    }

    /**
     * Payment history (finance is owner/admin only).
     *
     * @return EloquentCollection<int, FinancialTransaction>
     */
    #[Computed]
    public function payments(): EloquentCollection
    {
        if (! $this->canSeeFinance) {
            return new EloquentCollection;
        }

        return FinancialTransaction::query()
            ->income()
            ->where('customer_id', $this->customerId)
            ->with('appointment.service')
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    #[Computed]
    public function totalPaidMinor(): int
    {
        if (! $this->canSeeFinance) {
            return 0;
        }

        return (int) FinancialTransaction::query()
            ->income()
            ->paid()
            ->where('customer_id', $this->customerId)
            ->sum('amount_minor');
    }

    #[Computed]
    public function canManage(): bool
    {
        return Gate::allows('update', $this->customer);
    }

    #[Computed]
    public function canSeeFinance(): bool
    {
        return Gate::allows('viewAny', [FinancialTransaction::class, $this->team]);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Appointment>
     */
    private function visibleAppointments()
    {
        $isManager = Auth::user()->teamRole($this->team)?->isAtLeast(TeamRole::Admin) ?? false;

        return Appointment::query()
            ->where('customer_id', $this->customerId)
            ->when(! $isManager, fn ($query) => $query->where('staff_id', Auth::user()->staffRecordFor($this->team)?->id ?? 0));
    }
}; ?>

<section class="w-full">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('customers.index', ['current_team' => $team->slug])" wire:navigate class="-ms-2 mb-2">
                {{ __('Clients') }}
            </flux:button>
            <flux:heading size="xl" level="1" class="font-display !text-4xl !font-semibold" data-test="customer-name">{{ $this->customer->name }}</flux:heading>
            <flux:subheading>{{ __('Client since :date', ['date' => $this->customer->created_at?->setTimezone($team->timezone)->isoFormat('LL')]) }}</flux:subheading>
        </div>

        @if ($this->canManage)
            <div class="flex flex-wrap gap-2">
                <flux:button icon="pencil" wire:click="openEditForm" data-test="customer-edit-button">{{ __('Edit client') }}</flux:button>
                <flux:dropdown position="bottom" align="end">
                    <flux:button icon="shield-check" icon:trailing="chevron-down">{{ __('LGPD') }}</flux:button>
                    <flux:menu>
                        <flux:menu.item icon="arrow-down-tray" wire:click="exportData" data-test="customer-export">{{ __('Export data') }}</flux:menu.item>
                        <flux:menu.item variant="danger" icon="user-minus" wire:click="anonymize" wire:confirm="{{ __('Anonymize this client? Name, contact and notes are erased permanently. Appointments and payments stay without personal data.') }}" data-test="customer-anonymize">{{ __('Anonymize') }}</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </div>
        @endif
    </div>

    <div class="mt-6 grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700 lg:col-span-1">
            <flux:heading size="lg">{{ __('Contact') }}</flux:heading>
            <dl class="space-y-3 text-sm">
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Phone / WhatsApp') }}</dt>
                    <dd class="font-medium text-zinc-900 dark:text-white" data-test="customer-phone">{{ $this->customer->phone ?? __('Not informed') }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Email') }}</dt>
                    <dd class="font-medium text-zinc-900 break-all dark:text-white" data-test="customer-email">{{ $this->customer->email ?? __('Not informed') }}</dd>
                </div>
            </dl>

            <flux:separator />

            <div>
                <flux:heading size="sm">{{ __('Administrative notes') }}</flux:heading>
                <p class="mt-2 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300" data-test="customer-notes">{{ $this->customer->notes ?? __('No notes yet.') }}</p>
            </div>
        </div>

        <div class="lg:col-span-2">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="customer-stats">
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text>{{ __('Appointments') }}</flux:text>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $this->stats['total'] }}</p>
                </div>
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text>{{ __('Completed') }}</flux:text>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $this->stats['completed'] }}</p>
                </div>
                <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text>{{ __('Upcoming') }}</flux:text>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $this->stats['upcoming'] }}</p>
                </div>
                @if ($this->canSeeFinance)
                    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:text>{{ __('Total paid') }}</flux:text>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="customer-total-paid">{{ \App\Models\FinancialTransaction::money($this->totalPaidMinor, $team->currency) }}</p>
                    </div>
                @else
                    <div class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                        <flux:text>{{ __('No-shows') }}</flux:text>
                        <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $this->stats['noShow'] }}</p>
                    </div>
                @endif
            </div>

            <div class="mt-6">
                <flux:heading size="lg">{{ __('Appointment history') }}</flux:heading>

                @if ($this->appointments->isEmpty())
                    <flux:text class="mt-3" data-test="customer-history-empty">{{ __('No appointments for this client yet.') }}</flux:text>
                @else
                    <div class="mt-3 overflow-x-auto rounded-lg focus:outline-2 focus:outline-brand-600" tabindex="0" role="region" aria-label="{{ __('Appointment history') }}">
                    <table class="min-w-full text-sm" data-test="customer-history">
                        <thead><tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('Date') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('Procedure') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('Professional') }}</th>
                            <th scope="col" class="py-2 pe-4 font-medium">{{ __('Status') }}</th>
                        </tr></thead>
                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($this->appointments as $appointment)
                                <tr wire:key="row-{{ $appointment->id }}" data-test="customer-history-row">
                                    <td class="py-2 pe-4 whitespace-nowrap">{{ $appointment->starts_at->setTimezone($team->timezone)->isoFormat('L LT') }}</td>
                                    <td class="py-2 pe-4 text-zinc-700 dark:text-zinc-300">{{ $appointment->service->name }}</td>
                                    <td class="py-2 pe-4 text-zinc-700 dark:text-zinc-300">{{ $appointment->staff->name }}</td>
                                    <td class="py-2 pe-4 text-zinc-700 dark:text-zinc-300"><x-appointments.status-badge :status="$appointment->status" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    </div>
                    <flux:pagination :paginator="$this->appointments" class="mt-3" />
                @endif
            </div>

            @if ($this->canSeeFinance)
                <div class="mt-8">
                    <flux:heading size="lg">{{ __('Payment history') }}</flux:heading>

                    @if ($this->payments->isEmpty())
                        <flux:text class="mt-3" data-test="customer-payments-empty">{{ __('No payments registered for this client.') }}</flux:text>
                    @else
                        <div class="mt-3 overflow-x-auto rounded-lg focus:outline-2 focus:outline-brand-600" tabindex="0" role="region" aria-label="{{ __('Payment history') }}">
                        <table class="min-w-full text-sm" data-test="customer-payments">
                            <thead><tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700 dark:text-zinc-400">
                                <th scope="col" class="py-2 pe-4 font-medium">{{ __('Date') }}</th>
                                <th scope="col" class="py-2 pe-4 font-medium">{{ __('Description') }}</th>
                                <th scope="col" class="py-2 pe-4 font-medium">{{ __('Method') }}</th>
                                <th scope="col" class="py-2 pe-4 font-medium">{{ __('Status') }}</th>
                                <th scope="col" class="py-2 pe-2 text-right font-medium">{{ __('Amount') }}</th>
                            </tr></thead>
                            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                @foreach ($this->payments as $payment)
                                    <tr wire:key="row-{{ $payment->id }}">
                                        <td class="py-2 pe-4 whitespace-nowrap">{{ $payment->occurred_on->isoFormat('L') }}</td>
                                        <td class="py-2 pe-4 text-zinc-700 dark:text-zinc-300">{{ $payment->description }}</td>
                                        <td class="py-2 pe-4 text-zinc-700 dark:text-zinc-300">{{ $payment->payment_method?->label() ?? '-' }}</td>
                                        <td class="py-2 pe-4 text-zinc-700 dark:text-zinc-300">
                                            <flux:badge size="sm" :color="$payment->status === \App\Enums\TransactionStatus::Paid ? 'lime' : 'amber'">{{ $payment->status->label() }}</flux:badge>
                                        </td>
                                        <td class="py-2 pe-2 text-right tabular-nums">{{ $payment->formattedAmount($team->currency) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($this->canManage)
        <flux:modal name="customer-form" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
            <form wire:submit="saveCustomer" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ __('Edit client') }}</flux:heading>
                    <flux:subheading>{{ __('Phone or email is required so you can reach the client.') }}</flux:subheading>
                </div>

                <div class="space-y-4">
                    <flux:input wire:model="name" :label="__('Full name')" required autocomplete="off" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="phone" type="tel" :label="__('Phone / WhatsApp')" placeholder="(11) 98765-4321" />
                        <flux:input wire:model="email" type="email" :label="__('Email')" />
                    </div>
                    <flux:textarea wire:model="notes" :label="__('Administrative notes')" rows="4" :description="__('Visible to your team only, never to the client.')" />

                    <flux:checkbox wire:model="whatsappOptIn" :label="__('The client agreed to receive WhatsApp messages')" :description="__('Needed for automatic confirmations and reminders on WhatsApp. Requires a phone number.')" data-test="customer-whatsapp-optin" />
                </div>

                <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                    <flux:modal.close>
                        <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit" data-test="customer-save-button">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</section>
