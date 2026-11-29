<?php

use App\Actions\Availability\GetBookableSlots;
use App\Actions\Booking\BookAppointment;
use App\Data\BookingRequest;
use App\Data\CurrentTenant;
use App\Data\Slot;
use App\Exceptions\SlotNoLongerAvailableException;
use App\Mail\AppointmentConfirmationMail;
use App\Actions\WhatsApp\QueueAppointmentWhatsApp;
use App\Enums\AppointmentStatus;
use App\Enums\WhatsAppMessageKind;
use App\Models\ClinicPhoto;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The public booking flow (FR-BOOK-1..7): service, staff, slot, details,
 * confirm. Everything is validated server-side and the final slot check
 * plus the exclusion constraint live in BookAppointment (AC-3, AC-4).
 */
new #[Layout('layouts::booking')] class extends Component
{
    #[Locked]
    public Team $team;

    #[Locked]
    public int $step = 1;

    #[Locked]
    public ?int $serviceId = null;

    /** Either 'any' or a staff id as string (FR-BOOK-2). */
    #[Locked]
    public ?string $staffSelection = null;

    /** Local dates (tenant timezone) with at least one open slot. @var list<string> */
    #[Locked]
    public array $availableDates = [];

    #[Locked]
    public ?string $selectedDate = null;

    /** UTC start instant of the chosen slot (ISO 8601). */
    #[Locked]
    public ?string $selectedSlot = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $notes = '';

    /** Honeypot (SEC-RATE-2): humans never see or fill this field. */
    public string $website = '';

    /** Consent to WhatsApp messages about this appointment (phase 3). */
    public bool $whatsappOptIn = false;

    public function mount(string $tenant): void
    {
        $this->team = Team::query()->where('slug', $tenant)->firstOrFail();

        app(CurrentTenant::class)->set($this->team);
    }

    /**
     * Livewire update requests do not pass through ResolvePublicTenant, so
     * the tenant context is re-established from the locked team property
     * before any action runs (SEC-TENANT, ADR-0002).
     */
    public function hydrate(): void
    {
        app(CurrentTenant::class)->set($this->team);
    }

    public function rendering(View $view): void
    {
        $view->title(__('Book an appointment').' - '.$this->team->name)
            ->layoutData(['wide' => $this->step === 1, 'seo' => $this->seo()]);
    }

    /**
     * Back to the clinic page (step 1) from any booking step.
     */
    public function restart(): void
    {
        $this->resetErrorBag();
        $this->step = 1;
        $this->serviceId = null;
        $this->staffSelection = null;
        $this->resetSlotState();
        $this->scrollToTop();
    }

    /**
     * Search engine and social metadata for this clinic's public page:
     * title, description, canonical URL, share image and schema.org data.
     *
     * @return array<string, mixed>
     */
    public function seo(): array
    {
        $canonical = route('booking.show', ['tenant' => $this->team->slug]);
        $image = $this->team->coverUrl() ?? $this->team->logoUrl();
        $serviceNames = $this->services->pluck('name')->all();

        $jsonLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'BeautySalon',
            'name' => $this->team->name,
            'description' => $this->team->seoDescription($serviceNames),
            'url' => $canonical,
            'image' => $image !== null ? url($image) : null,
            'logo' => $this->team->logoUrl() !== null ? url($this->team->logoUrl()) : null,
            'telephone' => $this->team->phone ?? $this->team->whatsapp,
            'email' => $this->team->contact_email,
            'priceRange' => $this->priceRange(),
            'address' => $this->team->formattedAddress() === null ? null : array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $this->team->address_line,
                'addressLocality' => $this->team->address_city,
                'addressRegion' => $this->team->address_state,
                'postalCode' => $this->team->address_postal_code,
                'addressCountry' => 'BR',
            ]),
            'openingHoursSpecification' => $this->openingHoursSpecification(),
            'makesOffer' => $this->services->map(fn (Service $service): array => array_filter([
                '@type' => 'Offer',
                'itemOffered' => ['@type' => 'Service', 'name' => $service->name],
                'price' => $service->price_minor !== null ? number_format($service->price_minor / 100, 2, '.', '') : null,
                'priceCurrency' => $service->price_minor !== null ? $this->team->currency : null,
            ]))->values()->all() ?: null,
            'potentialAction' => [
                '@type' => 'ReserveAction',
                'target' => $canonical,
            ],
        ], fn ($value): bool => $value !== null && $value !== []);

        return [
            'title' => $this->team->seoTitle(),
            'description' => $this->team->seoDescription($serviceNames),
            'canonical' => $canonical,
            'image' => $image !== null ? url($image) : null,
            'preload_image' => $this->step === 1 ? $this->team->coverUrl() : null,
            'theme_color' => $this->team->brand_color->tint(),
            'json_ld' => $jsonLd,
            'type' => 'business.business',
            // Demo clinics stay out of search engines.
            'robots' => $this->team->is_demo ? 'noindex, nofollow' : null,
        ];
    }

    /**
     * Online booking is open while the clinic's subscription gives access.
     */
    #[Computed]
    public function bookingOpen(): bool
    {
        return ! \App\Models\Subscription::enforced()
            || app(\App\Actions\Billing\SubscriptionManager::class)->for($this->team)->hasAccess();
    }

    public function chooseService(int $serviceId): void
    {
        abort_unless($this->bookingOpen, 403);

        $service = Service::query()->bookable()->findOrFail($serviceId);

        $this->serviceId = $service->id;
        $this->staffSelection = null;
        $this->resetSlotState();
        $this->resetErrorBag();
        $this->step = 2;
        $this->scrollToTop();
    }

    public function chooseStaff(string $selection): void
    {
        $this->throttleStepAction();

        $service = $this->requireService();

        if ($selection === 'any') {
            $this->staffSelection = 'any';
        } else {
            $staffMember = $service->staff()->bookable()->findOrFail((int) $selection);
            $this->staffSelection = (string) $staffMember->id;
        }

        $this->refreshAvailableDates();
        $this->resetErrorBag();
        $this->step = 3;
        $this->scrollToTop();
    }

    public function selectDate(string $date): void
    {
        $this->throttleStepAction();

        if (! in_array($date, $this->availableDates, true)) {
            throw ValidationException::withMessages([
                'selectedDate' => __('Please pick one of the available days.'),
            ]);
        }

        $this->selectedDate = $date;
        $this->selectedSlot = null;
        unset($this->timeSlots);
    }

    public function chooseSlot(string $startsAt): void
    {
        $slot = $this->timeSlots->first(
            fn (Slot $slot): bool => $slot->startsAt->toIso8601String() === $startsAt,
        );

        if ($slot === null) {
            throw ValidationException::withMessages([
                'selectedSlot' => __('This time is no longer available. Please pick another slot.'),
            ]);
        }

        $this->selectedSlot = $slot->startsAt->toIso8601String();
        $this->resetErrorBag();
        $this->step = 4;
        $this->scrollToTop();
    }

    public function submitDetails(): void
    {
        $this->validate($this->detailRules(), $this->detailMessages());
        $this->ensureValidPhone();

        $this->step = 5;
        $this->scrollToTop();
    }

    public function back(): void
    {
        $this->resetErrorBag();
        $this->step = max(1, $this->step - 1);

        if ($this->step === 1) {
            $this->serviceId = null;
            $this->resetSlotState();
        }

        $this->scrollToTop();
    }

    public function confirmBooking(): void
    {
        // Honeypot (SEC-RATE-2): a filled hidden field means a bot. Drop
        // the submission silently; never reveal why nothing happened.
        if (filled($this->website)) {
            return;
        }

        $validated = $this->validate($this->detailRules(), $this->detailMessages());
        $this->ensureValidPhone();
        $startsAt = $this->validatedSlotStart();

        // Throttle before any work happens (SEC-RATE-1, non-leaky message).
        if (! RateLimiter::attempt('booking:'.request()->ip(), 10, fn (): bool => true, 60)) {
            throw ValidationException::withMessages([
                'booking' => __('Too many booking attempts. Please wait a minute and try again.'),
            ]);
        }

        try {
            $booked = app(BookAppointment::class)->handle($this->team, new BookingRequest(
                serviceId: $this->requireService()->id,
                staffId: $this->staffSelection === 'any' ? null : (int) $this->staffSelection,
                startsAt: $startsAt,
                customerName: $validated['name'],
                customerEmail: $validated['email'],
                customerPhone: $validated['phone'] !== '' ? $validated['phone'] : null,
                notes: $validated['notes'] !== '' ? $validated['notes'] : null,
                whatsappOptIn: $this->team->whatsAppApiReady() ? $this->whatsappOptIn : null,
            ));
        } catch (SlotNoLongerAvailableException $exception) {
            $this->refreshAvailableDates();
            $this->step = 3;

            throw ValidationException::withMessages([
                'selectedSlot' => $exception->getMessage(),
            ]);
        }

        Mail::to($booked->appointment->customer->email)->queue(
            new AppointmentConfirmationMail($booked->appointment, $booked->rawManageToken),
        );

        // WhatsApp confirmation for clients who opted in; a request that
        // still needs approval is confirmed on WhatsApp once approved.
        if ($booked->appointment->status === AppointmentStatus::Confirmed) {
            app(QueueAppointmentWhatsApp::class)->handle($booked->appointment, WhatsAppMessageKind::Confirmation);
        }

        $this->redirectRoute('booking.confirmed', [
            'tenant' => $this->team->slug,
            'token' => $booked->rawManageToken,
        ]);
    }

    /**
     * @return EloquentCollection<int, Service>
     */
    #[Computed]
    public function services(): EloquentCollection
    {
        return Service::query()->bookable()->orderBy('name')->get();
    }

    /**
     * Bookable professionals who deliver at least one bookable procedure.
     *
     * @return EloquentCollection<int, Staff>
     */
    #[Computed]
    public function teamMembers(): EloquentCollection
    {
        return Staff::query()
            ->bookable()
            ->whereHas('services', fn ($query) => $query->bookable())
            ->orderBy('name')
            ->get();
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
     * Today's opening hours in the clinic timezone, or null when the clinic
     * has not published opening hours.
     *
     * @return array{open: bool, start: string, end: string}|null
     */
    #[Computed]
    public function todayHours(): ?array
    {
        return $this->team->hasOpeningHours()
            ? $this->team->weeklyOpeningHours()[$this->todayWeekday]
            : null;
    }

    #[Computed]
    public function todayWeekday(): int
    {
        return CarbonImmutable::now($this->team->timezone)->dayOfWeekIso;
    }

    /**
     * The selected day's open times grouped into morning, afternoon and
     * evening, which is easier to scan on a phone.
     *
     * @return array<string, list<Slot>>
     */
    #[Computed]
    public function slotGroups(): array
    {
        $groups = [];

        foreach ($this->timeSlots as $slot) {
            $hour = (int) $slot->startsAt->setTimezone($this->team->timezone)->format('G');
            $label = $hour < 12 ? __('Morning') : ($hour < 18 ? __('Afternoon') : __('Evening'));
            $groups[$label][] = $slot;
        }

        return $groups;
    }

    #[Computed]
    public function service(): ?Service
    {
        return $this->serviceId === null
            ? null
            : Service::query()->bookable()->find($this->serviceId);
    }

    /**
     * @return EloquentCollection<int, Staff>
     */
    #[Computed]
    public function staffOptions(): EloquentCollection
    {
        return $this->service?->staff()->bookable()->orderBy('name')->get()
            ?? new EloquentCollection;
    }

    /**
     * The open start times for the selected day, deduplicated across staff
     * for "any available" (AC-2). One engine day per request keeps this
     * cheap; the booking action re-validates anyway.
     *
     * @return Collection<int, Slot>
     */
    #[Computed]
    public function timeSlots(): Collection
    {
        if ($this->service === null || $this->selectedDate === null) {
            return collect();
        }

        return app(GetBookableSlots::class)
            ->handle($this->team, $this->service, $this->chosenStaff(), $this->selectedDate, $this->selectedDate)
            ->unique(fn (Slot $slot): int => $slot->startsAt->getTimestamp())
            ->values();
    }

    /**
     * Every day of the booking horizon for the date picker; days without
     * slots render disabled (pages.md §Booking page).
     *
     * @return list<array{date: string, available: bool}>
     */
    #[Computed]
    public function dayOptions(): array
    {
        $today = CarbonImmutable::now($this->team->timezone);
        $days = [];

        for ($offset = 0; $offset <= $this->team->booking_horizon_days; $offset++) {
            $date = $today->addDays($offset)->format('Y-m-d');

            $days[] = [
                'date' => $date,
                'available' => in_array($date, $this->availableDates, true),
            ];
        }

        return $days;
    }

    #[Computed]
    public function selectedSlotLabel(): ?string
    {
        return $this->selectedSlot === null
            ? null
            : CarbonImmutable::parse($this->selectedSlot)
                ->setTimezone($this->team->timezone)
                ->locale(app()->getLocale())
                ->isoFormat('dddd, LL, HH:mm');
    }

    #[Computed]
    public function staffLabel(): ?string
    {
        if ($this->staffSelection === null) {
            return null;
        }

        return $this->staffSelection === 'any'
            ? __('Any available staff member')
            : $this->chosenStaff()?->name;
    }

    /**
     * Recompute which days of the horizon still have open slots. One
     * engine pass when entering the slot step or after a lost race; the
     * per-day slot list stays a single light query per request.
     */
    private function refreshAvailableDates(): void
    {
        $service = $this->requireService();
        $timezone = $this->team->timezone;
        $today = CarbonImmutable::now($timezone);

        $this->availableDates = app(GetBookableSlots::class)
            ->handle(
                $this->team,
                $service,
                $this->chosenStaff(),
                $today->format('Y-m-d'),
                $today->addDays($this->team->booking_horizon_days)->format('Y-m-d'),
            )
            ->map(fn (Slot $slot): string => $slot->startsAt->setTimezone($timezone)->format('Y-m-d'))
            ->unique()
            ->values()
            ->all();

        $this->selectedDate = $this->availableDates[0] ?? null;
        $this->selectedSlot = null;
        unset($this->timeSlots, $this->dayOptions);
    }

    /**
     * Throttle the step actions that trigger slot computation (entering
     * the time step, changing the day) per IP (SEC-RATE, Epic 10): the
     * engine pass is the most expensive unauthenticated code path. The
     * final confirm keeps its own, much tighter limit.
     */
    private function throttleStepAction(): void
    {
        if (! RateLimiter::attempt('booking-steps:'.request()->ip(), 60, fn (): bool => true, 60)) {
            throw ValidationException::withMessages([
                'booking' => __('Too many requests. Please wait a minute and try again.'),
            ]);
        }
    }

    private function chosenStaff(): ?Staff
    {
        if ($this->staffSelection === null || $this->staffSelection === 'any') {
            return null;
        }

        return Staff::query()->bookable()->find((int) $this->staffSelection);
    }

    private function requireService(): Service
    {
        $service = $this->service;

        if ($service === null) {
            throw ValidationException::withMessages([
                'serviceId' => __('Please choose a service first.'),
            ]);
        }

        return $service;
    }

    private function validatedSlotStart(): CarbonImmutable
    {
        if ($this->selectedSlot === null) {
            throw ValidationException::withMessages([
                'selectedSlot' => __('Please pick a time slot first.'),
            ]);
        }

        $startsAt = CarbonImmutable::parse($this->selectedSlot)->utc();

        if ($startsAt->isPast()) {
            throw ValidationException::withMessages([
                'selectedSlot' => __('This time has already passed. Please pick another slot.'),
            ]);
        }

        return $startsAt;
    }

    /**
     * @return array<string, list<string>>
     */
    private function detailRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'required_if:whatsappOptIn,true', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'whatsappOptIn' => ['boolean'],
        ];
    }

    /**
     * Bring the booking panel into view after a step change, so phones
     * never stay scrolled to the middle of the previous step.
     */
    private function scrollToTop(): void
    {
        $this->js("window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })");
    }

    /**
     * @return array<string, string>
     */
    private function detailMessages(): array
    {
        return [
            'phone.required_if' => __('Enter your WhatsApp number to receive messages there.'),
        ];
    }

    /**
     * A phone, when given, must look like a phone number; for WhatsApp it
     * must be a full number with area code.
     */
    private function ensureValidPhone(): void
    {
        $invalid = $this->whatsappOptIn
            ? PhoneNumber::toWhatsApp($this->phone) === null
            : $this->phone !== '' && preg_match('/^[0-9+()\-\s.]{6,64}$/', $this->phone) !== 1;

        if ($invalid) {
            throw ValidationException::withMessages([
                'phone' => __('Enter a valid phone number, for example (11) 98765-4321.'),
            ]);
        }
    }

    /**
     * "R$ 80,00 - R$ 450,00" style range for schema.org, or null.
     */
    private function priceRange(): ?string
    {
        $prices = $this->services->pluck('price_minor')->filter(fn ($price): bool => $price !== null);

        if ($prices->isEmpty()) {
            return null;
        }

        $format = fn (int $minor): string => (string) Number::currency($minor / 100, in: $this->team->currency, locale: app()->getLocale());

        return $prices->min() === $prices->max()
            ? $format((int) $prices->min())
            : $format((int) $prices->min()).' - '.$format((int) $prices->max());
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function openingHoursSpecification(): ?array
    {
        if (! $this->team->hasOpeningHours()) {
            return null;
        }

        $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

        return collect($this->team->weeklyOpeningHours())
            ->filter(fn (array $hours): bool => $hours['open'])
            ->map(fn (array $hours, int $weekday): array => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => 'https://schema.org/'.$days[$weekday],
                'opens' => $hours['start'],
                'closes' => $hours['end'],
            ])
            ->values()
            ->all();
    }

    private function resetSlotState(): void
    {
        $this->availableDates = [];
        $this->selectedDate = null;
        $this->selectedSlot = null;
        unset($this->timeSlots, $this->dayOptions);
    }
}; ?>

