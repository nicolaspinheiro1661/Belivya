<x-layouts.public>
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-gradient-to-b from-white via-zinc-50 to-champagne/50 dark:from-zinc-950 dark:via-zinc-950 dark:to-zinc-900">
        <div class="pointer-events-none absolute -right-32 -top-32 size-[28rem] rounded-full bg-brand-100/70 blur-3xl dark:bg-brand-950/60" aria-hidden="true"></div>

        <div class="relative mx-auto grid w-full max-w-6xl items-center gap-14 px-4 py-20 sm:px-6 lg:grid-cols-2 lg:py-28">
            <div class="max-w-xl">
                <p class="mb-6 inline-flex items-center gap-2 text-xs font-medium uppercase tracking-[0.2em] text-brand-700 dark:text-brand-300">
                    <span class="h-px w-8 bg-brand-400" aria-hidden="true"></span>
                    Gestão para clínicas de estética
                </p>
                <h1 class="font-display text-5xl font-semibold leading-[1.05] text-zinc-900 sm:text-6xl dark:text-white">
                    Sua clínica. Sua gestão. <span class="italic text-brand-700 dark:text-brand-300">Sua evolução.</span>
                </h1>
                <p class="mt-6 max-w-prose text-lg leading-relaxed text-zinc-600 dark:text-zinc-300">
                    {{ config('app.name') }} reúne agenda online, equipe, serviços e confirmações
                    automáticas em um só lugar, para você cuidar das suas clientes enquanto a
                    rotina se organiza sozinha.
                </p>
                <div class="mt-10 flex flex-wrap items-center gap-4">
                    <a href="{{ route('register') }}" class="rounded-full bg-brand-700 px-6 py-3 text-sm font-medium text-white shadow-sm shadow-brand-900/10 hover:bg-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600">
                        Começar agora
                    </a>
                    <a href="{{ url('/demo-clinic') }}" class="rounded-full border border-zinc-300 bg-white/70 px-6 py-3 text-sm font-medium text-zinc-800 hover:border-brand-400 hover:text-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:text-brand-200">
                        Ver página de agendamento
                    </a>
                </div>
            </div>

            {{-- Booking calendar mock, pure CSS --}}
            <div class="relative" aria-hidden="true">
                <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-xl shadow-brand-900/5 dark:border-zinc-800 dark:bg-zinc-900 dark:shadow-none">
                    <div class="flex items-center justify-between border-b border-zinc-100 pb-5 dark:border-zinc-800">
                        <div>
                            <p class="font-display text-xl font-semibold text-zinc-900 dark:text-white">Clínica Aurora</p>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">Limpeza de pele, 60 min</p>
                        </div>
                        <span class="rounded-full bg-champagne px-3 py-1 text-xs font-medium text-brand-800 dark:bg-brand-950 dark:text-brand-200">Etapa 3 de 5</span>
                    </div>
                    <div class="grid grid-cols-7 gap-1.5 py-5 text-center text-xs text-zinc-500 dark:text-zinc-400">
                        <span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span><span>Dom</span>
                        @foreach ([3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16] as $day)
                            <span @class([
                                'rounded-full py-1.5',
                                'bg-brand-700 font-semibold text-white' => $day === 11,
                                'text-zinc-700 dark:text-zinc-300' => in_array($day, [4, 5, 6, 12, 13]),
                                'text-zinc-500 line-through dark:text-zinc-500' => ! in_array($day, [4, 5, 6, 11, 12, 13]),
                            ])>{{ $day }}</span>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-3 gap-2 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                        @foreach (['09:00', '10:00', '11:00', '14:00', '15:00', '16:00'] as $slot)
                            <span @class([
                                'rounded-full border px-2 py-1.5 text-center text-xs font-medium',
                                'border-brand-700 bg-brand-700 text-white' => $slot === '11:00',
                                'border-zinc-200 text-zinc-700 dark:border-zinc-700 dark:text-zinc-300' => $slot !== '11:00',
                            ])>{{ $slot }}</span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- Features --}}
    <section aria-labelledby="features-heading" class="border-t border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6">
            <h2 id="features-heading" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white">
                Tudo o que sua clínica precisa para agendar com elegância
            </h2>
            <div class="mt-12 grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
                <div class="space-y-3">
                    <span class="flex size-11 items-center justify-center rounded-full bg-champagne dark:bg-brand-950">
                        <flux:icon.calendar-days class="size-5 text-brand-700 dark:text-brand-300" />
                    </span>
                    <h3 class="font-medium text-zinc-900 dark:text-white">Agendamento online</h3>
                    <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">Um link para suas clientes escolherem o procedimento, a profissional e o horário, sem precisar criar conta.</p>
                </div>
                <div class="space-y-3">
                    <span class="flex size-11 items-center justify-center rounded-full bg-champagne dark:bg-brand-950">
                        <flux:icon.clock class="size-5 text-brand-700 dark:text-brand-300" />
                    </span>
                    <h3 class="font-medium text-zinc-900 dark:text-white">Agenda sempre real</h3>
                    <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">Horários de trabalho, folgas, intervalos e antecedência mínima. Dois agendamentos no mesmo horário são impossíveis.</p>
                </div>
                <div class="space-y-3">
                    <span class="flex size-11 items-center justify-center rounded-full bg-champagne dark:bg-brand-950">
                        <flux:icon.envelope class="size-5 text-brand-700 dark:text-brand-300" />
                    </span>
                    <h3 class="font-medium text-zinc-900 dark:text-white">Confirmações automáticas</h3>
                    <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">Confirmação, lembrete e cancelamento por e-mail, com um link para a cliente remarcar ou cancelar sozinha.</p>
                </div>
                <div class="space-y-3">
                    <span class="flex size-11 items-center justify-center rounded-full bg-champagne dark:bg-brand-950">
                        <flux:icon.users class="size-5 text-brand-700 dark:text-brand-300" />
                    </span>
                    <h3 class="font-medium text-zinc-900 dark:text-white">Equipe e permissões</h3>
                    <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">Proprietária, administradoras e profissionais, cada uma com o acesso certo. Várias unidades em uma só conta.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- Closing call to action --}}
    <section aria-labelledby="cta-heading" class="border-t border-zinc-200 bg-champagne/60 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto flex w-full max-w-6xl flex-col items-start justify-between gap-8 px-4 py-16 sm:px-6 lg:flex-row lg:items-center">
            <div class="max-w-prose">
                <h2 id="cta-heading" class="font-display text-3xl font-semibold text-zinc-900 dark:text-white">Comece a organizar sua clínica hoje</h2>
                <p class="mt-3 text-zinc-600 dark:text-zinc-400">
                    Cadastre seus serviços e sua equipe em minutos e compartilhe sua página de agendamento.
                </p>
            </div>
            <a href="{{ route('register') }}" class="rounded-full bg-brand-700 px-6 py-3 text-sm font-medium text-white hover:bg-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600">
                Criar minha conta
            </a>
        </div>
    </section>
</x-layouts.public>
