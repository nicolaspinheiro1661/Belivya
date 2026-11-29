<?php

use App\Models\FinancialTransaction;
use App\Models\Scopes\TenantScope;
use App\Models\SubscriptionPayment;
use App\Models\Team;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Platform admin: every payment Mercado Pago reported (setup fees and
 * monthly charges), across clinics, read-only.
 */
new #[Layout('layouts::admin')] #[Title('Payments')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $status = '';

    /**
     * @return LengthAwarePaginator<int, SubscriptionPayment>
     */
    #[Computed]
    public function payments(): LengthAwarePaginator
    {
        return SubscriptionPayment::query()
            ->withoutGlobalScope(TenantScope::class)
            ->when(in_array($this->status, ['approved', 'pending', 'rejected', 'refunded'], true), fn ($query) => $query->where('status', $this->status))
            ->latest('id')
            ->paginate(30);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function teamNames(): array
    {
        return Team::query()->whereIn('id', $this->payments->pluck('team_id'))->pluck('name', 'id')->all();
    }

    public function money(int $minor): string
    {
        return FinancialTransaction::money($minor, 'BRL');
    }
}; ?>

<section class="w-full">
    <flux:heading size="xl" class="font-display !text-4xl !font-semibold">{{ __('Payments') }}</flux:heading>
    <flux:subheading>{{ __('As reported by Mercado Pago and verified on the server.') }}</flux:subheading>

    <flux:select wire:model.live="status" :aria-label="__('Filter by status')" class="mt-6 max-w-56">
        <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
        <flux:select.option value="approved">{{ __('Approved') }}</flux:select.option>
        <flux:select.option value="pending">{{ __('Pending') }}</flux:select.option>
        <flux:select.option value="rejected">{{ __('Rejected') }}</flux:select.option>
        <flux:select.option value="refunded">{{ __('Refunded') }}</flux:select.option>
    </flux:select>

    <div class="mt-4 overflow-x-auto rounded-lg" tabindex="0" role="region" aria-label="{{ __('Payments') }}">
        <table class="min-w-full text-sm" data-test="admin-payments">
            <thead><tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                <th class="py-2 pe-4 font-medium">{{ __('Date') }}</th><th class="py-2 pe-4 font-medium">{{ __('Clinic') }}</th><th class="py-2 pe-4 font-medium">{{ __('Type') }}</th><th class="py-2 pe-4 font-medium">{{ __('Status') }}</th><th class="py-2 text-right font-medium">{{ __('Amount') }}</th>
            </tr></thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($this->payments as $payment)
                    <tr wire:key="p-{{ $payment->id }}">
                        <td class="py-2 pe-4">{{ ($payment->paid_at ?? $payment->created_at)?->isoFormat('L') }}</td>
                        <td class="py-2 pe-4"><a href="{{ route('admin.clinics.show', ['team' => $payment->team_id]) }}" wire:navigate class="underline">{{ $this->teamNames[$payment->team_id] ?? '#'.$payment->team_id }}</a></td>
                        <td class="py-2 pe-4">{{ $payment->kind === 'setup' ? __('Setup fee') : __('Monthly fee') }}</td>
                        <td class="py-2 pe-4">{{ $payment->status }}</td>
                        <td class="py-2 text-right tabular-nums">{{ $this->money($payment->amount_minor) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-8 text-center text-zinc-500">{{ __('No payments yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <flux:pagination :paginator="$this->payments" class="mt-4" />
</section>