<div>
    @php
        $whatsAppLink = $team->whatsAppLink();
        $todayHours = $this->todayHours;
    @endphp

    @if ($step === 1)
        <div x-data="{ proceduresInView: false }">
        {{-- Hero --}}
        <section @class([
            'relative isolate overflow-hidden',
            'bg-zinc-950 text-white' => $team->coverUrl(),
            'bg-gradient-to-b from-white via-zinc-50 to-champagne/70 text-zinc-900 dark:from-zinc-950 dark:via-zinc-950 dark:to-zinc-900 dark:text-white' => ! $team->coverUrl(),
        ]) data-test="clinic-hero">
            @if ($team->coverUrl())
                <img src="{{ $team->coverUrl() }}" alt="" class="absolute inset-0 -z-10 size-full object-cover animate-fade-in" fetchpriority="high" decoding="async" data-test="clinic-cover">
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-zinc-950/90 via-zinc-950/55 to-zinc-950/25" aria-hidden="true"></div>
            @else
                <div class="pointer-events-none absolute -right-24 -top-24 -z-10 size-96 rounded-full bg-brand-100/70 blur-3xl dark:bg-brand-950/60" aria-hidden="true"></div>
            @endif

            <div class="mx-auto flex min-h-[26rem] w-full max-w-6xl flex-col justify-end px-4 pb-10 pt-16 sm:min-h-[30rem] sm:px-6 sm:pb-14">
                <div class="max-w-2xl animate-fade-up">
                    @if ($team->logoUrl())
                        <span class="mb-5 inline-flex size-20 items-center justify-center overflow-hidden rounded-2xl bg-white p-2 shadow-lg shadow-zinc-950/10 ring-1 ring-zinc-900/5">
                            <img src="{{ $team->logoUrl() }}" alt="{{ __('Logo of :name', ['name' => $team->name]) }}" class="max-h-full max-w-full object-contain" data-test="booking-clinic-logo">
                        </span>
                    @endif

                    @if ($team->address_city)
                        <p @class(['mb-3 inline-flex items-center gap-2 text-xs font-medium uppercase tracking-[0.2em]', 'text-white/80' => $team->coverUrl(), 'text-brand-700 dark:text-brand-300' => ! $team->coverUrl()])>
                            <span @class(['h-px w-8', 'bg-white/60' => $team->coverUrl(), 'bg-brand-400' => ! $team->coverUrl()]) aria-hidden="true"></span>
                            {{ collect([$team->address_city, $team->address_state])->filter()->implode(' - ') }}
                        </p>
                    @endif

                    <flux:heading size="xl" level="1" @class(['font-display !text-5xl !font-semibold !leading-[1.05] sm:!text-6xl', '!text-white' => $team->coverUrl()])>{{ $team->name }}</flux:heading>

                    @if ($team->description)
                        <p @class(['mt-4 max-w-xl text-base leading-relaxed sm:text-lg', 'text-white/85' => $team->coverUrl(), 'text-zinc-600 dark:text-zinc-300' => ! $team->coverUrl()]) data-test="clinic-tagline">
                            {{ \Illuminate\Support\Str::limit($team->description, 180) }}
                        </p>
                    @endif

                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <a href="#procedimentos" class="inline-flex items-center gap-2 rounded-full bg-brand-700 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-brand-900/20 transition hover:bg-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600" data-test="clinic-book-cta">
                            <flux:icon.calendar-days class="size-5" />
                            {{ __('Book an appointment') }}
                        </a>
                        @if ($whatsAppLink)
                            <a href="{{ $whatsAppLink }}" target="_blank" rel="noopener" @class([
                                'inline-flex items-center gap-2 rounded-full px-6 py-3 text-sm font-semibold transition focus:outline-2 focus:outline-offset-2 focus:outline-brand-600',
                                'bg-white/10 text-white ring-1 ring-white/40 backdrop-blur hover:bg-white/20' => $team->coverUrl(),
                                'bg-white text-zinc-900 ring-1 ring-zinc-300 hover:ring-brand-400 dark:bg-zinc-900 dark:text-white dark:ring-zinc-700' => ! $team->coverUrl(),
                            ]) data-test="clinic-whatsapp-cta">
                                <flux:icon.chat-bubble-oval-left-ellipsis class="size-5" />
                                {{ __('Talk on WhatsApp') }}
                            </a>
                        @endif
                    </div>

                    @if ($todayHours !== null)
                        <p @class(['mt-6 inline-flex items-center gap-2 text-sm', 'text-white/80' => $team->coverUrl(), 'text-zinc-600 dark:text-zinc-400' => ! $team->coverUrl()]) data-test="clinic-today-hours">
                            <span @class(['size-2 rounded-full', 'bg-emerald-400' => $todayHours['open'], 'bg-zinc-400' => ! $todayHours['open']]) aria-hidden="true"></span>
                            {{ $todayHours['open'] ? __('Open today, :start to :end', ['start' => $todayHours['start'], 'end' => $todayHours['end']]) : __('Closed today') }}
                        </p>
                    @endif
                </div>
            </div>
        </section>

        <div class="mx-auto w-full max-w-6xl px-4 sm:px-6">
            {{-- Procedures: the first booking step --}}
            <section id="procedimentos" aria-labelledby="services-heading" class="scroll-mt-6 py-14 sm:py-20" x-intersect:enter="proceduresInView = true" x-intersect:leave="proceduresInView = false">
                <div class="flex flex-wrap items-end justify-between gap-4" data-reveal>
                    <div>
                        <h2 id="services-heading" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white">{{ __('Procedures') }}</h2>
                        <p class="mt-2 text-zinc-600 dark:text-zinc-400">{{ __('Choose a procedure to see the available times.') }}</p>
                    </div>
                </div>

                @if (! $this->bookingOpen)
                    <flux:text class="mt-8" data-test="booking-closed">
                        {{ __('Online booking is temporarily unavailable. Please contact the clinic.') }}
                    </flux:text>
                @elseif ($this->services->isEmpty())
                    <flux:text class="mt-8" data-test="booking-empty-state">
                        {{ __('Online booking is not available yet. Please check back later.') }}
                    </flux:text>
                @else
                    <ul class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($this->services as $service)
                            <li data-reveal wire:key="service-{{ $service->id }}">
                                <button type="button" wire:click="chooseService({{ $service->id }})" data-test="booking-service-button"
                                    class="lift group flex h-full w-full flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-white text-left focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:border-zinc-800 dark:bg-zinc-900">
                                    @if ($service->imageUrl())
                                        <span class="block aspect-[4/3] overflow-hidden bg-zinc-100 dark:bg-zinc-800">
                                            <img src="{{ $service->imageUrl() }}" alt="" loading="lazy" decoding="async" class="size-full object-cover transition duration-500 group-hover:scale-[1.03] motion-reduce:transition-none motion-reduce:group-hover:scale-100" data-test="booking-service-image">
                                        </span>
                                    @endif
                                    <span class="flex flex-1 flex-col p-5">
                                        <span class="font-display text-xl font-semibold text-zinc-900 dark:text-white">{{ $service->name }}</span>
                                        @if ($service->description)
                                            <span class="mt-2 line-clamp-3 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $service->description }}</span>
                                        @endif
                                        <span class="mt-auto flex items-end justify-between gap-3 pt-5">
                                            <span class="inline-flex items-center gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                                                <flux:icon.clock class="size-4" />
                                                {{ __(':minutes minutes', ['minutes' => $service->duration_minutes]) }}
                                            </span>
                                            @if ($service->formattedPrice($team->currency))
                                                <span class="text-lg font-semibold tabular-nums text-zinc-900 dark:text-white" data-test="booking-service-price">{{ $service->formattedPrice($team->currency) }}</span>
                                            @endif
                                        </span>
                                        <span class="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 dark:text-brand-300">
                                            {{ __('See times') }}
                                            <flux:icon.arrow-right class="size-4 transition group-hover:translate-x-0.5 motion-reduce:transition-none" />
                                        </span>
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Team --}}
            @if ($this->teamMembers->isNotEmpty())
                <section aria-labelledby="team-heading" class="border-t border-zinc-200 py-14 sm:py-20 dark:border-zinc-800" data-test="clinic-team">
                    <h2 id="team-heading" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white" data-reveal>{{ __('Our team') }}</h2>
                    <ul class="mt-8 grid grid-cols-2 gap-5 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($this->teamMembers as $member)
                            <li class="text-center" data-reveal wire:key="member-{{ $member->id }}">
                                <span class="mx-auto flex aspect-square w-full max-w-44 items-center justify-center overflow-hidden rounded-full bg-champagne ring-1 ring-brand-200 dark:bg-zinc-800 dark:ring-zinc-700">
                                    @if ($member->photoUrl())
                                        <img src="{{ $member->photoUrl() }}" alt="{{ $member->name }}" loading="lazy" decoding="async" class="size-full object-cover">
                                    @else
                                        <span class="font-display text-4xl font-semibold text-brand-700 dark:text-brand-300" aria-hidden="true">{{ mb_strtoupper(mb_substr($member->name, 0, 1)) }}</span>
                                    @endif
                                </span>
                                <p class="mt-4 font-medium text-zinc-900 dark:text-white">{{ $member->name }}</p>
                                @if ($member->specialties)
                                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $member->specialties }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Gallery --}}
            @if ($this->photos->isNotEmpty())
                <section aria-labelledby="gallery-heading" class="border-t border-zinc-200 py-14 sm:py-20 dark:border-zinc-800" data-test="clinic-gallery">
                    <h2 id="gallery-heading" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white" data-reveal>{{ __('Our space') }}</h2>
                    <ul class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                        @foreach ($this->photos as $photo)
                            <li data-reveal wire:key="photo-{{ $photo->id }}" @class(['overflow-hidden rounded-2xl bg-zinc-100 dark:bg-zinc-800', 'col-span-2 lg:col-span-2 lg:row-span-2' => $loop->first && $this->photos->count() > 2])>
                                <figure class="relative size-full">
                                    <img src="{{ $photo->url() }}" alt="{{ $photo->caption ?? __('Photo of :clinic', ['clinic' => $team->name]) }}" loading="lazy" decoding="async" class="aspect-[4/3] size-full object-cover">
                                    @if ($photo->caption)
                                        <figcaption class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-zinc-950/70 to-transparent px-4 pb-3 pt-8 text-sm text-white">{{ $photo->caption }}</figcaption>
                                    @endif
                                </figure>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- About and location --}}
            <section aria-labelledby="about-heading" class="grid gap-10 border-t border-zinc-200 py-14 sm:py-20 lg:grid-cols-5 dark:border-zinc-800">
                <div class="lg:col-span-3" data-reveal>
                    <h2 id="about-heading" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white">{{ __('About :clinic', ['clinic' => $team->name]) }}</h2>
                    @if ($team->description)
                        <p class="mt-5 whitespace-pre-line leading-relaxed text-zinc-700 dark:text-zinc-300" data-test="clinic-description">{{ $team->description }}</p>
                    @endif

                    <dl class="mt-8 space-y-4 text-sm" data-test="booking-clinic-contact">
                        @if ($team->formattedAddress())
                            <div class="flex gap-3">
                                <dt class="sr-only">{{ __('Address') }}</dt>
                                <flux:icon.map-pin class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                                <dd>
                                    <span class="text-zinc-900 dark:text-white">{{ $team->formattedAddress() }}</span>
                                    <a href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($team->name.', '.$team->formattedAddress()) }}" target="_blank" rel="noopener" class="mt-1 block font-medium text-brand-700 underline hover:text-brand-800 dark:text-brand-300">{{ __('Open in maps') }}</a>
                                </dd>
                            </div>
                        @endif
                        @if ($team->phone)
                            <div class="flex gap-3">
                                <dt class="sr-only">{{ __('Phone') }}</dt>
                                <flux:icon.phone class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                                <dd><a href="tel:{{ preg_replace('/[^0-9+]/', '', $team->phone) }}" class="text-zinc-900 hover:underline dark:text-white">{{ $team->phone }}</a></dd>
                            </div>
                        @endif
                        @if ($whatsAppLink)
                            <div class="flex gap-3">
                                <dt class="sr-only">WhatsApp</dt>
                                <flux:icon.chat-bubble-oval-left-ellipsis class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                                <dd><a href="{{ $whatsAppLink }}" target="_blank" rel="noopener" class="text-zinc-900 hover:underline dark:text-white">{{ $team->whatsapp }}</a></dd>
                            </div>
                        @endif
                        <div class="flex gap-3">
                            <dt class="sr-only">{{ __('Privacy and your data') }}</dt>
                            <flux:icon.shield-check class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                            <dd><a href="{{ route('privacy.request', ['tenant' => $team->slug]) }}" class="text-zinc-900 hover:underline dark:text-white" data-test="clinic-privacy-link">{{ __('Privacy and your data') }}</a></dd>
                        </div>
                        @if ($team->contact_email)
                            <div class="flex gap-3">
                                <dt class="sr-only">{{ __('Email') }}</dt>
                                <flux:icon.envelope class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                                <dd><a href="mailto:{{ $team->contact_email }}" class="text-zinc-900 hover:underline dark:text-white">{{ $team->contact_email }}</a></dd>
                            </div>
                        @endif
                    </dl>
                </div>

                @if ($team->hasOpeningHours())
                    <div class="rounded-2xl border border-zinc-200 bg-white p-6 lg:col-span-2 dark:border-zinc-800 dark:bg-zinc-900" data-reveal data-test="booking-opening-hours">
                        <h3 class="font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ __('Opening hours') }}</h3>
                        <dl class="mt-4 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                            @foreach ($team->weeklyOpeningHours() as $weekday => $hours)
                                <div @class(['flex justify-between gap-4 py-2.5', 'font-semibold text-zinc-900 dark:text-white' => $weekday === $this->todayWeekday, 'text-zinc-600 dark:text-zinc-400' => $weekday !== $this->todayWeekday])>
                                    <dt>{{ ucfirst(\Carbon\CarbonImmutable::now()->startOfWeek(\Carbon\CarbonInterface::MONDAY)->addDays($weekday - 1)->locale(app()->getLocale())->isoFormat('dddd')) }}</dt>
                                    <dd class="tabular-nums">{{ $hours['open'] ? $hours['start'].' - '.$hours['end'] : __('Closed') }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endif
            </section>
        </div>

        {{-- Mobile action bar: hidden while the procedures are on screen, so it
             never covers the cards it points to. --}}
        <div x-show="! proceduresInView" x-transition.opacity.duration.200ms class="fixed inset-x-0 bottom-0 z-30 border-t border-zinc-200 bg-white/95 px-4 pt-3 backdrop-blur md:hidden dark:border-zinc-800 dark:bg-zinc-950/95" style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom))" data-test="clinic-mobile-bar">
            <div class="flex gap-3">
                <a href="#procedimentos" class="flex flex-1 items-center justify-center gap-2 rounded-full bg-brand-700 px-5 py-3 text-sm font-semibold text-white focus:outline-2 focus:outline-offset-2 focus:outline-brand-600">
                    <flux:icon.calendar-days class="size-5" />
                    {{ __('Book now') }}
                </a>
                @if ($whatsAppLink)
                    <a href="{{ $whatsAppLink }}" target="_blank" rel="noopener" class="flex items-center justify-center rounded-full px-4 py-3 text-zinc-900 ring-1 ring-zinc-300 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-white dark:ring-zinc-700" aria-label="{{ __('Talk on WhatsApp') }}">
                        <flux:icon.chat-bubble-oval-left-ellipsis class="size-5" />
                    </a>
                @endif
            </div>
        </div>
        </div>
    @else
        {{-- Booking steps 2 to 5 --}}
        <div id="agendar" class="mx-auto w-full max-w-2xl scroll-mt-4 px-4 py-6 sm:px-6 sm:py-10">
            <header class="flex items-center justify-between gap-3">
                <button type="button" wire:click="restart" class="inline-flex min-w-0 items-center gap-3 rounded-lg text-left focus:outline-2 focus:outline-offset-2 focus:outline-brand-600" data-test="booking-restart">
                    @if ($team->logoUrl())
                        <img src="{{ $team->logoUrl() }}" alt="" class="size-10 shrink-0 rounded-xl bg-white object-contain p-1 ring-1 ring-zinc-200 dark:ring-zinc-700">
                    @endif
                    <span class="min-w-0">
                        <span class="block truncate font-display text-xl font-semibold text-zinc-900 dark:text-white">{{ $team->name }}</span>
                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ __('Back to the clinic page') }}</span>
                    </span>
                </button>
                @if ($whatsAppLink)
                    <a href="{{ $whatsAppLink }}" target="_blank" rel="noopener" class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-3 py-2 text-sm font-medium text-zinc-700 ring-1 ring-zinc-300 hover:ring-brand-400 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:text-zinc-200 dark:ring-zinc-700">
                        <flux:icon.chat-bubble-oval-left-ellipsis class="size-4" />
                        <span class="hidden sm:inline">WhatsApp</span>
                        <span class="sr-only sm:hidden">{{ __('Talk on WhatsApp') }}</span>
                    </a>
                @endif
            </header>

            {{-- Progress --}}
            <nav aria-label="{{ __('Booking progress') }}" class="mt-6">
                @php($stepLabels = [1 => __('Service'), 2 => __('Staff'), 3 => __('Time'), 4 => __('Details'), 5 => __('Confirm')])
                <p class="text-xs font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">{{ __('Step :current of :total', ['current' => $step, 'total' => 5]) }} &middot; <span class="text-zinc-900 dark:text-white">{{ $stepLabels[$step] }}</span></p>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-800" role="progressbar" aria-valuemin="1" aria-valuemax="5" aria-valuenow="{{ $step }}" aria-label="{{ __('Booking progress') }}">
                    <div class="h-full rounded-full bg-brand-600 transition-[width] duration-500 ease-out motion-reduce:transition-none" style="width: {{ $step * 20 }}%"></div>
                </div>
                <ol class="sr-only">
                    @foreach ($stepLabels as $number => $label)
                        <li @if ($number === $step) aria-current="step" @endif>{{ $label }}</li>
                    @endforeach
                </ol>
            </nav>

            {{-- Selected procedure --}}
            @if ($this->service)
                <div class="mt-6 flex items-center gap-4 rounded-2xl border border-zinc-200 bg-white p-3 dark:border-zinc-800 dark:bg-zinc-900" data-test="booking-selected-service">
                    @if ($this->service->imageUrl())
                        <img src="{{ $this->service->imageUrl() }}" alt="" class="size-14 shrink-0 rounded-xl object-cover">
                    @endif
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium text-zinc-900 dark:text-white">{{ $this->service->name }}</p>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">
                            {{ __(':minutes minutes', ['minutes' => $this->service->duration_minutes]) }}
                            @if ($this->service->formattedPrice($team->currency))
                                &middot; <span class="font-medium text-zinc-900 dark:text-white">{{ $this->service->formattedPrice($team->currency) }}</span>
                            @endif
                        </p>
                    </div>
                    <flux:button size="sm" variant="ghost" wire:click="restart">{{ __('Change') }}</flux:button>
                </div>
            @endif

            <section wire:key="booking-step-{{ $step }}" class="mt-4 animate-fade-up rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm shadow-zinc-900/5 sm:p-8 dark:border-zinc-800 dark:bg-zinc-900" aria-live="polite">
                @if ($step === 2)
                    <flux:heading size="lg" level="2" class="font-display !text-2xl !font-semibold">{{ __('Who should it be with?') }}</flux:heading>

                    <ul class="mt-5 grid gap-3">
                        <li>
                            <button type="button" wire:click="chooseStaff('any')" data-test="booking-staff-any-button"
                                class="lift flex w-full items-center gap-4 rounded-xl border border-zinc-200 px-4 py-4 text-left hover:border-brand-500 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:border-zinc-700 dark:hover:border-brand-400">
                                <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-champagne text-brand-700 dark:bg-zinc-800 dark:text-brand-300"><flux:icon.sparkles class="size-6" /></span>
                                <span>
                                    <span class="block font-medium text-zinc-900 dark:text-white">{{ __('Any available') }}</span>
                                    <span class="mt-0.5 block text-sm text-zinc-600 dark:text-zinc-400">{{ __('We pick a free staff member for you.') }}</span>
                                </span>
                            </button>
                        </li>
                        @foreach ($this->staffOptions as $staffMember)
                            <li wire:key="staff-option-{{ $staffMember->id }}">
                                <button type="button" wire:click="chooseStaff('{{ $staffMember->id }}')" data-test="booking-staff-button"
                                    class="lift flex w-full items-center gap-4 rounded-xl border border-zinc-200 px-4 py-3 text-left hover:border-brand-500 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:border-zinc-700 dark:hover:border-brand-400">
                                    @if ($staffMember->photoUrl())
                                        <img src="{{ $staffMember->photoUrl() }}" alt="" class="size-12 shrink-0 rounded-full object-cover" data-test="booking-staff-photo">
                                    @else
                                        <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-champagne font-display text-xl font-semibold text-brand-700 dark:bg-zinc-800 dark:text-brand-300" aria-hidden="true">{{ mb_strtoupper(mb_substr($staffMember->name, 0, 1)) }}</span>
                                    @endif
                                    <span>
                                        <span class="block font-medium text-zinc-900 dark:text-white">{{ $staffMember->name }}</span>
                                        @if ($staffMember->specialties)
                                            <span class="block text-sm text-zinc-600 dark:text-zinc-400">{{ $staffMember->specialties }}</span>
                                        @endif
                                    </span>
                                </button>
                            </li>
                        @endforeach
                    </ul>

                    <flux:error name="serviceId" />
                    <flux:error name="booking" />
                @elseif ($step === 3)
                    <flux:heading size="lg" level="2" class="font-display !text-2xl !font-semibold">{{ __('Pick a day and time') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Times are shown in :timezone time.', ['timezone' => $team->timezone]) }}</flux:text>

                    @if (empty($this->availableDates))
                        <flux:text class="mt-4" data-test="booking-no-slots">
                            {{ __('There are no open time slots right now. Please check back later.') }}
                        </flux:text>
                        @if ($whatsAppLink)
                            <a href="{{ $whatsAppLink }}" target="_blank" rel="noopener" class="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-brand-700 underline dark:text-brand-300">{{ __('Ask the clinic on WhatsApp') }}</a>
                        @endif
                    @else
                        <div class="-mx-5 mt-5 sm:mx-0" role="group" aria-label="{{ __('Available days') }}">
                            <div class="flex snap-x snap-mandatory gap-2 overflow-x-auto px-5 pb-2 sm:px-0 [scrollbar-width:thin]">
                                @foreach ($this->dayOptions as $day)
                                    @php($dayDate = \Carbon\CarbonImmutable::parse($day['date'])->locale(app()->getLocale()))
                                    <button type="button" wire:click="selectDate('{{ $day['date'] }}')" @disabled(! $day['available'])
                                        aria-pressed="{{ $selectedDate === $day['date'] ? 'true' : 'false' }}"
                                        aria-label="{{ ucfirst($dayDate->isoFormat('dddd, LL')) }}{{ $day['available'] ? '' : ' - '.__('Not available.') }}"
                                        wire:key="day-{{ $day['date'] }}"
                                        data-test="booking-day-button"
                                        @class([
                                            'flex min-w-[4.25rem] shrink-0 snap-start flex-col items-center rounded-xl border px-3 py-2.5 text-sm transition focus:outline-2 focus:outline-offset-2 focus:outline-brand-600',
                                            'border-brand-600 bg-brand-600 text-white shadow-md shadow-brand-900/20' => $selectedDate === $day['date'],
                                            'border-zinc-200 text-zinc-900 hover:border-brand-500 dark:border-zinc-700 dark:text-white' => $selectedDate !== $day['date'] && $day['available'],
                                            'cursor-not-allowed border-zinc-100 text-zinc-400 line-through dark:border-zinc-800 dark:text-zinc-600' => ! $day['available'],
                                        ])>
                                        <span class="text-[11px] font-medium uppercase">{{ $dayDate->isoFormat('ddd') }}</span>
                                        <span class="text-lg font-semibold leading-tight">{{ $dayDate->isoFormat('D') }}</span>
                                        <span class="text-[11px]">{{ $dayDate->isoFormat('MMM') }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-6" role="group" aria-label="{{ __('Available start times') }}" wire:loading.class="opacity-50" wire:target="selectDate">
                            @if ($this->timeSlots->isEmpty())
                                <flux:text>{{ __('No open times on this day. Please pick another day.') }}</flux:text>
                            @else
                                @foreach ($this->slotGroups as $groupLabel => $groupSlots)
                                    <p class="mb-2 mt-4 text-xs font-medium uppercase tracking-wider text-zinc-500 first:mt-0 dark:text-zinc-400">{{ $groupLabel }}</p>
                                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                                        @foreach ($groupSlots as $slot)
                                            <button type="button" wire:click="chooseSlot('{{ $slot->startsAt->toIso8601String() }}')" data-test="booking-slot-button" wire:key="slot-{{ $slot->startsAt->getTimestamp() }}"
                                                class="rounded-xl border border-zinc-200 px-3 py-3 text-center font-semibold tabular-nums text-zinc-900 transition hover:border-brand-500 hover:bg-brand-50 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 active:scale-[0.98] motion-reduce:active:scale-100 dark:border-zinc-700 dark:text-white dark:hover:border-brand-400 dark:hover:bg-zinc-800">
                                                {{ $slot->startsAt->setTimezone($team->timezone)->format('H:i') }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    @endif

                    <flux:error name="selectedDate" />
                    <flux:error name="selectedSlot" />
                    <flux:error name="booking" />
                @elseif ($step === 4)
                    <flux:heading size="lg" level="2" class="font-display !text-2xl !font-semibold">{{ __('Your details') }}</flux:heading>

                    <form wire:submit="submitDetails" class="mt-5 space-y-4">
                        <flux:input wire:model="name" :label="__('Full name')" required autocomplete="name" data-test="booking-name-input" />
                        <flux:input wire:model="email" type="email" inputmode="email" :label="__('Email')" required autocomplete="email" :description="__('Your confirmation and personal link arrive here.')" data-test="booking-email-input" />
                        <flux:input wire:model="phone" type="tel" inputmode="tel" :label="__('Phone / WhatsApp')" :description="$team->whatsAppApiReady() ? null : __('Optional')" autocomplete="tel" placeholder="(11) 98765-4321" data-test="booking-phone-input" />
                        @if ($team->whatsAppApiReady())
                            <flux:checkbox wire:model="whatsappOptIn" :label="__('I want to receive the confirmation and reminders on WhatsApp')" :description="__(':clinic will send messages about this appointment only. You can reply STOP at any time.', ['clinic' => $team->name])" data-test="booking-whatsapp-optin" />
                        @endif
                        <flux:textarea wire:model="notes" :label="__('Notes')" :description="__('Optional. Anything we should know beforehand?')" rows="3" data-test="booking-notes-input" />

                        <flux:button variant="primary" type="submit" class="w-full !rounded-full !py-3" data-test="booking-details-continue">{{ __('Continue') }}</flux:button>
                    </form>
                @else
                    <flux:heading size="lg" level="2" class="font-display !text-2xl !font-semibold">{{ __('Confirm your booking') }}</flux:heading>

                    <dl class="mt-5 divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Service') }}</dt>
                            <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $this->service?->name }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Staff') }}</dt>
                            <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $this->staffLabel }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ __('When') }}</dt>
                            <dd class="text-right font-medium text-zinc-900 dark:text-white">
                                {{ $this->selectedSlotLabel }}
                                <span class="block text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ $team->timezone }}</span>
                            </dd>
                        </div>
                        @if ($this->service?->formattedPrice($team->currency))
                            <div class="flex justify-between gap-4 py-3">
                                <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Price') }}</dt>
                                <dd class="text-right font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $this->service->formattedPrice($team->currency) }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Name') }}</dt>
                            <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $name }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-3">
                            <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Email') }}</dt>
                            <dd class="break-all text-right font-medium text-zinc-900 dark:text-white">{{ $email }}</dd>
                        </div>
                        @if ($phone !== '')
                            <div class="flex justify-between gap-4 py-3">
                                <dt class="text-zinc-600 dark:text-zinc-400">{{ __('Phone') }}</dt>
                                <dd class="text-right font-medium text-zinc-900 dark:text-white">{{ $phone }}</dd>
                            </div>
                        @endif
                    </dl>

                    <form wire:submit="confirmBooking" class="mt-6">
                        <div class="sr-only" aria-hidden="true">
                            <label for="booking-website-field">{{ __('Website') }}</label>
                            <input id="booking-website-field" type="text" wire:model="website" name="website" tabindex="-1" autocomplete="off" />
                        </div>

                        <flux:error name="selectedSlot" />
                        <flux:error name="booking" />

                        <flux:button variant="primary" type="submit" class="mt-2 w-full !rounded-full !py-3" data-test="booking-confirm-button">{{ __('Confirm booking') }}</flux:button>

                        <p class="mt-3 text-center text-xs text-zinc-500 dark:text-zinc-400" data-test="booking-privacy-notice">
                            {{ __('By confirming, you agree that :clinic uses your data to manage this appointment, as described in the', ['clinic' => $team->name]) }}
                            <a href="{{ route('privacy') }}" target="_blank" class="underline">{{ __('Privacy Policy') }}</a>.
                        </p>
                    </form>
                @endif

                <div class="mt-6 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <flux:button variant="ghost" size="sm" icon="arrow-left" wire:click="back" data-test="booking-back-button">
                        {{ __('Back') }}
                    </flux:button>
                </div>
            </section>
        </div>
    @endif
</div>
