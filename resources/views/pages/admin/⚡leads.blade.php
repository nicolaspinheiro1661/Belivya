<?php

use App\Models\DemoRequest;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Platform admin: demo requests from the landing page (sales pipeline),
 * with a status and an internal note per lead.
 */
new #[Layout('layouts::admin')] #[Title('Demo requests')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    public function updateStatus(int $leadId, string $status): void
    {
        validator(['status' => $status], ['status' => ['required', Rule::in(DemoRequest::STATUSES)]])->validate();

        DemoRequest::query()->findOrFail($leadId)->update(['status' => $status]);

        unset($this->leads);
        Flux::toast(variant: 'success', text: __('Lead updated.'));
    }

    public function saveNote(int $leadId, string $note): void
    {
        validator(['note' => $note], ['note' => ['nullable', 'string', 'max:2000']])->validate();

        DemoRequest::query()->findOrFail($leadId)->update(['internal_note' => trim($note) !== '' ? trim($note) : null]);

        unset($this->leads);
        Flux::toast(variant: 'success', text: __('Note saved.'));
    }

    /**
     * @return LengthAwarePaginator<int, DemoRequest>
     */
    #[Computed]
    public function leads(): LengthAwarePaginator
    {
        return DemoRequest::query()
            ->when(in_array($this->status, DemoRequest::STATUSES, true), fn ($query) => $query->where('status', $this->status))
            ->latest('id')
            ->paginate(20);
    }
}; ?>

<section class="w-full max-w-5xl">
    <flux:heading size="xl" class="font-display !text-4xl !font-semibold">{{ __('Demo requests') }}</flux:heading>
    <flux:subheading>{{ __('Clinics that asked for a demonstration on the website.') }}</flux:subheading>

    <flux:select wire:model.live="status" :aria-label="__('Filter by status')" class="mt-6 max-w-56">
        <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
        @foreach (DemoRequest::STATUSES as $option)
            <flux:select.option value="{{ $option }}">{{ DemoRequest::statusLabel($option) }}</flux:select.option>
        @endforeach
    </flux:select>

    <div class="mt-4 space-y-4">
        @forelse ($this->leads as $lead)
            <article wire:key="lead-{{ $lead->id }}" class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="admin-lead">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="font-medium text-zinc-900 dark:text-white">{{ $lead->clinic_name }} &middot; {{ $lead->name }}</p>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">
                            <a href="mailto:{{ $lead->email }}" class="underline">{{ $lead->email }}</a>
                            &middot; <a href="{{ \App\Support\PhoneNumber::whatsAppLink($lead->phone, __('Hello :name! This is Belivya, about the demo you requested.', ['name' => $lead->name])) ?? 'tel:'.$lead->phone }}" target="_blank" rel="noopener" class="underline">{{ $lead->phone }}</a>
                            @if ($lead->city) &middot; {{ $lead->city }} @endif
                            @if ($lead->professionals) &middot; {{ __(':count professionals', ['count' => $lead->professionals]) }} @endif
                        </p>
                        <p class="text-xs text-zinc-500">{{ $lead->created_at?->isoFormat('L LT') }}</p>
                    </div>
                    <select aria-label="{{ __('Lead status') }}" class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900"
                        x-on:change="$wire.updateStatus({{ $lead->id }}, $event.target.value)">
                        @foreach (DemoRequest::STATUSES as $option)
                            <option value="{{ $option }}" @selected($lead->status === $option)>{{ DemoRequest::statusLabel($option) }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($lead->message)
                    <p class="mt-3 whitespace-pre-line rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-800">{{ $lead->message }}</p>
                @endif
                <div class="mt-3" x-data="{ note: @js($lead->internal_note ?? '') }">
                    <label for="note-{{ $lead->id }}" class="text-xs font-medium text-zinc-500">{{ __('Internal note') }}</label>
                    <div class="mt-1 flex gap-2">
                        <input id="note-{{ $lead->id }}" x-model="note" class="min-w-0 flex-1 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-sm dark:border-zinc-700 dark:bg-zinc-900" />
                        <flux:button size="sm" x-on:click="$wire.saveNote({{ $lead->id }}, note)">{{ __('Save') }}</flux:button>
                    </div>
                </div>
            </article>
        @empty
            <div class="rounded-xl border border-zinc-200 px-6 py-12 text-center dark:border-zinc-700">
                <flux:heading>{{ __('No demo requests yet') }}</flux:heading>
                <flux:text class="mt-2">{{ __('Requests sent from the website appear here.') }}</flux:text>
            </div>
        @endforelse
    </div>

    <flux:pagination :paginator="$this->leads" class="mt-4" />
</section>
