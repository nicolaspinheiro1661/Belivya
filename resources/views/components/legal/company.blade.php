{{-- Company identification for legal pages: values come from config
     (LEGAL_* environment variables). Missing values are shown as pending so
     production never displays invented data. --}}
@php
    $legal = config('belivya.legal');
    $pending = '<em class="text-red-700 dark:text-red-400">'.e(__('[to be filled in before launch]')).'</em>';
    $show = fn (?string $value): string => filled($value) ? e($value) : $pending;
@endphp
<dl class="mt-3 space-y-1 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-800 dark:bg-zinc-900">
    <div><dt class="inline font-medium">Razão social:</dt> <dd class="inline">{!! $show($legal['company_name']) !!}</dd></div>
    <div><dt class="inline font-medium">CNPJ:</dt> <dd class="inline">{!! $show($legal['cnpj']) !!}</dd></div>
    <div><dt class="inline font-medium">Endereço:</dt> <dd class="inline">{!! $show($legal['address']) !!}</dd></div>
    <div><dt class="inline font-medium">Encarregado(a) de dados (DPO):</dt> <dd class="inline">{!! $show($legal['dpo_name']) !!}</dd></div>
    <div><dt class="inline font-medium">Contato de privacidade:</dt> <dd class="inline">{!! $show($legal['privacy_email']) !!}</dd></div>
</dl>
