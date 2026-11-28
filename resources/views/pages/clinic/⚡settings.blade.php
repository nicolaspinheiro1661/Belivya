<?php

use App\Enums\BrandColor;
use App\Models\Team;
use App\Rules\TeamName;
use App\Support\PublicImage;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Clinic settings (Belivya): public identity of the clinic shown on the
 * booking page and in the app shell: name, contact, address, logo,
 * opening hours and the brand accent. Owners and admins only
 * (TeamPolicy::update).
 */
new #[Title('Clinic settings')] class extends Component
{
    use WithFileUploads;

    #[Locked]
    public Team $team;

    public string $name = '';

    public string $phone = '';

    public string $contactEmail = '';

    public string $addressLine = '';

    public string $addressCity = '';

    public string $addressState = '';

    public string $addressPostalCode = '';

    public string $brandColor = 'gold';

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    /** @var array<int, array{open: bool, start: string, end: string}> */
    public array $openingHours = [];

    public function mount(Team $current_team): void
    {
        $this->team = $current_team->refresh();

        Gate::authorize('update', $this->team);

        $this->fillFromTeam();
    }

    public function saveProfile(): void
    {
        Gate::authorize('update', $this->team);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', new TeamName],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s.]{8,32}$/'],
            'contactEmail' => ['nullable', 'string', 'email', 'max:255'],
            'addressLine' => ['nullable', 'string', 'max:255'],
            'addressCity' => ['nullable', 'string', 'max:120'],
            'addressState' => ['nullable', 'string', 'max:60'],
            'addressPostalCode' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\-\s.]{5,20}$/'],
        ], [
            'phone.regex' => __('Enter a valid phone number, for example (11) 98765-4321.'),
            'addressPostalCode.regex' => __('Enter a valid postal code, for example 01310-100.'),
        ]);

        $this->team->update([
            'name' => trim($validated['name']),
            'phone' => $this->nullable($validated['phone']),
            'contact_email' => $this->nullable($validated['contactEmail']),
            'address_line' => $this->nullable($validated['addressLine']),
            'address_city' => $this->nullable($validated['addressCity']),
            'address_state' => $this->nullable($validated['addressState']),
            'address_postal_code' => $this->nullable($validated['addressPostalCode']),
        ]);

        Flux::toast(variant: 'success', text: __('Clinic details saved.'));
    }

    public function saveLogo(): void
    {
        Gate::authorize('update', $this->team);

        $this->validate([
            'logo' => ['required', ...array_slice(PublicImage::rules(), 1)],
        ], [
            'logo.required' => __('Choose an image first.'),
        ]);

        $previous = $this->team->logo_path;

        $this->team->update([
            'logo_path' => PublicImage::store($this->logo, $this->team->id, 'logo'),
        ]);

        PublicImage::delete($previous);

        $this->logo = null;

        Flux::toast(variant: 'success', text: __('Logo updated.'));
    }

    public function removeLogo(): void
    {
        Gate::authorize('update', $this->team);

        PublicImage::delete($this->team->logo_path);

        $this->team->update(['logo_path' => null]);

        Flux::toast(variant: 'success', text: __('Logo removed.'));
    }

    public function saveOpeningHours(): void
    {
        Gate::authorize('update', $this->team);

        $this->validate([
            'openingHours' => ['required', 'array', 'size:7'],
            'openingHours.*.open' => ['boolean'],
            'openingHours.*.start' => ['required', 'date_format:H:i'],
            'openingHours.*.end' => ['required', 'date_format:H:i'],
        ]);

        $hours = [];

        foreach (range(1, 7) as $weekday) {
            $day = $this->openingHours[$weekday] ?? null;

            if ($day === null) {
                throw ValidationException::withMessages(['openingHours' => __('Fill in every day of the week.')]);
            }

            if ($day['open'] && $day['end'] <= $day['start']) {
                throw ValidationException::withMessages([
                    "openingHours.{$weekday}.end" => __('Closing time must be after opening time.'),
                ]);
            }

            $hours[$weekday] = ['open' => (bool) $day['open'], 'start' => $day['start'], 'end' => $day['end']];
        }

        $this->team->update(['opening_hours' => $hours]);

        Flux::toast(variant: 'success', text: __('Opening hours saved.'));
    }

    public function saveBrand(): void
    {
        Gate::authorize('update', $this->team);

        $validated = $this->validate([
            'brandColor' => ['required', Rule::enum(BrandColor::class)],
        ]);

        $this->team->update(['brand_color' => BrandColor::from($validated['brandColor'])]);

        Flux::toast(variant: 'success', text: __('Visual identity saved.'));

        // Reload so the new accent applies to the whole app shell.
        $this->redirectRoute('clinic.settings', ['current_team' => $this->team->slug], navigate: false);
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function weekdays(): array
    {
        return [
            1 => __('Monday'),
            2 => __('Tuesday'),
            3 => __('Wednesday'),
            4 => __('Thursday'),
            5 => __('Friday'),
            6 => __('Saturday'),
            7 => __('Sunday'),
        ];
    }

    private function fillFromTeam(): void
    {
        $this->name = $this->team->name;
        $this->phone = $this->team->phone ?? '';
        $this->contactEmail = $this->team->contact_email ?? '';
        $this->addressLine = $this->team->address_line ?? '';
        $this->addressCity = $this->team->address_city ?? '';
        $this->addressState = $this->team->address_state ?? '';
        $this->addressPostalCode = $this->team->address_postal_code ?? '';
        $this->brandColor = $this->team->brand_color->value;
        $this->openingHours = $this->team->weeklyOpeningHours();
    }

    private function nullable(?string $value): ?string
    {
        return filled($value) ? trim($value) : null;
    }
}; ?>

