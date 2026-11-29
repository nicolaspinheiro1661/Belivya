<?php

use App\Enums\SubscriptionStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Subscription;
use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Platform admin: every clinic with its plan and subscription status,
 * searchable and filterable. Demo clinics are labelled.
 */
new #[Layout('layouts::admin')] #[Title('Clinics')] class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Team>
     */
    #[Computed]
    public function clinics(): LengthAwarePaginator
    {
        $term = trim($this->search);
        $status = SubscriptionStatus::tryFrom($this->status);

        $teamIdsWithStatus = $status === null
            ? null
            : Subscription::query()->withoutGlobalScope(TenantScope::class)->where('status', $status)->pluck('team_id');

        return Team::query()
            ->withCount('memberships')
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $query->where(fn (Builder $inner) => $inner->where('name', 'ilike', $like)->orWhere('slug', 'ilike', $like)->orWhere('contact_email', 'ilike', $like));
            })
            ->when($teamIdsWithStatus !== null, fn (Builder $query) => $query->whereIn('id', $teamIdsWithStatus))
            ->latest('id')
            ->paginate(25);
    }

    /**
     * Subscriptions of the visible clinics, keyed by team id.
     *
     * @return array<int, Subscription>
     */
    #[Computed]
    public function subscriptions(): array
    {
        return Subscription::query()
            ->withoutGlobalScope(TenantScope::class)
            ->whereIn('team_id', $this->clinics->pluck('id'))
            ->get()
            ->keyBy('team_id')
            ->all();
    }
}; ?>

<section class="w-full">
    <flux:heading size="xl" class="font-display !text-4xl !font-semibold">{{ __('Clinics') }}</flux:heading>

    <div class="mt-6 flex flex-wrap gap-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name, address or email')" :aria-label="__('Search clinics')" class="max-w-sm" />
        <flux:select wire:model.live="status" :aria-label="__('Filter by status')" class="max-w-56">
            <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
            @foreach (SubscriptionStatus::cases() as $case)
                <flux:select.option value="{{ $case->value }}">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="mt-4 overflow-x-auto rounded-lg" tabindex="0" role="region" aria-label="{{ __('Clinics') }}">
        <table class="min-w-full text-sm" data-test="admin-clinics">
            <thead>
                <tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                    <th class="py-2 pe-4 font-medium">{{ __('Clinic') }}</th>
                    <th class="py-2 pe-4 font-medium">{{ __('Plan') }}</th>
                    <th class="py-2 pe-4 font-medium">{{ __('Status') }}</th>
                    <th class="py-2 pe-4 font-medium">{{ __('Members') }}</th>
                    <th class="py-2 pe-4 font-medium">{{ __('Created') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->clinics as $clinic)
                    @php($subscription = $this->subscriptions[$clinic->id] ?? null)
                    <tr wire:key="clinic-{{ $clinic->id }}" data-test="admin-clinic-row">
                        <td class="py-2 pe-4">
                            <a href="{{ route('admin.clinics.show', ['team' => $clinic->id]) }}" wire:navigate class="font-medium underline">{{ $clinic->name }}</a>
                            @if ($clinic->is_demo)
                                <flux:badge size="sm" color="sky" class="ms-1">{{ __('Demo') }}</flux:badge>
                            @endif
                            <span class="block text-xs text-zinc-500">/{{ $clinic->slug }}</span>
                        </td>
                        <td class="py-2 pe-4">{{ $subscription?->planConfig()['name'] ?? '-' }}</td>
                        <td class="py-2 pe-4">{{ $subscription?->status->label() ?? __('No subscription yet') }}</td>
                        <td class="py-2 pe-4 tabular-nums">{{ $clinic->memberships_count }}</td>
                        <td class="py-2 pe-4">{{ $clinic->created_at?->isoFormat('L') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-zinc-500">{{ __('No clinics found.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <flux:pagination :paginator="$this->clinics" class="mt-4" />
</section>
