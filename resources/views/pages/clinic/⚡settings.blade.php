<?php

use App\Enums\BrandColor;
use App\Models\ClinicPhoto;
use App\Models\WhatsAppMessage;
use App\Support\PhoneNumber;
use App\Models\Team;
use App\Rules\TeamName;
use App\Support\PublicImage;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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

    public string $description = '';

    public string $whatsapp = '';

    /** @var TemporaryUploadedFile|null */
    public $cover = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $newPhotos = [];

    public string $seoTitle = '';

    public string $seoDescription = '';

    public bool $whatsappEnabled = false;

    public string $whatsappPhoneNumberId = '';

    /** Write-only: never filled from the database, only replaces the stored token. */
    public string $whatsappToken = '';

    public string $whatsappTemplateLanguage = 'pt_BR';

    public string $whatsappTemplateConfirmation = '';

    public string $whatsappTemplateReminder = '';

    public string $whatsappTemplateCancellation = '';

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

    public function savePublicPage(): void
    {
        Gate::authorize('update', $this->team);

        $validated = $this->validate([
            'description' => ['nullable', 'string', 'max:3000'],
            'whatsapp' => ['nullable', 'string', 'max:32'],
        ]);

        if (filled($validated['whatsapp']) && PhoneNumber::toWhatsApp($validated['whatsapp']) === null) {
            throw ValidationException::withMessages([
                'whatsapp' => __('Enter a valid WhatsApp number with area code, for example (11) 98765-4321.'),
            ]);
        }

        $this->team->update([
            'description' => $this->nullable($validated['description']),
            'whatsapp' => $this->nullable($validated['whatsapp']),
        ]);

        Flux::toast(variant: 'success', text: __('Public page saved.'));
    }

    public function saveCover(): void
    {
        Gate::authorize('update', $this->team);

        $this->validate([
            'cover' => ['required', ...array_slice(PublicImage::rules(5120), 1)],
        ], [
            'cover.required' => __('Choose an image first.'),
        ]);

        $previous = $this->team->cover_photo_path;

        $this->team->update([
            'cover_photo_path' => PublicImage::store($this->cover, $this->team->id, 'cover', 2000),
        ]);

        PublicImage::delete($previous);

        $this->cover = null;

        Flux::toast(variant: 'success', text: __('Cover photo updated.'));
    }

    public function removeCover(): void
    {
        Gate::authorize('update', $this->team);

        PublicImage::delete($this->team->cover_photo_path);

        $this->team->update(['cover_photo_path' => null]);

        Flux::toast(variant: 'success', text: __('Cover photo removed.'));
    }

    public function uploadPhotos(): void
    {
        Gate::authorize('update', $this->team);

        $remaining = ClinicPhoto::MAX_PER_CLINIC - ClinicPhoto::query()->count();

        $this->validate([
            'newPhotos' => ['required', 'array', 'min:1', 'max:'.max(0, $remaining)],
            'newPhotos.*' => ['required', ...array_slice(PublicImage::rules(5120), 1)],
        ], [
            'newPhotos.required' => __('Choose at least one photo.'),
            'newPhotos.max' => __('A clinic can have up to :max photos. Remove some before adding more.', ['max' => ClinicPhoto::MAX_PER_CLINIC]),
        ]);

        $position = (int) ClinicPhoto::query()->max('position');

        foreach ($this->newPhotos as $photo) {
            ClinicPhoto::create([
                'path' => PublicImage::store($photo, $this->team->id, 'gallery'),
                'position' => ++$position,
            ]);
        }

        $count = count($this->newPhotos);
        $this->newPhotos = [];
        unset($this->photos);

        Flux::toast(variant: 'success', text: trans_choice(':count photo added.|:count photos added.', $count, ['count' => $count]));
    }

    public function updatePhotoCaption(int $photoId, string $caption): void
    {
        Gate::authorize('update', $this->team);

        $photo = ClinicPhoto::query()->findOrFail($photoId);

        $caption = trim($caption);

        if (mb_strlen($caption) > 120) {
            throw ValidationException::withMessages(['photoCaption' => __('Captions can have up to 120 characters.')]);
        }

        $photo->update(['caption' => $caption !== '' ? $caption : null]);
        unset($this->photos);

        Flux::toast(variant: 'success', text: __('Caption saved.'));
    }

    public function movePhoto(int $photoId, string $direction): void
    {
        Gate::authorize('update', $this->team);

        $photos = ClinicPhoto::query()->orderBy('position')->orderBy('id')->get()->values();
        $index = $photos->search(fn (ClinicPhoto $photo): bool => $photo->id === $photoId);

        if ($index === false) {
            abort(404);
        }

        $swapWith = $direction === 'up' ? $index - 1 : $index + 1;

        if ($swapWith < 0 || $swapWith >= $photos->count()) {
            return;
        }

        $ordered = $photos->all();
        [$ordered[$index], $ordered[$swapWith]] = [$ordered[$swapWith], $ordered[$index]];

        foreach ($ordered as $position => $photo) {
            $photo->update(['position' => $position + 1]);
        }

        unset($this->photos);
    }

    public function deletePhoto(int $photoId): void
    {
        Gate::authorize('update', $this->team);

        $photo = ClinicPhoto::query()->findOrFail($photoId);

        PublicImage::delete($photo->path);
        $photo->delete();
        unset($this->photos);

        Flux::toast(variant: 'success', text: __('Photo removed.'));
    }

    public function saveSeo(): void
    {
        Gate::authorize('update', $this->team);

        $validated = $this->validate([
            'seoTitle' => ['nullable', 'string', 'max:70'],
            'seoDescription' => ['nullable', 'string', 'max:170'],
        ]);

        $this->team->update([
            'seo_title' => $this->nullable($validated['seoTitle']),
            'seo_description' => $this->nullable($validated['seoDescription']),
        ]);

        Flux::toast(variant: 'success', text: __('Search engine settings saved.'));
    }

    public function saveWhatsAppApi(): void
    {
        Gate::authorize('update', $this->team);

        $validated = $this->validate([
            'whatsappEnabled' => ['boolean'],
            'whatsappPhoneNumberId' => ['nullable', 'required_if:whatsappEnabled,true', 'string', 'max:40', 'regex:/^\d{5,40}$/'],
            'whatsappToken' => ['nullable', 'string', 'max:1000'],
            'whatsappTemplateLanguage' => ['required', 'string', 'max:10', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
            'whatsappTemplateConfirmation' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'],
            'whatsappTemplateReminder' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'],
            'whatsappTemplateCancellation' => ['nullable', 'string', 'max:120', 'regex:/^[a-z0-9_]+$/'],
        ], [
            'whatsappPhoneNumberId.regex' => __('The Phone number ID only has digits. Copy it from WhatsApp Manager > API Setup.'),
            'whatsappTemplateConfirmation.regex' => __('Template names use lowercase letters, numbers and underscores.'),
            'whatsappTemplateReminder.regex' => __('Template names use lowercase letters, numbers and underscores.'),
            'whatsappTemplateCancellation.regex' => __('Template names use lowercase letters, numbers and underscores.'),
        ]);

        if ($validated['whatsappEnabled'] && blank($validated['whatsappToken']) && blank($this->team->whatsapp_access_token)) {
            throw ValidationException::withMessages([
                'whatsappToken' => __('Enter the access token to enable automatic messages.'),
            ]);
        }

        $attributes = [
            'whatsapp_enabled' => $validated['whatsappEnabled'],
            'whatsapp_phone_number_id' => $this->nullable($validated['whatsappPhoneNumberId']),
            'whatsapp_template_language' => $validated['whatsappTemplateLanguage'],
            'whatsapp_template_confirmation' => $this->nullable($validated['whatsappTemplateConfirmation']),
            'whatsapp_template_reminder' => $this->nullable($validated['whatsappTemplateReminder']),
            'whatsapp_template_cancellation' => $this->nullable($validated['whatsappTemplateCancellation']),
        ];

        if (filled($validated['whatsappToken'])) {
            $attributes['whatsapp_access_token'] = trim($validated['whatsappToken']);
        }

        $this->team->update($attributes);
        $this->whatsappToken = '';

        Flux::toast(variant: 'success', text: __('WhatsApp settings saved.'));
    }

    public function removeWhatsAppToken(): void
    {
        Gate::authorize('update', $this->team);

        $this->team->update(['whatsapp_access_token' => null, 'whatsapp_enabled' => false]);
        $this->whatsappEnabled = false;

        Flux::toast(variant: 'success', text: __('Access token removed. Automatic WhatsApp messages are off.'));
    }

    /**
     * @return EloquentCollection<int, ClinicPhoto>
     */
    #[Computed]
    public function photos(): EloquentCollection
    {
        return ClinicPhoto::query()->orderBy('position')->orderBy('id')->get();
    }

    /**
     * The last WhatsApp messages and their real delivery status.
     *
     * @return EloquentCollection<int, WhatsAppMessage>
     */
    #[Computed]
    public function recentWhatsAppMessages(): EloquentCollection
    {
        return WhatsAppMessage::query()->with('customer:id,name')->latest('id')->limit(15)->get();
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
        $this->description = $this->team->description ?? '';
        $this->whatsapp = $this->team->whatsapp ?? '';
        $this->seoTitle = $this->team->seo_title ?? '';
        $this->seoDescription = $this->team->seo_description ?? '';
        $this->whatsappEnabled = $this->team->whatsapp_enabled;
        $this->whatsappPhoneNumberId = $this->team->whatsapp_phone_number_id ?? '';
        $this->whatsappTemplateLanguage = $this->team->whatsapp_template_language;
        $this->whatsappTemplateConfirmation = $this->team->whatsapp_template_confirmation ?? '';
        $this->whatsappTemplateReminder = $this->team->whatsapp_template_reminder ?? '';
        $this->whatsappTemplateCancellation = $this->team->whatsapp_template_cancellation ?? '';
    }

    private function nullable(?string $value): ?string
    {
        return filled($value) ? trim($value) : null;
    }
}; ?>

