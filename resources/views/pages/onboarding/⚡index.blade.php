<?php

use App\Enums\BrandColor;
use App\Enums\CalendarColor;
use App\Models\AvailabilityRule;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Rules\TeamName;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Support\PublicImage;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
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
 * Guided onboarding (Belivya phase 5): a seven-step assistant that sets up a
 * new clinic: details, logo, address, opening hours, professionals,
 * services and personalization. Every step saves to the database right
 * away, so the owner can leave and come back. Owners and admins only.
 */
new #[Title('Set up your clinic')] class extends Component
{
    use WithFileUploads;

    public const int STEPS = 7;

    #[Locked]
    public Team $team;

    public int $step = 1;

    public string $name = '';

    public string $phone = '';

    public string $contactEmail = '';

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    public string $addressLine = '';

    public string $addressCity = '';

    public string $addressState = '';

    public string $addressPostalCode = '';

    /** @var array<int, array{open: bool, start: string, end: string}> */
    public array $openingHours = [];

    public string $staffName = '';

    public string $staffSpecialties = '';

    public string $serviceName = '';

    public int $serviceDuration = 60;

    public string $servicePrice = '';

    /** @var array<int, int|string> */
    public array $serviceStaffIds = [];

    public string $brandColor = 'gold';

    public string $description = '';

    public string $whatsapp = '';

    public function mount(Team $current_team): void
    {
        $this->team = $current_team->refresh();

        Gate::authorize('update', $this->team);

        $this->name = $this->team->name;
        $this->phone = $this->team->phone ?? '';
        $this->contactEmail = $this->team->contact_email ?? '';
        $this->addressLine = $this->team->address_line ?? '';
        $this->addressCity = $this->team->address_city ?? '';
        $this->addressState = $this->team->address_state ?? '';
        $this->addressPostalCode = $this->team->address_postal_code ?? '';
        $this->openingHours = $this->team->weeklyOpeningHours();
        $this->brandColor = $this->team->brand_color->value;
        $this->description = $this->team->description ?? '';
        $this->whatsapp = $this->team->whatsapp ?? '';

        if ($this->team->opening_hours === null) {
            foreach (range(1, 5) as $weekday) {
                $this->openingHours[$weekday]['open'] = true;
            }
        }
    }

    /**
     * @return array<int, string>
     */
    public function stepLabels(): array
    {
        return [
            1 => __('Clinic details'),
            2 => __('Logo'),
            3 => __('Address'),
            4 => __('Opening hours'),
            5 => __('Professionals'),
            6 => __('Services'),
            7 => __('Personalization'),
        ];
    }

    public function goTo(int $step): void
    {
        $this->step = max(1, min(self::STEPS, $step));
        $this->resetErrorBag();
    }

    public function back(): void
    {
        $this->goTo($this->step - 1);
    }

    /**
     * Save the current step and move on to the next one.
     */
    public function next(): void
    {
        Gate::authorize('update', $this->team);

        match ($this->step) {
            1 => $this->saveDetails(),
            2 => $this->saveLogo(),
            3 => $this->saveAddress(),
            4 => $this->saveOpeningHours(),
            5 => $this->ensureStaff(),
            6 => $this->ensureService(),
            default => null,
        };

        if ($this->step === self::STEPS) {
            $this->finish();

            return;
        }

        $this->goTo($this->step + 1);
    }

    public function addStaff(): void
    {
        Gate::authorize('create', [Staff::class, $this->team]);

        $validated = $this->validate([
            'staffName' => ['required', 'string', 'max:255'],
            'staffSpecialties' => ['nullable', 'string', 'max:255'],
        ], [], ['staffName' => __('name')]);

        $limit = \App\Models\Subscription::enforced()
            ? app(\App\Actions\Billing\SubscriptionManager::class)->for($this->team)->planConfig()['staff_limit']
            : null;

        if ($limit !== null && Staff::query()->where('is_active', true)->count() >= $limit) {
            throw ValidationException::withMessages([
                'staffName' => __('Your plan allows up to :limit active professionals. Upgrade your plan in Subscription to add more.', ['limit' => $limit]),
            ]);
        }

        $colors = CalendarColor::cases();

        $staffMember = Staff::create([
            'name' => trim($validated['staffName']),
            'specialties' => filled($validated['staffSpecialties']) ? trim($validated['staffSpecialties']) : null,
            'color' => $colors[Staff::query()->count() % count($colors)],
            'is_active' => true,
        ]);

        // New professionals work during the clinic's opening hours; each
        // can be adjusted later in Staff > Availability.
        foreach ($this->team->refresh()->weeklyOpeningHours() as $weekday => $day) {
            if ($day['open']) {
                AvailabilityRule::create([
                    'staff_id' => $staffMember->id,
                    'weekday' => $weekday,
                    'start_time' => $day['start'],
                    'end_time' => $day['end'],
                ]);
            }
        }

        $this->staffName = '';
        $this->staffSpecialties = '';
        unset($this->staffMembers);

        Flux::toast(variant: 'success', text: __('Professional added.'));
    }

    public function addService(): void
    {
        Gate::authorize('create', [Service::class, $this->team]);

        $validated = $this->validate([
            'serviceName' => ['required', 'string', 'max:255'],
            'serviceDuration' => ['required', 'integer', 'between:5,480'],
            'servicePrice' => ['nullable', 'string', 'max:20'],
            'serviceStaffIds' => ['array'],
            'serviceStaffIds.*' => ['integer', Rule::exists('staff', 'id')->where('team_id', $this->team->id)],
        ], [], ['serviceName' => __('name'), 'serviceDuration' => __('duration')]);

        $priceMinor = null;

        if (filled($validated['servicePrice'])) {
            $priceMinor = Money::parseToMinor($validated['servicePrice']);

            if ($priceMinor === null || $priceMinor > 10_000_000) {
                throw ValidationException::withMessages([
                    'servicePrice' => __('Enter a valid price, for example 150,00. Leave empty for no price.'),
                ]);
            }
        }

        $staffIds = $validated['serviceStaffIds'] !== []
            ? $validated['serviceStaffIds']
            : Staff::query()->where('is_active', true)->pluck('id')->all();

        $colors = CalendarColor::cases();

        $service = Service::create([
            'name' => trim($validated['serviceName']),
            'duration_minutes' => $validated['serviceDuration'],
            'buffer_before_minutes' => 0,
            'buffer_after_minutes' => 0,
            'price_minor' => $priceMinor,
            'color' => $colors[(Service::query()->count() + 3) % count($colors)],
            'is_active' => true,
        ]);

        $service->staff()->sync($staffIds);

        $this->serviceName = '';
        $this->serviceDuration = 60;
        $this->servicePrice = '';
        $this->serviceStaffIds = [];
        unset($this->services);

        Flux::toast(variant: 'success', text: __('Service added.'));
    }

    /**
     * @return Collection<int, Staff>
     */
    #[Computed]
    public function staffMembers(): Collection
    {
        return Staff::query()->where('is_active', true)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function services(): Collection
    {
        return Service::query()->where('is_active', true)->withCount('staff')->orderBy('name')->get();
    }

    private function saveDetails(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', new TeamName],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s.]{8,32}$/'],
            'contactEmail' => ['nullable', 'string', 'email', 'max:255'],
        ], [
            'phone.regex' => __('Enter a valid phone number, for example (11) 98765-4321.'),
        ]);

        $this->team->update([
            'name' => trim($validated['name']),
            'phone' => $this->nullable($validated['phone']),
            'contact_email' => $this->nullable($validated['contactEmail']),
        ]);
    }

    private function saveLogo(): void
    {
        if ($this->logo === null) {
            return;
        }

        $this->validate(['logo' => PublicImage::rules()]);

        $previous = $this->team->logo_path;

        $this->team->update(['logo_path' => PublicImage::store($this->logo, $this->team->id, 'logo')]);

        PublicImage::delete($previous);

        $this->logo = null;
    }

    private function saveAddress(): void
    {
        $validated = $this->validate([
            'addressLine' => ['nullable', 'string', 'max:255'],
            'addressCity' => ['nullable', 'string', 'max:120'],
            'addressState' => ['nullable', 'string', 'max:60'],
            'addressPostalCode' => ['nullable', 'string', 'max:20', 'regex:/^[0-9\-\s.]{5,20}$/'],
        ], [
            'addressPostalCode.regex' => __('Enter a valid postal code, for example 01310-100.'),
        ]);

        $this->team->update([
            'address_line' => $this->nullable($validated['addressLine']),
            'address_city' => $this->nullable($validated['addressCity']),
            'address_state' => $this->nullable($validated['addressState']),
            'address_postal_code' => $this->nullable($validated['addressPostalCode']),
        ]);
    }

    private function saveOpeningHours(): void
    {
        $this->validate([
            'openingHours' => ['required', 'array', 'size:7'],
            'openingHours.*.open' => ['boolean'],
            'openingHours.*.start' => ['required', 'date_format:H:i'],
            'openingHours.*.end' => ['required', 'date_format:H:i'],
        ]);

        $hours = [];

        foreach (range(1, 7) as $weekday) {
            $day = $this->openingHours[$weekday];

            if ($day['open'] && $day['end'] <= $day['start']) {
                throw ValidationException::withMessages([
                    "openingHours.{$weekday}.end" => __('Closing time must be after opening time.'),
                ]);
            }

            $hours[$weekday] = ['open' => (bool) $day['open'], 'start' => $day['start'], 'end' => $day['end']];
        }

        if (! collect($hours)->contains(fn (array $day): bool => $day['open'])) {
            throw ValidationException::withMessages(['openingHours' => __('Open the clinic on at least one day.')]);
        }

        $this->team->update(['opening_hours' => $hours]);
    }

    private function ensureStaff(): void
    {
        if ($this->staffMembers->isEmpty()) {
            throw ValidationException::withMessages(['staffName' => __('Add at least one professional to continue.')]);
        }
    }

    private function ensureService(): void
    {
        if ($this->services->isEmpty()) {
            throw ValidationException::withMessages(['serviceName' => __('Add at least one service to continue.')]);
        }
    }

    private function finish(): void
    {
        $validated = $this->validate([
            'brandColor' => ['required', Rule::enum(BrandColor::class)],
            'description' => ['nullable', 'string', 'max:3000'],
            'whatsapp' => ['nullable', 'string', 'max:32'],
        ]);

        if (filled($validated['whatsapp']) && PhoneNumber::toWhatsApp($validated['whatsapp']) === null) {
            throw ValidationException::withMessages([
                'whatsapp' => __('Enter a valid WhatsApp number with area code, for example (11) 98765-4321.'),
            ]);
        }

        $this->team->update([
            'brand_color' => BrandColor::from($validated['brandColor']),
            'description' => $this->nullable($validated['description']),
            'whatsapp' => $this->nullable($validated['whatsapp']),
        ]);

        $this->team->forceFill(['onboarding_completed_at' => now()])->save();

        session()->flash('onboarding_done', true);

        $this->redirectRoute('dashboard', ['current_team' => $this->team->slug], navigate: false);
    }

    private function nullable(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}; ?>

