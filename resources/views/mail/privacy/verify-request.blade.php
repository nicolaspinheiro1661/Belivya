<x-mail::message>
# {{ __('Confirm your data request') }}

{{ __('Hello :name,', ['name' => $requesterName]) }}

{{ __('We received a request ":type" for your data at :clinic. To protect your privacy, confirm that this email address is yours:', ['type' => $requestLabel, 'clinic' => $clinicName]) }}

<x-mail::button :url="$verificationUrl">
{{ __('Confirm my request') }}
</x-mail::button>

{{ __('If you did not make this request, ignore this email. Nothing will happen.') }}

{{ __('Thanks,') }}<br>
{{ config('app.name') }}
</x-mail::message>
