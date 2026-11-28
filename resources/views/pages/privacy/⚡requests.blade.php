<?php

use App\Actions\Privacy\AnonymizeCustomer;
use App\Actions\Privacy\ExportCustomerData;
use App\Enums\DataRequestStatus;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Models\Team;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * LGPD requests inbox of a clinic (owners and admins): confirmed data
 * subject requests with their legal deadline, the matching client records,
 * and the tools to answer them: export (access/portability) and
 * anonymization (deletion), then close the request with a note.
 */
new #[Title('Privacy (LGPD)')] class extends Component
{
    #[Locked]
    public Team $team;

    #[Url]
    public string $show = 'open';

    #[Locked]
    public ?int $resolveRequestId = null;

    public string $resolution = 'completed';

    public string $resolutionNote = '';

    public function mount(Team $current_team): void
    {
        $this->team = $current_team->refresh();

        Gate::authorize('update', $this->team);
    }

    public function exportCustomer(int $customerId): StreamedResponse
    {
        Gate::authorize('update', $this->team);

        $customer = Customer::query()->findOrFail($customerId);
        $data = app(ExportCustomerData::class)->handle($customer);

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'dados-cliente-'.$customer->id.'.json',
            ['Content-Type' => 'application/json'],
        );
    }

    public function anonymizeCustomer(int $customerId): void
    {
        Gate::authorize('update', $this->team);

        $customer = Customer::query()->findOrFail($customerId);

        app(AnonymizeCustomer::class)->handle($customer);

        unset($this->requests);

        Flux::toast(variant: 'success', text: __('Client data anonymized. Appointments and payments were kept without personal data.'));
    }

    public function openResolve(int $requestId): void
    {
        Gate::authorize('update', $this->team);

        $request = DataRequest::query()->findOrFail($requestId);

        $this->resolveRequestId = $request->id;
        $this->resolution = DataRequestStatus::Completed->value;
        $this->resolutionNote = '';
        $this->resetErrorBag();

        Flux::modal('resolve-request')->show();
    }

    public function resolve(): void
    {
        Gate::authorize('update', $this->team);

        $request = DataRequest::query()->findOrFail($this->resolveRequestId);

        $validated = $this->validate([
            'resolution' => ['required', Rule::in([DataRequestStatus::Completed->value, DataRequestStatus::Rejected->value])],
            'resolutionNote' => ['required', 'string', 'max:2000'],
        ]);

        $request->update([
            'status' => DataRequestStatus::from($validated['resolution']),
            'resolution_note' => $validated['resolutionNote'],
            'resolved_at' => now(),
            'resolved_by' => Auth::id(),
        ]);

        $this->resolveRequestId = null;
        unset($this->requests);

        Flux::modal('resolve-request')->close();
        Flux::toast(variant: 'success', text: __('Request closed.'));
    }

    /**
     * @return EloquentCollection<int, DataRequest>
     */
    #[Computed]
    public function requests(): EloquentCollection
    {
        return DataRequest::query()
            ->where('status', '!=', DataRequestStatus::Unverified)
            ->when($this->show === 'open', fn ($query) => $query->where('status', DataRequestStatus::Open))
            ->orderBy('verified_at')
            ->limit(100)
            ->get();
    }
}; ?>

