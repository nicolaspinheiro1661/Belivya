<?php

use App\Models\Customer;
use App\Models\Team;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Customers module (Belivya): searchable, paginated client list with
 * create and edit. Every member may look clients up; only owners and
 * admins create or edit them (CustomerPolicy). Tenant-scoped throughout.
 */
new #[Title('Customers')] class extends Component
{
    use WithPagination;

    private const int PER_PAGE = 25;

    #[Locked]
    public Team $team;

    #[Url(as: 'q')]
    public string $search = '';

    #[Locked]
    public ?int $customerId = null;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $notes = '';

    /** The client agreed to receive WhatsApp messages about appointments. */
    public bool $whatsappOptIn = false;

    public function mount(Team $current_team): void
    {
        $this->team = $current_team->refresh();

        Gate::authorize('viewAny', [Customer::class, $this->team]);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateForm(): void
    {
        Gate::authorize('create', [Customer::class, $this->team]);

        $this->resetForm();

        Flux::modal('customer-form')->show();
    }

    public function editCustomer(int $customerId): void
    {
        $customer = Customer::query()->findOrFail($customerId);

        Gate::authorize('update', $customer);

        $this->customerId = $customer->id;
        $this->name = $customer->name;
        $this->phone = $customer->phone ?? '';
        $this->email = $customer->email ?? '';
        $this->notes = $customer->notes ?? '';
        $this->whatsappOptIn = $customer->whatsapp_opt_in_at !== null;
        $this->resetErrorBag();

        Flux::modal('customer-form')->show();
    }

    public function saveCustomer(): void
    {
        $customer = $this->customerId !== null ? Customer::query()->findOrFail($this->customerId) : null;

        $customer === null
            ? Gate::authorize('create', [Customer::class, $this->team])
            : Gate::authorize('update', $customer);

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
                Rule::unique('customers', 'email')->where('team_id', $this->team->id)->ignore($this->customerId),
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
            'whatsappOptIn' => ['boolean'],
        ], [
            'phone.required_without' => __('Enter a phone number or an email.'),
            'email.required_without' => __('Enter a phone number or an email.'),
            'phone.regex' => __('Enter a valid phone number, for example (11) 98765-4321.'),
            'email.unique' => __('Another client already uses this email.'),
        ]);

        $attributes = [
            'name' => trim($validated['name']),
            'phone' => filled($validated['phone']) ? trim($validated['phone']) : null,
            'email' => filled($validated['email']) ? $validated['email'] : null,
            'notes' => filled($validated['notes']) ? $validated['notes'] : null,
            'whatsapp_opt_in_at' => $validated['whatsappOptIn'] && filled($validated['phone'])
                ? ($customer?->whatsapp_opt_in_at ?? now())
                : null,
        ];

        if ($customer === null) {
            Customer::create($attributes);
        } else {
            $customer->update($attributes);
        }

        $this->resetForm();
        unset($this->customers, $this->totalCustomers);

        Flux::modal('customer-form')->close();
        Flux::toast(variant: 'success', text: __('Client saved.'));
    }

    private function resetForm(): void
    {
        $this->reset('customerId', 'name', 'phone', 'email', 'notes', 'whatsappOptIn');
        $this->resetErrorBag();
    }

    /**
     * Clients matching the search on name, phone or email, with their
     * appointment count and last visit (aggregates, no N+1).
     *
     * @return LengthAwarePaginator<int, Customer>
     */
    #[Computed]
    public function customers(): LengthAwarePaginator
    {
        $term = trim($this->search);

        return Customer::query()
            ->withCount('appointments')
            ->withMax('appointments', 'starts_at')
            ->when($term !== '', function ($query) use ($term): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $digits = preg_replace('/\D+/', '', $term);

                $query->where(function ($inner) use ($like, $digits): void {
                    $inner->where('name', 'ilike', $like)
                        ->orWhere('email', 'ilike', $like)
                        ->orWhere('phone', 'ilike', $like);

                    if ($digits !== '' && strlen($digits) >= 3) {
                        $inner->orWhereRaw("regexp_replace(coalesce(phone, ''), '\\D', '', 'g') like ?", ['%'.$digits.'%']);
                    }
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    #[Computed]
    public function totalCustomers(): int
    {
        return Customer::query()->count();
    }

    #[Computed]
    public function canManage(): bool
    {
        return Gate::allows('create', [Customer::class, $this->team]);
    }
}; ?>

<section class="w-full">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Clients') }}</flux:heading>
            <flux:subheading>{{ trans_choice(':count client registered|:count clients registered', $this->totalCustomers, ['count' => $this->totalCustomers]) }}</flux:subheading>
        </div>

        @if ($this->canManage)
            <flux:button variant="primary" icon="plus" wire:click="openCreateForm" data-test="add-customer-button">
                {{ __('Add client') }}
            </flux:button>
        @endif
    </div>

    <div class="mt-6 flex items-center gap-3">
        <flux:input
            wire:model.live.debounce.300ms="search"
            icon="magnifying-glass"
            :placeholder="__('Search by name, phone or email')"
            :aria-label="__('Search clients')"
            class="max-w-md"
            clearable
            data-test="customer-search"
        />
        <flux:icon.arrow-path wire:loading wire:target="search" class="size-5 animate-spin text-zinc-500" />
    </div>

    <div class="mt-4" wire:loading.class="opacity-60" wire:target="search, gotoPage, nextPage, previousPage">
        @if ($this->customers->isEmpty())
            <div class="rounded-xl border border-zinc-200 px-6 py-12 text-center dark:border-zinc-700" data-test="customers-empty-state">
                @if (trim($search) !== '')
                    <flux:heading>{{ __('No client found') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Nothing matches ":term". Check the spelling or search by phone.', ['term' => $search]) }}</flux:text>
                @else
                    <flux:heading>{{ __('No clients yet') }}</flux:heading>
                    <flux:text class="mt-2">{{ __('Clients are added here automatically when they book online, or you can register them yourself.') }}</flux:text>
                    @if ($this->canManage)
                        <flux:button variant="primary" icon="plus" wire:click="openCreateForm" class="mt-4">{{ __('Add client') }}</flux:button>
                    @endif
                @endif
            </div>
        @else
            <flux:table :paginate="$this->customers">
                <flux:table.columns>
                    <flux:table.column>{{ __('Name') }}</flux:table.column>
                    <flux:table.column>{{ __('Phone') }}</flux:table.column>
                    <flux:table.column>{{ __('Email') }}</flux:table.column>
                    <flux:table.column>{{ __('Appointments') }}</flux:table.column>
                    <flux:table.column>{{ __('Last appointment') }}</flux:table.column>
                    <flux:table.column>
                        <span class="sr-only">{{ __('Actions') }}</span>
                    </flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($this->customers as $customer)
                        <flux:table.row :key="$customer->id" data-test="customer-row">
                            <flux:table.cell variant="strong">
                                <a href="{{ route('customers.show', ['current_team' => $team->slug, 'customer' => $customer->id]) }}" wire:navigate class="rounded-sm hover:underline focus:outline-2 focus:outline-offset-2 focus:outline-brand-600">
                                    {{ $customer->name }}
                                </a>
                            </flux:table.cell>
                            <flux:table.cell>{{ $customer->phone ?? '-' }}</flux:table.cell>
                            <flux:table.cell>{{ $customer->email ?? '-' }}</flux:table.cell>
                            <flux:table.cell class="tabular-nums">{{ $customer->appointments_count }}</flux:table.cell>
                            <flux:table.cell>
                                {{ $customer->appointments_max_starts_at
                                    ? \Carbon\CarbonImmutable::parse($customer->appointments_max_starts_at)->setTimezone($team->timezone)->isoFormat('L')
                                    : '-' }}
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:tooltip :content="__('View history')">
                                    <flux:button variant="ghost" size="sm" icon="eye" :href="route('customers.show', ['current_team' => $team->slug, 'customer' => $customer->id])" wire:navigate :aria-label="__('View history')" data-test="customer-view-button" />
                                </flux:tooltip>
                                @if ($this->canManage)
                                    <flux:tooltip :content="__('Edit client')">
                                        <flux:button variant="ghost" size="sm" icon="pencil" wire:click="editCustomer({{ $customer->id }})" :aria-label="__('Edit client')" data-test="customer-edit-button" />
                                    </flux:tooltip>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    @if ($this->canManage)
        <flux:modal name="customer-form" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
            <form wire:submit="saveCustomer" class="space-y-6">
                <div>
                    <flux:heading size="lg">{{ $customerId === null ? __('Add client') : __('Edit client') }}</flux:heading>
                    <flux:subheading>{{ __('Phone or email is required so you can reach the client.') }}</flux:subheading>
                </div>

                <div class="space-y-4">
                    <flux:input wire:model="name" :label="__('Full name')" required autocomplete="off" data-test="customer-name-input" />

                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="phone" type="tel" :label="__('Phone / WhatsApp')" placeholder="(11) 98765-4321" data-test="customer-phone-input" />
                        <flux:input wire:model="email" type="email" :label="__('Email')" data-test="customer-email-input" />
                    </div>

                    <flux:textarea wire:model="notes" :label="__('Administrative notes')" rows="4" :description="__('Visible to your team only, never to the client.')" data-test="customer-notes-input" />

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
