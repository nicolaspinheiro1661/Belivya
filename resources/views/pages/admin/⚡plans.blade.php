<?php

use App\Models\AdminAuditLog;
use App\Models\FinancialTransaction;
use App\Models\Plan;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Platform admin: manage the commercial plans (name, monthly price, setup
 * fee, limits, features, availability). Price changes apply to new
 * checkouts; existing Mercado Pago subscriptions keep their amount until
 * the clinic changes plan. Every change is audited.
 */
new #[Layout('layouts::admin')] #[Title('Plans')] class extends Component
{
    public const array FEATURES = ['online_booking', 'clients', 'finance', 'email_reminders', 'whatsapp', 'gallery', 'onboarding', 'priority_support'];

    #[Locked]
    public ?int $planId = null;

    public string $name = '';

    public string $price = '';

    public string $setupFee = '';

    public ?int $staffLimit = null;

    public bool $whatsapp = false;

    public bool $available = true;

    /** @var array<int, string> */
    public array $features = [];

    /**
     * @return EloquentCollection<int, Plan>
     */
    #[Computed]
    public function plans(): EloquentCollection
    {
        Plan::catalog();

        return Plan::query()->orderBy('sort')->orderBy('id')->get();
    }

    public function edit(int $planId): void
    {
        $plan = Plan::query()->findOrFail($planId);

        $this->planId = $plan->id;
        $this->name = $plan->name;
        $this->price = Money::toInput($plan->price_minor);
        $this->setupFee = Money::toInput($plan->setup_fee_minor);
        $this->staffLimit = $plan->staff_limit;
        $this->whatsapp = $plan->whatsapp;
        $this->available = $plan->available;
        $this->features = array_values($plan->features);
        $this->resetErrorBag();

        Flux::modal('plan-form')->show();
    }

    public function save(): void
    {
        $plan = Plan::query()->findOrFail($this->planId);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'price' => ['required', 'string', 'max:20'],
            'setupFee' => ['nullable', 'string', 'max:20'],
            'staffLimit' => ['nullable', 'integer', 'between:1,500'],
            'whatsapp' => ['boolean'],
            'available' => ['boolean'],
            'features' => ['array'],
            'features.*' => ['in:'.implode(',', self::FEATURES)],
        ]);

        $priceMinor = Money::parseToMinor($validated['price']);
        $setupMinor = filled($validated['setupFee']) ? Money::parseToMinor($validated['setupFee']) : 0;

        if ($priceMinor === null || $priceMinor < 100) {
            throw ValidationException::withMessages(['price' => __('Enter a valid monthly price, for example 99,00.')]);
        }

        if ($setupMinor === null) {
            throw ValidationException::withMessages(['setupFee' => __('Enter a valid setup fee, for example 497,00, or leave it empty.')]);
        }

        if (! $validated['available'] && Plan::query()->where('available', true)->whereKeyNot($plan->id)->doesntExist()) {
            throw ValidationException::withMessages(['available' => __('At least one plan must stay available for sale.')]);
        }

        $before = $plan->only(['name', 'price_minor', 'setup_fee_minor', 'staff_limit', 'whatsapp', 'available', 'features']);

        $plan->update([
            'name' => trim($validated['name']),
            'price_minor' => $priceMinor,
            'setup_fee_minor' => $setupMinor,
            'staff_limit' => $validated['staffLimit'],
            'whatsapp' => $validated['whatsapp'],
            'available' => $validated['available'],
            'features' => array_values($validated['features']),
        ]);

        AdminAuditLog::record('plan.updated', null, null, ['plan' => $plan->key, 'before' => $before, 'after' => $plan->only(array_keys($before))]);

        unset($this->plans);
        Flux::modal('plan-form')->close();
        Flux::toast(variant: 'success', text: __('Plan saved. New prices apply to new checkouts.'));
    }

    public function money(int $minor): string
    {
        return FinancialTransaction::money($minor, 'BRL');
    }
}; ?>

<section class="w-full max-w-5xl">
    <flux:heading size="xl" class="font-display !text-4xl !font-semibold">{{ __('Plans') }}</flux:heading>
    <flux:subheading>{{ __('New prices apply to new checkouts. Existing Mercado Pago subscriptions keep their amount until the clinic changes plan.') }}</flux:subheading>

    <div class="mt-6 overflow-x-auto rounded-lg" tabindex="0" role="region" aria-label="{{ __('Plans') }}">
        <table class="min-w-full text-sm" data-test="admin-plans">
            <thead><tr class="border-b border-zinc-200 text-left text-zinc-500 dark:border-zinc-700">
                <th class="py-2 pe-4 font-medium">{{ __('Plan') }}</th><th class="py-2 pe-4 font-medium">{{ __('Monthly') }}</th><th class="py-2 pe-4 font-medium">{{ __('Setup fee') }}</th><th class="py-2 pe-4 font-medium">{{ __('Professionals') }}</th><th class="py-2 pe-4 font-medium">{{ __('For sale') }}</th><th class="py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
            </tr></thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($this->plans as $plan)
                    <tr wire:key="plan-{{ $plan->id }}" data-test="admin-plan-row">
                        <td class="py-2 pe-4 font-medium">{{ $plan->name }} <span class="text-xs text-zinc-500">({{ $plan->key }})</span></td>
                        <td class="py-2 pe-4 tabular-nums">{{ $this->money($plan->price_minor) }}</td>
                        <td class="py-2 pe-4 tabular-nums">{{ $this->money($plan->setup_fee_minor) }}</td>
                        <td class="py-2 pe-4">{{ $plan->staff_limit ?? __('Unlimited') }}</td>
                        <td class="py-2 pe-4">{{ $plan->available ? __('Yes') : __('No') }}</td>
                        <td class="py-2 text-right"><flux:button size="sm" wire:click="edit({{ $plan->id }})" data-test="admin-plan-edit">{{ __('Edit') }}</flux:button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <flux:modal name="plan-form" focusable class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">{{ __('Edit plan') }}</flux:heading>
            <flux:input wire:model="name" :label="__('Name')" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="price" :label="__('Monthly price (R$)')" inputmode="decimal" required data-test="admin-plan-price" />
                <flux:input wire:model="setupFee" :label="__('Setup fee (R$)')" inputmode="decimal" data-test="admin-plan-setup" />
            </div>
            <flux:input wire:model="staffLimit" type="number" min="1" :label="__('Active professionals limit')" :description="__('Empty means unlimited.')" />
            <flux:field variant="inline"><flux:switch wire:model="whatsapp" /><flux:label>{{ __('Automatic WhatsApp messages') }}</flux:label></flux:field>
            <flux:field variant="inline"><flux:switch wire:model="available" /><flux:label>{{ __('Available for sale') }}</flux:label></flux:field>
            <flux:error name="available" />
            <flux:checkbox.group wire:model="features" :label="__('Features shown on the pricing page')">
                @foreach (self::FEATURES as $feature)
                    <flux:checkbox value="{{ $feature }}" :label="$feature" />
                @endforeach
            </flux:checkbox.group>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="filled">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit" data-test="admin-plan-save">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
