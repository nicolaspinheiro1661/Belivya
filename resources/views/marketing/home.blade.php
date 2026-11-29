@php
    $sales = config('belivya.sales');
    $salesWhatsApp = \App\Support\PhoneNumber::whatsAppLink($sales['whatsapp'] ?? null, 'Olá! Quero conhecer a Belivya para a minha clínica.');
    $plans = \App\Models\Subscription::plansForSale();
    $money = fn (int $minor): string => \App\Models\FinancialTransaction::money($minor, 'BRL');
    $shots = [
        'dashboard' => file_exists(public_path('images/produto/painel.png')),
        'agenda' => file_exists(public_path('images/produto/agenda.png')),
        'pagina' => file_exists(public_path('images/produto/pagina-celular.png')),
        'financeiro' => file_exists(public_path('images/produto/financeiro.png')),
    ];
@endphp
<x-layouts.public>
    {{-- Hero --}}
    <section class="relative overflow-hidden bg-gradient-to-b from-white via-zinc-50 to-champagne/50 dark:from-zinc-950 dark:via-zinc-950 dark:to-zinc-900">
        <div class="pointer-events-none absolute -right-32 -top-32 size-[28rem] rounded-full bg-brand-100/70 blur-3xl dark:bg-brand-950/60" aria-hidden="true"></div>

        <div class="relative mx-auto grid w-full max-w-6xl items-center gap-14 px-4 py-20 sm:px-6 lg:grid-cols-2 lg:py-28">
            <div class="max-w-xl animate-fade-up">
                <p class="mb-6 inline-flex items-center gap-2 text-xs font-medium uppercase tracking-[0.2em] text-brand-700 dark:text-brand-300">
                    <span class="h-px w-8 bg-brand-400" aria-hidden="true"></span>
                    Gestão para clínicas de estética
                </p>
                <h1 class="font-display text-5xl font-semibold leading-[1.05] text-zinc-900 sm:text-6xl dark:text-white">
                    Sua clínica. Sua gestão. <span class="italic text-brand-700 dark:text-brand-300">Sua evolução.</span>
                </h1>
                <p class="mt-6 max-w-prose text-lg leading-relaxed text-zinc-600 dark:text-zinc-300">
                    Agenda online, clientes, profissionais, financeiro e lembretes automáticos em um só lugar,
                    com uma página de agendamento elegante com a cara da sua clínica.
                </p>
                <div class="mt-10 flex flex-wrap items-center gap-3">
                    <a href="{{ route('demo-request') }}" class="rounded-full bg-brand-700 px-6 py-3 text-sm font-semibold text-white shadow-sm shadow-brand-900/10 hover:bg-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600" data-test="cta-demo">
                        Solicitar demonstração
                    </a>
                    @if ($salesWhatsApp)
                        <a href="{{ $salesWhatsApp }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-full border border-zinc-300 bg-white/70 px-6 py-3 text-sm font-semibold text-zinc-800 hover:border-brand-400 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100" data-test="cta-whatsapp">
                            <flux:icon.chat-bubble-oval-left-ellipsis class="size-5" />
                            Falar no WhatsApp
                        </a>
                    @endif
                </div>
                @if (filled($sales['demo_url'] ?? null))
                    <a href="{{ $sales['demo_url'] }}" target="_blank" rel="noopener" class="mt-5 inline-block text-sm font-medium text-brand-700 underline dark:text-brand-300">Ver a página de agendamento da clínica de demonstração</a>
                @endif
            </div>

            <div class="relative animate-fade-in">
                @if ($shots['dashboard'])
                    <figure class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-2xl shadow-brand-900/10 dark:border-zinc-800">
                        <img src="{{ asset('images/produto/painel.png') }}" alt="Painel da Belivya com agendamentos, faturamento e gráficos" width="1280" height="800" class="w-full" fetchpriority="high">
                    </figure>
                    <p class="mt-3 text-center text-xs text-zinc-500 dark:text-zinc-400">Tela real da Belivya com dados fictícios da clínica de demonstração.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- Benefits --}}
    <section aria-labelledby="beneficios" class="border-t border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6">
            <h2 id="beneficios" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white" data-reveal>Menos tempo no WhatsApp. Mais tempo atendendo.</h2>
            <div class="mt-12 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['calendar-days', 'Agenda que se preenche sozinha', 'Suas clientes escolhem procedimento, profissional e horário pelo celular, a qualquer hora, sem troca de mensagens.'],
                    ['bell-alert', 'Menos faltas', 'Confirmações e lembretes automáticos por e-mail e, se quiser, pelo WhatsApp oficial.'],
                    ['banknotes', 'Financeiro claro', 'Receitas, despesas, ticket médio e faturamento do mês sem planilhas.'],
                    ['sparkles', 'Imagem profissional', 'Uma página de agendamento elegante, com sua logo, fotos, equipe e preços.'],
                ] as [$icon, $title, $text])
                    <div class="space-y-3" data-reveal>
                        <span class="flex size-11 items-center justify-center rounded-full bg-champagne dark:bg-brand-950">
                            <flux:icon :name="$icon" class="size-5 text-brand-700 dark:text-brand-300" />
                        </span>
                        <h3 class="font-medium text-zinc-900 dark:text-white">{{ $title }}</h3>
                        <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Features --}}
    <section aria-labelledby="funcionalidades" class="border-t border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6">
            <h2 id="funcionalidades" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white" data-reveal>Tudo o que a sua clínica precisa</h2>
            <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['Agenda online', 'Página pública com agendamento em poucos toques, horários ocupados nunca oferecidos.'],
                    ['Calendário', 'Visões por dia, semana e mês, por profissional, com confirmação e remarcação.'],
                    ['Clientes', 'Cadastro, histórico de atendimentos e pagamentos, observações protegidas.'],
                    ['Profissionais', 'Fotos, especialidades, procedimentos e horários de cada uma.'],
                    ['Financeiro', 'Receitas, despesas, indicadores, gráficos e exportação para Excel.'],
                    ['WhatsApp oficial', 'Confirmação, lembrete e cancelamento pela API oficial do WhatsApp Business.'],
                    ['Sua página no Google', 'Endereço próprio, descrição, fotos e otimização para buscas.'],
                    ['LGPD e segurança', 'Dados isolados por clínica, criptografia e atendimento a pedidos de titulares.'],
                ] as [$title, $text])
                    <li class="lift rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-950" data-reveal>
                        <p class="font-display text-xl font-semibold text-zinc-900 dark:text-white">{{ $title }}</p>
                        <p class="mt-2 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- Visual demonstration --}}
    @if ($shots['agenda'] || $shots['pagina'] || $shots['financeiro'])
        <section aria-labelledby="demonstracao" class="border-t border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6">
                <h2 id="demonstracao" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white" data-reveal>Veja a Belivya por dentro</h2>
                <p class="mt-2 text-zinc-600 dark:text-zinc-400" data-reveal>Telas reais do sistema, com dados fictícios da Clínica Bella, nossa clínica de demonstração.</p>
                <div class="mt-10 grid items-start gap-6 lg:grid-cols-3">
                    @foreach ([
                        ['agenda', 'images/produto/agenda.png', 'Agenda semanal por profissional', 'lg:col-span-2'],
                        ['pagina', 'images/produto/pagina-celular.png', 'Página de agendamento no celular', ''],
                        ['financeiro', 'images/produto/financeiro.png', 'Financeiro com indicadores e gráfico', 'lg:col-span-3'],
                    ] as [$key, $path, $caption, $span])
                        @if ($shots[$key])
                            <figure class="{{ $span }}" data-reveal>
                                <img src="{{ asset($path) }}" alt="{{ $caption }} (dados fictícios)" loading="lazy" decoding="async" class="w-full rounded-2xl border border-zinc-200 shadow-xl shadow-brand-900/5 dark:border-zinc-800">
                                <figcaption class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">{{ $caption }}</figcaption>
                            </figure>
                        @endif
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- How it works --}}
    <section aria-labelledby="como-funciona" class="border-t border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6">
            <h2 id="como-funciona" class="font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white" data-reveal>Do primeiro contato à agenda no ar</h2>
            <ol class="mt-10 grid gap-6 md:grid-cols-3">
                @foreach ([
                    ['Demonstração', 'Mostramos a Belivya funcionando, com os procedimentos da sua clínica, em cerca de 30 minutos.'],
                    ['Implantação', 'Configuramos juntos serviços, profissionais, horários, identidade visual e sua página.'],
                    ['Clínica no ar', 'Você divulga o link de agendamento e acompanha agenda, clientes e financeiro.'],
                ] as $index => [$title, $text])
                    <li class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-800 dark:bg-zinc-950" data-reveal>
                        <span class="font-display text-4xl font-semibold text-brand-700 dark:text-brand-300">{{ $index + 1 }}</span>
                        <p class="mt-2 font-medium text-zinc-900 dark:text-white">{{ $title }}</p>
                        <p class="mt-1 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Pricing --}}
    <section id="planos" aria-labelledby="planos-titulo" class="border-t border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
        <div class="mx-auto w-full max-w-6xl px-4 py-20 sm:px-6">
            <h2 id="planos-titulo" class="text-center font-display text-3xl font-semibold text-zinc-900 sm:text-4xl dark:text-white" data-reveal>Preço simples e transparente</h2>
            <div class="mx-auto mt-10 grid max-w-md gap-6" data-test="home-pricing">
                @foreach ($plans as $plan)
                    <div class="rounded-2xl border border-brand-600 bg-white p-8 shadow-xl shadow-brand-900/10 ring-1 ring-brand-600 dark:bg-zinc-900" data-reveal>
                        <p class="font-display text-2xl font-semibold text-zinc-900 dark:text-white">{{ $plan['name'] }}</p>
                        <p class="mt-3"><span class="text-5xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $money($plan['price_minor']) }}</span><span class="text-zinc-500">/mês</span></p>
                        @if ($plan['setup_fee_minor'] > 0)
                            <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">+ implantação única de <strong>{{ $money($plan['setup_fee_minor']) }}</strong>, com a configuração da sua clínica feita junto com você.</p>
                        @endif
                        <ul class="mt-6 space-y-2 text-sm text-zinc-700 dark:text-zinc-300">
                            @foreach (['Agenda e página de agendamento', 'Clientes, profissionais e procedimentos', 'Financeiro e relatórios', 'Lembretes por e-mail e WhatsApp oficial', 'Profissionais ilimitadas', 'Sem fidelidade: cancele quando quiser'] as $item)
                                <li class="flex gap-2"><flux:icon.check class="mt-0.5 size-4 shrink-0 text-brand-700 dark:text-brand-300" />{{ $item }}</li>
                            @endforeach
                        </ul>
                        <a href="{{ route('demo-request') }}" class="mt-8 block rounded-full bg-brand-700 px-5 py-3 text-center text-sm font-semibold text-white hover:bg-brand-800">Solicitar demonstração</a>
                    </div>
                @endforeach
            </div>
            <p class="mt-6 text-center text-xs text-zinc-500 dark:text-zinc-400">Mensagens de WhatsApp são cobradas pela Meta diretamente na conta da clínica.</p>
        </div>
    </section>

    {{-- FAQ --}}
    <section aria-labelledby="faq" class="border-t border-zinc-200 bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto w-full max-w-3xl px-4 py-20 sm:px-6">
            <h2 id="faq" class="font-display text-3xl font-semibold text-zinc-900 dark:text-white">Perguntas frequentes</h2>
            <div class="mt-8 divide-y divide-zinc-200 dark:divide-zinc-800">
                @foreach ([
                    ['O que está incluído na implantação?', 'Configuramos com você os dados da clínica, logotipo, endereço, horários, profissionais, procedimentos com preços, a identidade visual e a página de agendamento. Você recebe tudo pronto para divulgar.'],
                    ['Preciso instalar alguma coisa?', 'Não. A Belivya funciona no navegador do computador, tablet ou celular.'],
                    ['Tem fidelidade ou multa?', 'Não. A mensalidade é cobrada todo mês pelo Mercado Pago e você pode cancelar quando quiser, mantendo o acesso até o fim do período pago.'],
                    ['Como funciona o WhatsApp?', 'A integração usa a API oficial do WhatsApp Business. As mensagens só vão para clientes que aceitaram recebê-las, e a Meta cobra o envio diretamente na conta da clínica.'],
                    ['Meus dados ficam seguros?', 'Cada clínica tem seus dados isolados. Usamos conexão segura, criptografia de informações sensíveis e seguimos a LGPD, com ferramentas para atender pedidos das suas clientes.'],
                    ['Posso migrar meus clientes de outro sistema?', 'Sim. Na implantação, cadastramos suas clientes a partir de uma planilha.'],
                ] as [$question, $answer])
                    <details class="group py-4">
                        <summary class="flex cursor-pointer items-center justify-between gap-4 font-medium text-zinc-900 dark:text-white">
                            {{ $question }}
                            <flux:icon.chevron-down class="size-4 shrink-0 transition group-open:rotate-180 motion-reduce:transition-none" />
                        </summary>
                        <p class="mt-3 text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Closing call to action --}}
    <section aria-labelledby="cta-final" class="border-t border-zinc-200 bg-champagne/60 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto flex w-full max-w-6xl flex-col items-start justify-between gap-8 px-4 py-16 sm:px-6 lg:flex-row lg:items-center">
            <div class="max-w-prose">
                <h2 id="cta-final" class="font-display text-3xl font-semibold text-zinc-900 dark:text-white">Vamos colocar sua agenda no ar?</h2>
                <p class="mt-3 text-zinc-600 dark:text-zinc-400">Agende uma demonstração e veja a Belivya com os procedimentos da sua clínica.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('demo-request') }}" class="rounded-full bg-brand-700 px-6 py-3 text-sm font-semibold text-white hover:bg-brand-800">Solicitar demonstração</a>
                @if ($salesWhatsApp)
                    <a href="{{ $salesWhatsApp }}" target="_blank" rel="noopener" class="rounded-full border border-zinc-300 bg-white px-6 py-3 text-sm font-semibold text-zinc-800 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">Falar no WhatsApp</a>
                @endif
            </div>
        </div>
    </section>

    {{-- Floating WhatsApp (only when the sales number is configured) --}}
    @if ($salesWhatsApp)
        <a href="{{ $salesWhatsApp }}" target="_blank" rel="noopener" class="fixed bottom-5 right-5 z-30 flex size-14 items-center justify-center rounded-full bg-brand-700 text-white shadow-xl shadow-brand-900/30 hover:bg-brand-800 focus:outline-2 focus:outline-offset-2 focus:outline-brand-600" aria-label="Falar com a Belivya no WhatsApp" data-test="floating-whatsapp">
            <flux:icon.chat-bubble-oval-left-ellipsis class="size-7" />
        </a>
    @endif
</x-layouts.public>