<section class="w-full max-w-4xl">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl">{{ __('Clinic settings') }}</flux:heading>
            <flux:subheading>{{ __('How your clinic appears to clients on the booking page and in the system.') }}</flux:subheading>
        </div>
        <flux:button icon="arrow-top-right-on-square" :href="route('booking.show', ['tenant' => $team->slug])" target="_blank" data-test="clinic-public-page-link">{{ __('View public page') }}</flux:button>
    </div>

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

    {{-- Public page --}}
    <form wire:submit="savePublicPage" class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-public-form">
        <div>
            <flux:heading size="lg">{{ __('Public page') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Your page address: :url', ['url' => route('booking.show', ['tenant' => $team->slug])]) }}</flux:text>
        </div>

        <flux:textarea wire:model="description" :label="__('About the clinic')" rows="5" :description="__('Tell clients what makes your clinic special. Shown on your public page.')" data-test="clinic-description-input" />

        <flux:input wire:model="whatsapp" type="tel" :label="__('WhatsApp for contact')" placeholder="(11) 98765-4321" :description="__('Clients see a button to start a WhatsApp chat with this number.')" data-test="clinic-whatsapp-input" />

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="clinic-public-save">{{ __('Save public page') }}</flux:button>
        </div>
    </form>

    {{-- Cover photo --}}
    <div class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-cover-section">
        <div>
            <flux:heading size="lg">{{ __('Cover photo') }}</flux:heading>
            <flux:text class="mt-1">{{ __('A wide photo of your space shown at the top of your page. JPG, PNG or WebP up to 5 MB.') }}</flux:text>
        </div>

        <div class="overflow-hidden rounded-xl border border-zinc-200 bg-champagne/60 dark:border-zinc-700 dark:bg-zinc-800">
            @if ($cover && method_exists($cover, 'isPreviewable') && $cover->isPreviewable())
                <img src="{{ $cover->temporaryUrl() }}" alt="{{ __('New cover preview') }}" class="aspect-[3/1] w-full object-cover">
            @elseif ($team->coverUrl())
                <img src="{{ $team->coverUrl() }}" alt="{{ __('Current cover photo') }}" class="aspect-[3/1] w-full object-cover" data-test="clinic-cover-image">
            @else
                <div class="flex aspect-[3/1] w-full items-center justify-center text-sm text-zinc-500">{{ __('No cover photo yet') }}</div>
            @endif
        </div>

        <form wire:submit="saveCover" class="flex flex-wrap items-end gap-3">
            <flux:input type="file" wire:model="cover" accept="image/png,image/jpeg,image/webp" :label="__('Choose image')" class="min-w-60 flex-1" data-test="clinic-cover-input" />
            <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="cover, saveCover" data-test="clinic-cover-save">{{ __('Upload cover') }}</flux:button>
            @if ($team->cover_photo_path)
                <flux:button variant="ghost" wire:click="removeCover" wire:confirm="{{ __('Remove the cover photo?') }}">{{ __('Remove') }}</flux:button>
            @endif
        </form>
        <div wire:loading wire:target="cover" class="text-sm text-zinc-500">{{ __('Uploading image...') }}</div>
    </div>

    {{-- Gallery --}}
    <div class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-gallery-section">
        <div>
            <flux:heading size="lg">{{ __('Photo gallery') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Up to :max photos of your space, treatments and results. They are resized automatically for fast loading.', ['max' => \App\Models\ClinicPhoto::MAX_PER_CLINIC]) }}</flux:text>
        </div>

        @if ($this->photos->isNotEmpty())
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->photos as $photo)
                    <li wire:key="photo-{{ $photo->id }}" class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="clinic-gallery-item">
                        <img src="{{ $photo->url() }}" alt="{{ $photo->caption ?? __('Clinic photo') }}" class="aspect-[4/3] w-full object-cover" loading="lazy">
                        <div class="space-y-2 p-3" x-data="{ caption: @js($photo->caption ?? '') }">
                            <flux:input x-model="caption" size="sm" :aria-label="__('Photo caption')" :placeholder="__('Caption (optional)')" x-on:keydown.enter.prevent="$wire.updatePhotoCaption({{ $photo->id }}, caption)" />
                            <div class="flex items-center justify-between gap-1">
                                <flux:button size="xs" variant="ghost" x-on:click="$wire.updatePhotoCaption({{ $photo->id }}, caption)">{{ __('Save caption') }}</flux:button>
                                <div class="flex gap-1">
                                    <flux:button size="xs" variant="ghost" icon="arrow-left" wire:click="movePhoto({{ $photo->id }}, 'up')" :aria-label="__('Move earlier')" :disabled="$loop->first" />
                                    <flux:button size="xs" variant="ghost" icon="arrow-right" wire:click="movePhoto({{ $photo->id }}, 'down')" :aria-label="__('Move later')" :disabled="$loop->last" />
                                    <flux:button size="xs" variant="ghost" icon="trash" wire:click="deletePhoto({{ $photo->id }})" wire:confirm="{{ __('Remove this photo?') }}" :aria-label="__('Remove photo')" data-test="clinic-gallery-delete" />
                                </div>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <flux:error name="photoCaption" />
        @endif

        @if ($this->photos->count() < \App\Models\ClinicPhoto::MAX_PER_CLINIC)
            <form wire:submit="uploadPhotos" class="flex flex-wrap items-end gap-3">
                <flux:input type="file" wire:model="newPhotos" multiple accept="image/png,image/jpeg,image/webp" :label="__('Add photos')" class="min-w-60 flex-1" data-test="clinic-gallery-input" />
                <flux:button variant="primary" type="submit" wire:loading.attr="disabled" wire:target="newPhotos, uploadPhotos" data-test="clinic-gallery-save">{{ __('Upload photos') }}</flux:button>
            </form>
            <flux:error name="newPhotos.*" />
            <div wire:loading wire:target="newPhotos" class="text-sm text-zinc-500">{{ __('Uploading image...') }}</div>
        @endif
    </div>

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

    {{-- SEO --}}
    <form wire:submit="saveSeo" class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-seo-form" x-data="{ title: $wire.entangle('seoTitle'), description: $wire.entangle('seoDescription') }">
        <div>
            <flux:heading size="lg">{{ __('Google and social networks') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Optional. Leave empty and Belivya writes them from your clinic name, city, description and procedures.') }}</flux:text>
        </div>

        <div>
            <flux:input wire:model="seoTitle" x-model="title" :label="__('Page title')" maxlength="70" :placeholder="$team->seoTitle()" data-test="clinic-seo-title-input" />
            <flux:text size="sm" class="mt-1 tabular-nums"><span x-text="(title || '').length"></span>/70</flux:text>
        </div>
        <div>
            <flux:textarea wire:model="seoDescription" x-model="description" :label="__('Description for search results')" rows="2" maxlength="170" :placeholder="$team->seoDescription()" data-test="clinic-seo-description-input" />
            <flux:text size="sm" class="mt-1 tabular-nums"><span x-text="(description || '').length"></span>/170</flux:text>
        </div>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="clinic-seo-save">{{ __('Save') }}</flux:button>
        </div>
    </form>

    {{-- WhatsApp Business API --}}
    <form wire:submit="saveWhatsAppApi" class="mt-6 space-y-6 rounded-xl border border-zinc-200 p-6 dark:border-zinc-700" data-test="clinic-whatsapp-api-form">
        <div>
            <flux:heading size="lg">{{ __('Automatic WhatsApp messages') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Uses the official WhatsApp Business Platform (Cloud API) from Meta to send confirmations, reminders and cancellations to clients who agreed to receive them. You need a WhatsApp Business account, a verified number and approved message templates.') }}</flux:text>
        </div>

        <flux:field variant="inline">
            <flux:switch wire:model="whatsappEnabled" data-test="clinic-whatsapp-enabled" />
            <flux:label>{{ __('Send automatic WhatsApp messages') }}</flux:label>
        </flux:field>

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="whatsappPhoneNumberId" :label="__('Phone number ID')" inputmode="numeric" :description="__('WhatsApp Manager > API Setup.')" data-test="clinic-whatsapp-phone-id" />
            <div>
                <flux:input wire:model="whatsappToken" type="password" autocomplete="off" :label="__('Access token')" :placeholder="$team->whatsapp_access_token ? __('Stored securely. Type to replace.') : ''" :description="__('Permanent token of a system user. Stored encrypted.')" data-test="clinic-whatsapp-token" />
                @if ($team->whatsapp_access_token)
                    <flux:button size="xs" variant="ghost" class="mt-1" wire:click="removeWhatsAppToken" wire:confirm="{{ __('Remove the stored access token?') }}">{{ __('Remove token') }}</flux:button>
                @endif
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="whatsappTemplateConfirmation" :label="__('Confirmation template')" placeholder="confirmacao_agendamento" data-test="clinic-whatsapp-template-confirmation" />
            <flux:input wire:model="whatsappTemplateReminder" :label="__('Reminder template')" placeholder="lembrete_agendamento" />
            <flux:input wire:model="whatsappTemplateCancellation" :label="__('Cancellation template')" placeholder="cancelamento_agendamento" />
            <flux:input wire:model="whatsappTemplateLanguage" :label="__('Template language')" placeholder="pt_BR" />
        </div>
        @php($templateVar = fn (int $number): string => str_repeat('{', 2).$number.str_repeat('}', 2))
        <flux:text size="sm">{{ __('Each template receives 4 variables: :one client name, :two clinic name, :three procedure, :four date and time.', ['one' => $templateVar(1), 'two' => $templateVar(2), 'three' => $templateVar(3), 'four' => $templateVar(4)]) }}</flux:text>

        <div class="flex justify-end">
            <flux:button variant="primary" type="submit" data-test="clinic-whatsapp-save">{{ __('Save WhatsApp settings') }}</flux:button>
        </div>

        <div class="border-t border-zinc-200 pt-6 dark:border-zinc-700" data-test="clinic-whatsapp-log">
            <flux:heading size="sm">{{ __('Latest WhatsApp messages') }}</flux:heading>
            @if ($this->recentWhatsAppMessages->isEmpty())
                <flux:text size="sm" class="mt-2">{{ __('No WhatsApp messages yet.') }}</flux:text>
            @else
                <ul class="mt-3 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                    @foreach ($this->recentWhatsAppMessages as $message)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2" wire:key="wa-{{ $message->id }}">
                            <span>
                                <span class="font-medium text-zinc-900 dark:text-white">{{ $message->customer->name ?? $message->to_phone }}</span>
                                <span class="text-zinc-500 dark:text-zinc-400">&middot; {{ $message->kind->label() }} &middot; {{ $message->created_at?->setTimezone($team->timezone)->isoFormat('L LT') }}</span>
                                @if ($message->error)
                                    <span class="block text-xs text-red-700 dark:text-red-400">{{ $message->error }}</span>
                                @endif
                            </span>
                            <flux:badge size="sm" :color="match ($message->status) { \App\Enums\WhatsAppMessageStatus::Failed => 'red', \App\Enums\WhatsAppMessageStatus::Queued => 'zinc', \App\Enums\WhatsAppMessageStatus::Read => 'emerald', default => 'lime' }">{{ $message->status->label() }}</flux:badge>
                        </li>
                    @endforeach
                </ul>
            @endif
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