<section class="w-full max-w-4xl">
    <flux:heading size="xl">{{ __('Clinic settings') }}</flux:heading>
    <flux:subheading>{{ __('How your clinic appears to clients on the booking page and in the system.') }}</flux:subheading>

    {{-- Details --}}
    <form wire:submit="saveProfile" class="mt-8 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-profile-form">
        <flux:heading size="lg">{{ __('Clinic details') }}</flux:heading>

        <flux:input wire:model="name" :label="__('Clinic name')" required data-test="clinic-name-input" />

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="phone" type="tel" :label="__('Phone / WhatsApp')" placeholder="(11) 3456-7890" data-test="clinic-phone-input" />
            <flux:input wire:model="contactEmail" type="email" :label="__('Contact email')" data-test="clinic-email-input" />
        </div>

        <flux:input wire:model="addressLine" :label="__('Address')" :placeholder="__('Street, number, suite')" data-test="clinic-address-input" />

        <div class="grid gap-4 sm:grid-cols-3">
            <flux:input wire:model="addressCity" :label="__('City')" data-test="clinic-city-input" />
            <flux:input wire:model="addressState" :label="__('State')" placeholder="SP" data-test="clinic-state-input" />
            <flux:input wire:model="addressPostalCode" :label="__('Postal code')" placeholder="01310-100" data-test="clinic-postal-input" />
        </div>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="clinic-profile-save">{{ __('Save details') }}</flux:button>
        </div>
    </form>

    {{-- Logo --}}
    <div class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-logo-section">
        <div>
            <flux:heading size="lg">{{ __('Logo') }}</flux:heading>
            <flux:text class="mt-1">{{ __('JPG, PNG or WebP up to 2 MB. Shown on your booking page and in the menu.') }}</flux:text>
        </div>

        <div class="flex flex-wrap items-center gap-6">
            <div class="flex size-24 items-center justify-center overflow-hidden rounded-xl border border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800">
                @if ($logo && method_exists($logo, 'isPreviewable') && $logo->isPreviewable())
                    <img src="{{ $logo->temporaryUrl() }}" alt="{{ __('New logo preview') }}" class="size-full object-contain">
                @elseif ($team->logoUrl())
                    <img src="{{ $team->logoUrl() }}" alt="{{ __('Logo of :name', ['name' => $team->name]) }}" class="size-full object-contain" data-test="clinic-logo-image">
                @else
                    <x-app-logo-icon class="size-10 text-zinc-400" aria-hidden="true" />
                @endif
            </div>

            <form wire:submit="saveLogo" class="flex flex-1 flex-wrap items-end gap-3">
                <flux:input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" :label="__('Choose image')" class="min-w-60 flex-1" data-test="clinic-logo-input" />
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="logo, saveLogo" data-test="clinic-logo-save">{{ __('Upload logo') }}</flux:button>
                @if ($team->logo_path)
                    <flux:button variant="ghost" wire:click="removeLogo" wire:confirm="{{ __('Remove the current logo?') }}" data-test="clinic-logo-remove">{{ __('Remove') }}</flux:button>
                @endif
            </form>
        </div>
        <div wire:loading wire:target="logo" class="text-sm text-zinc-500">{{ __('Uploading image...') }}</div>
    </div>

    {{-- Opening hours --}}
    <form wire:submit="saveOpeningHours" class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-hours-form">
        <div>
            <flux:heading size="lg">{{ __('Opening hours') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Shown to clients on the booking page. Bookable times still come from each professional\'s working hours.') }}</flux:text>
        </div>

        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($this->weekdays as $weekday => $label)
                <div class="flex flex-wrap items-center gap-4 py-3" wire:key="hours-{{ $weekday }}">
                    <flux:field variant="inline" class="w-40">
                        <flux:switch wire:model.live="openingHours.{{ $weekday }}.open" data-test="clinic-hours-open-{{ $weekday }}" />
                        <flux:label>{{ $label }}</flux:label>
                    </flux:field>

                    @if ($openingHours[$weekday]['open'] ?? false)
                        <div class="flex items-center gap-2">
                            <flux:input type="time" wire:model="openingHours.{{ $weekday }}.start" :aria-label="__('Opens at')" class="w-32" />
                            <span class="text-zinc-500">{{ __('to') }}</span>
                            <flux:input type="time" wire:model="openingHours.{{ $weekday }}.end" :aria-label="__('Closes at')" class="w-32" />
                        </div>
                        <flux:error name="openingHours.{{ $weekday }}.end" />
                    @else
                        <flux:text>{{ __('Closed') }}</flux:text>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="clinic-hours-save">{{ __('Save opening hours') }}</flux:button>
        </div>
    </form>

    {{-- Brand --}}
    <form wire:submit="saveBrand" class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-brand-form">
        <div>
            <flux:heading size="lg">{{ __('Colors and visual identity') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Accent color used on buttons and highlights, in the system and on your booking page.') }}</flux:text>
        </div>

        <fieldset>
            <legend class="sr-only">{{ __('Accent color') }}</legend>
            <div class="grid gap-3 sm:grid-cols-3">
                @foreach (BrandColor::cases() as $preset)
                    <label @class([
                        'flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition',
                        'border-zinc-900 ring-1 ring-zinc-900 dark:border-white dark:ring-white' => $brandColor === $preset->value,
                        'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' => $brandColor !== $preset->value,
                    ]) wire:key="brand-{{ $preset->value }}">
                        <input type="radio" wire:model.live="brandColor" value="{{ $preset->value }}" class="sr-only" data-test="clinic-brand-{{ $preset->value }}">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full" style="background-color: {{ $preset->tint() }}" aria-hidden="true">
                            <span class="size-5 rounded-full" style="background-color: {{ $preset->solid() }}"></span>
                        </span>
                        <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $preset->label() }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="clinic-brand-save">{{ __('Save visual identity') }}</flux:button>
        </div>
    </form>
</section>
