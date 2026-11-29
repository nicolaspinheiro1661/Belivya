<x-mail::message>
# Novo pedido de demonstração

**Clínica:** {{ $clinicName }}<br>
**Responsável:** {{ $leadName }}<br>
**E-mail:** {{ $email }}<br>
**Telefone/WhatsApp:** {{ $phone }}<br>
@if ($city)
**Cidade:** {{ $city }}<br>
@endif
@if ($professionals)
**Profissionais:** {{ $professionals }}<br>
@endif

@if ($leadMessage)
<x-mail::panel>
{{ $leadMessage }}
</x-mail::panel>
@endif

<x-mail::button :url="$adminUrl">
Abrir no painel
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