<section class="mx-auto w-full max-w-3xl">
    <div>
        <flux:heading size="xl" class="font-display !text-4xl !font-semibold">{{ __('Set up your clinic') }}</flux:heading>
        <flux:text class="mt-1">{{ __('Seven quick steps. Everything is saved as you go and can be changed later.') }}</flux:text>
    </div>

    <ol class="mt-6 flex flex-wrap gap-2" aria-label="{{ __('Onboarding steps') }}" data-test="onboarding-steps">
        @foreach ($this->stepLabels() as $number => $label)
            <li>
                <button
                    type="button"
                    wire:click="goTo({{ $number }})"
                    @if ($number === $step) aria-current="step" @endif
                    @class([
                        'flex items-center gap-2 rounded-full border px-3 py-1 text-sm transition',
                        'border-brand-600 bg-brand-50 font-medium text-brand-800 dark:border-brand-400 dark:bg-brand-500/10 dark:text-brand-200' => $number === $step,
                        'border-zinc-200 text-zinc-600 hover:border-zinc-400 dark:border-zinc-700 dark:text-zinc-300' => $number !== $step,
                    ])
                >
                    <span class="tabular-nums">{{ $number }}</span>
                    <span>{{ $label }}</span>
                </button>
            </li>
        @endforeach
    </ol>

    <form wire:submit="next" class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="onboarding-step-{{ $step }}">
        <flux:heading size="lg">{{ __('Step :number of :total', ['number' => $step, 'total' => 7]) }} · {{ $this->stepLabels()[$step] }}</flux:heading>

        @if ($step === 1)
            <flux:input wire:model="name" :label="__('Clinic name')" required data-test="onboarding-name" />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="phone" :label="__('Phone')" placeholder="(11) 98765-4321" data-test="onboarding-phone" />
                <flux:input wire:model="contactEmail" type="email" :label="__('Contact email')" data-test="onboarding-email" />
            </div>
        @elseif ($step === 2)
            <flux:text>{{ __('Your logo appears in the system and on your booking page. You can skip this step.') }}</flux:text>
            @if ($team->logoUrl())
                <img src="{{ $team->logoUrl() }}" alt="{{ __('Current logo') }}" class="size-20 rounded-xl object-cover">
            @endif
            <flux:input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" :label="__('Logo')" data-test="onboarding-logo" />
            <div wire:loading wire:target="logo" class="text-sm text-zinc-500">{{ __('Uploading...') }}</div>
        @elseif ($step === 3)
            <flux:input wire:model="addressLine" :label="__('Street and number')" data-test="onboarding-address" />
            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model="addressCity" :label="__('City')" data-test="onboarding-city" />
                <flux:input wire:model="addressState" :label="__('State')" />
                <flux:input wire:model="addressPostalCode" :label="__('Postal code')" placeholder="01310-100" />
            </div>
        @elseif ($step === 4)
            <flux:error name="openingHours" />
            <div class="space-y-3">
                @foreach ($openingHours as $weekday => $day)
                    <div class="grid grid-cols-[8rem_1fr_1fr] items-center gap-3" wire:key="hours-{{ $weekday }}">
                        <flux:checkbox wire:model.live="openingHours.{{ $weekday }}.open" :label="\Carbon\CarbonImmutable::now()->startOfWeek()->addDays($weekday - 1)->locale(app()->getLocale())->isoFormat('dddd')" data-test="onboarding-day-{{ $weekday }}" />
                        <flux:input type="time" wire:model="openingHours.{{ $weekday }}.start" :disabled="! $day['open']" aria-label="{{ __('Opens at') }}" />
                        <div>
                            <flux:input type="time" wire:model="openingHours.{{ $weekday }}.end" :disabled="! $day['open']" aria-label="{{ __('Closes at') }}" />
                            <flux:error name="openingHours.{{ $weekday }}.end" />
                        </div>
                    </div>
                @endforeach
            </div>
        @elseif ($step === 5)
            <flux:text>{{ __('Add the professionals who take appointments. They start with the clinic opening hours as availability.') }}</flux:text>
            <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <flux:input wire:model="staffName" :label="__('Name')" data-test="onboarding-staff-name" />
                <flux:input wire:model="staffSpecialties" :label="__('Specialties')" />
                <flux:button wire:click="addStaff" icon="plus" data-test="onboarding-staff-add">{{ __('Add') }}</flux:button>
            </div>
            <flux:error name="staffName" />
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700" data-test="onboarding-staff-list">
                @forelse ($this->staffMembers as $member)
                    <li class="py-2 text-sm" wire:key="staff-{{ $member->id }}">{{ $member->name }} @if ($member->specialties)<span class="text-zinc-500">· {{ $member->specialties }}</span>@endif</li>
                @empty
                    <li class="py-2 text-sm text-zinc-500">{{ __('No professionals yet.') }}</li>
                @endforelse
            </ul>
        @elseif ($step === 6)
            <flux:text>{{ __('Add the procedures clients can book.') }}</flux:text>
            <div class="grid gap-3 sm:grid-cols-[2fr_1fr_1fr]">
                <flux:input wire:model="serviceName" :label="__('Name')" data-test="onboarding-service-name" />
                <flux:input type="number" min="5" max="480" wire:model="serviceDuration" :label="__('Duration (min)')" />
                <flux:input wire:model="servicePrice" :label="__('Price (R$)')" placeholder="150,00" />
            </div>
            @if ($this->staffMembers->count() > 1)
                <flux:checkbox.group wire:model="serviceStaffIds" :label="__('Who performs it (all if none selected)')">
                    @foreach ($this->staffMembers as $member)
                        <flux:checkbox :value="$member->id" :label="$member->name" wire:key="service-staff-{{ $member->id }}" />
                    @endforeach
                </flux:checkbox.group>
            @endif
            <div class="flex justify-end">
                <flux:button wire:click="addService" icon="plus" data-test="onboarding-service-add">{{ __('Add service') }}</flux:button>
            </div>
            <flux:error name="serviceName" />
            <flux:error name="servicePrice" />
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-700" data-test="onboarding-service-list">
                @forelse ($this->services as $service)
                    <li class="py-2 text-sm" wire:key="service-{{ $service->id }}">{{ $service->name }} <span class="text-zinc-500">· {{ $service->duration_minutes }} min @if ($service->price_minor !== null)· R$ {{ Money::toInput($service->price_minor) }}@endif</span></li>
                @empty
                    <li class="py-2 text-sm text-zinc-500">{{ __('No services yet.') }}</li>
                @endforelse
            </ul>
        @else
            <fieldset>
                <legend class="mb-2 text-sm font-medium text-zinc-900 dark:text-white">{{ __('Accent color') }}</legend>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach (BrandColor::cases() as $preset)
                        <label @class([
                            'flex cursor-pointer items-center gap-3 rounded-xl border p-3 transition',
                            'border-zinc-900 ring-1 ring-zinc-900 dark:border-white dark:ring-white' => $brandColor === $preset->value,
                            'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' => $brandColor !== $preset->value,
                        ]) wire:key="brand-{{ $preset->value }}">
                            <input type="radio" wire:model.live="brandColor" value="{{ $preset->value }}" class="sr-only" data-test="onboarding-brand-{{ $preset->value }}">
                            <span class="size-8 shrink-0 rounded-full" style="background-color: {{ $preset->solid() }}" aria-hidden="true"></span>
                            <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $preset->label() }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <flux:textarea wire:model="description" rows="4" :label="__('About the clinic (shown on your booking page)')" data-test="onboarding-description" />
            <flux:input wire:model="whatsapp" :label="__('WhatsApp for clients')" placeholder="(11) 98765-4321" />
        @endif

        <div class="flex items-center justify-between gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
            @if ($step > 1)
                <flux:button type="button" wire:click="back" variant="ghost" icon="arrow-left">{{ __('Back') }}</flux:button>
            @else
                <span></span>
            @endif
            <flux:button type="submit" variant="primary" data-test="onboarding-next">
                <span wire:loading.remove wire:target="next">{{ $step === 7 ? __('Finish setup') : __('Save and continue') }}</span>
                <span wire:loading wire:target="next">{{ __('Saving...') }}</span>
            </flux:button>
        </div>
    </form>
</section>
