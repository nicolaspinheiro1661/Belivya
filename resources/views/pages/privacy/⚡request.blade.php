<?php

use App\Data\CurrentTenant;
use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Mail\DataRequestVerificationMail;
use App\Models\DataRequest;
use App\Models\Team;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Public LGPD request form of one clinic: a client asks for access,
 * correction or deletion of their data. The request reaches the clinic only
 * after the email is confirmed; the answer never reveals whether the email
 * exists among the clinic's clients.
 */
new #[Layout('layouts::booking')] class extends Component
{
    #[Locked]
    public Team $team;

    #[Locked]
    public bool $submitted = false;

    public string $name = '';

    public string $email = '';

    public string $type = 'access';

    public string $message = '';

    /** Honeypot: humans never fill this field. */
    public string $website = '';

    public function mount(string $tenant): void
    {
        $this->team = Team::query()->where('slug', $tenant)->firstOrFail();

        app(CurrentTenant::class)->set($this->team);
    }

    public function hydrate(): void
    {
        app(CurrentTenant::class)->set($this->team);
    }

    public function rendering(View $view): void
    {
        $view->title(__('Privacy and your data').' - '.$this->team->name)
            ->layoutData(['seo' => ['robots' => 'noindex, nofollow']]);
    }

    public function submit(): void
    {
        if (filled($this->website)) {
            $this->submitted = true;

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'type' => ['required', Rule::enum(DataRequestType::class)],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! RateLimiter::attempt('data-request:'.request()->ip(), 5, fn (): bool => true, 3600)) {
            throw ValidationException::withMessages([
                'email' => __('Too many requests. Please wait a minute and try again.'),
            ]);
        }

        $token = Str::random(64);

        DataRequest::create([
            'type' => DataRequestType::from($validated['type']),
            'status' => DataRequestStatus::Unverified,
            'requester_name' => trim($validated['name']),
            'requester_email' => mb_strtolower(trim($validated['email'])),
            'message' => filled($validated['message']) ? $validated['message'] : null,
            'verification_token_hash' => hash('sha256', $token),
        ]);

        Mail::to($validated['email'])->queue(new DataRequestVerificationMail(
            requesterName: trim($validated['name']),
            clinicName: $this->team->name,
            requestLabel: DataRequestType::from($validated['type'])->label(),
            verificationUrl: route('privacy.request.verify', ['token' => $token]),
        ));

        $this->reset('name', 'email', 'type', 'message');
        $this->submitted = true;
    }
}; ?>

<div class="animate-fade-up">
    <a href="{{ route('booking.show', ['tenant' => $team->slug]) }}" class="text-sm font-medium text-brand-700 underline dark:text-brand-300">{{ __('Back to :clinic', ['clinic' => $team->name]) }}</a>

    <section class="mt-4 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:heading size="xl" level="1" class="font-display !text-3xl !font-semibold">{{ __('Privacy and your data') }}</flux:heading>

        @if ($submitted)
            <div class="mt-6 rounded-xl bg-champagne/60 p-5 dark:bg-zinc-800" data-test="data-request-submitted">
                <flux:heading size="lg" level="2">{{ __('Check your email') }}</flux:heading>
                <flux:text class="mt-2">{{ __('If the details are right, you will receive an email to confirm your request. After the confirmation, :clinic has up to :days days to answer.', ['clinic' => $team->name, 'days' => config('belivya.privacy.response_days')]) }}</flux:text>
            </div>
        @else
            <flux:text class="mt-2">{{ __('Under the LGPD you can ask :clinic for a copy of your data, to correct it or to delete it. We confirm your email first, so only you can make this request.', ['clinic' => $team->name]) }}</flux:text>

            <form wire:submit="submit" class="mt-6 space-y-4" data-test="data-request-form">
                <flux:input wire:model="name" :label="__('Full name')" required autocomplete="name" />
                <flux:input wire:model="email" type="email" :label="__('Email used with the clinic')" required autocomplete="email" />
                <flux:radio.group wire:model="type" :label="__('What would you like?')">
                    @foreach (DataRequestType::cases() as $case)
                        <flux:radio value="{{ $case->value }}" :label="$case->label()" />
                    @endforeach
                </flux:radio.group>
                <flux:textarea wire:model="message" :label="__('Details (optional)')" rows="3" />

                <div class="sr-only" aria-hidden="true">
                    <label for="data-request-website">{{ __('Website') }}</label>
                    <input id="data-request-website" type="text" wire:model="website" tabindex="-1" autocomplete="off" />
                </div>

                <flux:button type="submit" variant="primary" class="w-full !rounded-full !py-3" data-test="data-request-submit">{{ __('Send request') }}</flux:button>
            </form>

            <flux:text size="sm" class="mt-4">
                {{ __('Read the') }} <a href="{{ route('privacy') }}" class="font-medium underline">{{ __('Privacy Policy') }}</a>.
            </flux:text>
        @endif
    </section>
</div>
