<?php

use App\Mail\DemoRequestReceivedMail;
use App\Models\DemoRequest;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Request a demo" form of the sales site (phase 5). Stores the lead for
 * the admin panel and notifies the sales inbox when SALES_EMAIL is set.
 * Collects only what sales needs, with explicit consent to be contacted.
 */
new #[Layout('components.layouts.public')] class extends Component
{
    #[Locked]
    public bool $sent = false;

    public string $name = '';

    public string $clinicName = '';

    public string $email = '';

    public string $phone = '';

    public string $city = '';

    public string $professionals = '';

    public string $message = '';

    public bool $consent = false;

    /** Honeypot: humans never fill this field. */
    public string $website = '';

    public function rendering(View $view): void
    {
        $view->title(__('Request a demo'));
    }

    public function submit(): void
    {
        if (filled($this->website)) {
            $this->sent = true;

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'clinicName' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:32', 'regex:/^[0-9+()\-\s.]{8,32}$/'],
            'city' => ['nullable', 'string', 'max:120'],
            'professionals' => ['nullable', Rule::in(['1', '2-3', '4-6', '7+'])],
            'message' => ['nullable', 'string', 'max:2000'],
            'consent' => ['accepted'],
        ], [
            'phone.regex' => __('Enter a valid phone number, for example (11) 98765-4321.'),
            'consent.accepted' => __('Please agree to be contacted about the demonstration.'),
        ]);

        if (! RateLimiter::attempt('demo-request:'.request()->ip(), 5, fn (): bool => true, 3600)) {
            throw ValidationException::withMessages(['email' => __('Too many requests. Please wait a minute and try again.')]);
        }

        $lead = DemoRequest::query()->create([
            'name' => trim($validated['name']),
            'clinic_name' => trim($validated['clinicName']),
            'email' => mb_strtolower(trim($validated['email'])),
            'phone' => trim($validated['phone']),
            'city' => filled($validated['city']) ? trim($validated['city']) : null,
            'professionals' => filled($validated['professionals']) ? $validated['professionals'] : null,
            'message' => filled($validated['message']) ? $validated['message'] : null,
            'contact_consent_at' => now(),
        ]);

        if (filled(config('belivya.sales.email'))) {
            Mail::to(config('belivya.sales.email'))->queue(new DemoRequestReceivedMail(
                leadName: $lead->name,
                clinicName: $lead->clinic_name,
                email: $lead->email,
                phone: $lead->phone,
                city: $lead->city,
                professionals: $lead->professionals,
                leadMessage: $lead->message,
                adminUrl: route('admin.leads'),
            ));
        }

        $this->reset('name', 'clinicName', 'email', 'phone', 'city', 'professionals', 'message', 'consent');
        $this->sent = true;
    }
}; ?>

<div class="mx-auto w-full max-w-2xl px-4 py-16 sm:px-6">
    <p class="text-xs font-medium uppercase tracking-[0.2em] text-brand-700 dark:text-brand-300">{{ __('Demonstration') }}</p>
    <h1 class="mt-3 font-display text-4xl font-semibold text-zinc-900 sm:text-5xl dark:text-white">{{ __('See Belivya working for your clinic') }}</h1>
    <p class="mt-4 text-lg text-zinc-600 dark:text-zinc-300">{{ __('In 30 minutes we show the online booking, the schedule, clients and finance, with your services. No commitment.') }}</p>

    @if ($sent)
        <div class="mt-10 animate-fade-up rounded-2xl border border-zinc-200 bg-champagne/60 p-6 dark:border-zinc-800 dark:bg-zinc-900" data-test="demo-request-sent">
            <h2 class="font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ __('Request received') }}</h2>
            <p class="mt-2 text-zinc-700 dark:text-zinc-300">{{ __('We will contact you to schedule the demonstration.') }}</p>
        </div>
    @else
        <form wire:submit="submit" class="mt-10 space-y-5 rounded-2xl border border-zinc-200 bg-white p-6 sm:p-8 dark:border-zinc-800 dark:bg-zinc-900" data-test="demo-request-form">
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="name" data-test="demo-name" :label="__('Your name')" required autocomplete="name" />
                <flux:input wire:model="clinicName" data-test="demo-clinic" :label="__('Clinic name')" required autocomplete="organization" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="email" type="email" data-test="demo-email" :label="__('Email')" required autocomplete="email" />
                <flux:input wire:model="phone" type="tel" data-test="demo-phone" :label="__('Phone / WhatsApp')" required autocomplete="tel" placeholder="(11) 98765-4321" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="city" :label="__('City')" autocomplete="address-level2" />
                <flux:select wire:model="professionals" :label="__('How many professionals?')">
                    <flux:select.option value="">{{ __('Choose') }}</flux:select.option>
                    <flux:select.option value="1">1</flux:select.option>
                    <flux:select.option value="2-3">2 - 3</flux:select.option>
                    <flux:select.option value="4-6">4 - 6</flux:select.option>
                    <flux:select.option value="7+">7+</flux:select.option>
                </flux:select>
            </div>
            <flux:textarea wire:model="message" :label="__('Anything you want us to show? (optional)')" rows="3" />

            <div class="flex items-start gap-2">
                <input id="demo-consent" type="checkbox" wire:model="consent" class="mt-0.5 size-4 shrink-0 accent-[var(--color-accent)]" data-test="demo-consent" />
                <label for="demo-consent" class="text-sm text-zinc-700 dark:text-zinc-300">{{ __('I agree to be contacted by Belivya about this demonstration, as described in the Privacy Policy.') }}</label>
            </div>
            <flux:error name="consent" />

            <div class="sr-only" aria-hidden="true">
                <label for="demo-website">{{ __('Website') }}</label>
                <input id="demo-website" type="text" wire:model="website" tabindex="-1" autocomplete="off" />
            </div>

            <flux:button variant="primary" type="submit" class="w-full !rounded-full !py-3" data-test="demo-request-submit">{{ __('Request my demo') }}</flux:button>
        </form>
    @endif
</div>