<section class="w-full max-w-4xl">
    <flux:heading size="xl">{{ __('Privacy (LGPD)') }}</flux:heading>
    <flux:subheading>{{ __('Requests from clients about their personal data. Answer within :days days of the confirmation.', ['days' => config('belivya.privacy.response_days')]) }}</flux:subheading>

    <div class="mt-4 rounded-xl border border-zinc-200 bg-champagne/40 p-4 text-sm dark:border-zinc-700 dark:bg-zinc-800">
        {{ __('Your clients send requests from this page:') }}
        <a href="{{ route('privacy.request', ['tenant' => $team->slug]) }}" target="_blank" class="break-all font-medium underline">{{ route('privacy.request', ['tenant' => $team->slug]) }}</a>
    </div>

    <div class="mt-6 inline-flex rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-700">
        @foreach (['open' => __('Open'), 'all' => __('All')] as $key => $label)
            <button type="button" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}" @class(['rounded-md px-3 py-1.5 text-sm font-medium', 'bg-accent text-accent-foreground' => $show === $key, 'text-zinc-600 dark:text-zinc-300' => $show !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    <div class="mt-4 space-y-4">
        @forelse ($this->requests as $dataRequest)
            <article wire:key="request-{{ $dataRequest->id }}" class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="data-request-row">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-medium text-zinc-900 dark:text-white">{{ $dataRequest->type->label() }} &middot; {{ $dataRequest->requester_name }}</p>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $dataRequest->requester_email }}</p>
                    </div>
                    <div class="text-right">
                        <flux:badge size="sm" :color="$dataRequest->status === DataRequestStatus::Open ? 'amber' : 'zinc'">{{ $dataRequest->status->label() }}</flux:badge>
                        @if ($dataRequest->status === DataRequestStatus::Open && $dataRequest->dueAt())
                            <p @class(['mt-1 text-xs', 'font-semibold text-red-700 dark:text-red-400' => $dataRequest->dueAt()->isPast(), 'text-zinc-500' => ! $dataRequest->dueAt()->isPast()])>{{ __('Answer by :date', ['date' => $dataRequest->dueAt()->setTimezone($team->timezone)->isoFormat('L')]) }}</p>
                        @endif
                    </div>
                </div>

                @if ($dataRequest->message)
                    <p class="mt-3 whitespace-pre-line rounded-lg bg-zinc-50 p-3 text-sm text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $dataRequest->message }}</p>
                @endif

                @if ($dataRequest->status === DataRequestStatus::Open)
                    @php($matches = $dataRequest->matchingCustomers())
                    <div class="mt-4">
                        <flux:heading size="sm">{{ __('Matching client records') }}</flux:heading>
                        @if ($matches->isEmpty())
                            <flux:text size="sm" class="mt-1">{{ __('No client of this clinic uses this email. Answer the requester that you hold no data linked to it.') }}</flux:text>
                        @else
                            <ul class="mt-2 space-y-2">
                                @foreach ($matches as $customer)
                                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-zinc-200 p-3 text-sm dark:border-zinc-700">
                                        <a href="{{ route('customers.show', ['current_team' => $team->slug, 'customer' => $customer->id]) }}" wire:navigate class="font-medium underline">{{ $customer->name }}</a>
                                        <span class="flex gap-2">
                                            <flux:button size="sm" icon="arrow-down-tray" wire:click="exportCustomer({{ $customer->id }})" data-test="data-request-export">{{ __('Export data') }}</flux:button>
                                            <flux:button size="sm" variant="danger" icon="user-minus" wire:click="anonymizeCustomer({{ $customer->id }})" wire:confirm="{{ __('Anonymize this client? Name, contact and notes are erased permanently. Appointments and payments stay without personal data.') }}" data-test="data-request-anonymize">{{ __('Anonymize') }}</flux:button>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    <div class="mt-4 flex justify-end">
                        <flux:button variant="primary" size="sm" wire:click="openResolve({{ $dataRequest->id }})" data-test="data-request-resolve">{{ __('Close request') }}</flux:button>
                    </div>
                @elseif ($dataRequest->resolution_note)
                    <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">{{ __('Answer') }}: {{ $dataRequest->resolution_note }}</p>
                @endif
            </article>
        @empty
            <div class="rounded-xl border border-zinc-200 px-6 py-12 text-center dark:border-zinc-700" data-test="data-requests-empty">
                <flux:heading>{{ __('No requests') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Confirmed requests from your clients appear here.') }}</flux:text>
            </div>
        @endforelse
    </div>

    <flux:modal name="resolve-request" focusable class="max-w-lg">
        <form wire:submit="resolve" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Close request') }}</flux:heading>
                <flux:subheading>{{ __('Record what was done. Also answer the requester by email.') }}</flux:subheading>
            </div>
            <flux:radio.group wire:model="resolution" :label="__('Outcome')">
                <flux:radio value="completed" :label="__('Completed')" />
                <flux:radio value="rejected" :label="__('Rejected (legal reason)')" />
            </flux:radio.group>
            <flux:textarea wire:model="resolutionNote" :label="__('Note')" rows="3" required data-test="data-request-note" />
            <div class="flex justify-end space-x-2 rtl:space-x-reverse">
                <flux:modal.close>
                    <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="data-request-resolve-save">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
