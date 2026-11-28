<x-layouts.public title="Terms of Use">
    <div class="mx-auto w-full max-w-3xl px-4 py-16 sm:px-6">
        <h1 class="font-display text-4xl font-semibold text-zinc-900 dark:text-white">Termos de Uso</h1>
        <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">Versão {{ config('belivya.legal.terms_version') }}</p>

        <div class="mt-8 max-w-prose space-y-8 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
            <section aria-labelledby="t-partes">
                <h2 id="t-partes" class="text-lg font-semibold text-zinc-900 dark:text-white">1. Partes e aceite</h2>
                <p class="mt-2">Estes termos regem o uso da Belivya, serviço oferecido por:</p>
                <x-legal.company />
                <p class="mt-2">Ao criar uma conta, você declara ter lido e aceito estes Termos e a
                    <a href="{{ route('privacy') }}" class="font-medium underline">Política de Privacidade</a>, e que tem
                    poderes para contratar em nome da clínica.</p>
            </section>

            <section aria-labelledby="t-servico">
                <h2 id="t-servico" class="text-lg font-semibold text-zinc-900 dark:text-white">2. O serviço</h2>
                <p class="mt-2">A Belivya oferece agenda, cadastro de clientes, profissionais e procedimentos, financeiro,
                    página pública de agendamento e integrações opcionais (como WhatsApp Business), conforme o plano
                    contratado. Integrações de terceiros dependem das regras e da disponibilidade desses fornecedores.</p>
            </section>

            <section aria-labelledby="t-planos">
                <h2 id="t-planos" class="text-lg font-semibold text-zinc-900 dark:text-white">3. Planos, teste e pagamento</h2>
                <ul class="mt-2 list-disc space-y-2 ps-5">
                    <li>Novas clínicas têm um período de teste gratuito; ao final, é preciso assinar um plano para continuar.</li>
                    <li>A assinatura é mensal, cobrada de forma recorrente pelo Mercado Pago. O acesso é liberado somente após
                        a confirmação do pagamento pelo Mercado Pago.</li>
                    <li>Se um pagamento não for aprovado, a clínica entra em período de tolerância. Persistindo a falta de
                        pagamento, o acesso à gestão e o agendamento online são suspensos até a regularização; os dados são
                        preservados.</li>
                    <li>Os valores e limites de cada plano estão na página de <a href="{{ route('pricing') }}" class="font-medium underline">planos</a>.</li>
                </ul>
            </section>

            <section aria-labelledby="t-cancelamento">
                <h2 id="t-cancelamento" class="text-lg font-semibold text-zinc-900 dark:text-white">4. Cancelamento</h2>
                <p class="mt-2">A clínica pode cancelar a assinatura a qualquer momento em Assinatura, sem multa. O acesso
                    continua até o fim do período já pago. Após o encerramento da conta, os dados são excluídos ou
                    anonimizados conforme a Política de Privacidade.</p>
            </section>

            <section aria-labelledby="t-responsabilidades">
                <h2 id="t-responsabilidades" class="text-lg font-semibold text-zinc-900 dark:text-white">5. Responsabilidades da clínica</h2>
                <ul class="mt-2 list-disc space-y-2 ps-5">
                    <li>A clínica é a controladora dos dados de suas clientes e responde pela base legal do tratamento,
                        incluindo dados de saúde registrados nas observações.</li>
                    <li>Manter a confidencialidade das senhas e conceder acesso apenas a pessoas autorizadas.</li>
                    <li>Responder às solicitações de titulares encaminhadas pela Belivya no prazo legal.</li>
                    <li>Não usar o serviço para envio de mensagens não solicitadas, conteúdo ilícito ou violação de direitos de terceiros.</li>
                </ul>
            </section>

            <section aria-labelledby="t-operador">
                <h2 id="t-operador" class="text-lg font-semibold text-zinc-900 dark:text-white">6. Tratamento de dados pela Belivya</h2>
                <p class="mt-2">Como operadora, a Belivya trata os dados das clientes apenas conforme as instruções da clínica
                    e para prestar o serviço, adota medidas de segurança, mantém o isolamento entre clínicas, apoia o
                    atendimento aos direitos dos titulares e comunica incidentes de segurança relevantes.</p>
            </section>

            <section aria-labelledby="t-disponibilidade">
                <h2 id="t-disponibilidade" class="text-lg font-semibold text-zinc-900 dark:text-white">7. Disponibilidade e limitação de responsabilidade</h2>
                <p class="mt-2">Empregamos esforços razoáveis para manter o serviço disponível e com backups. Podem ocorrer
                    interrupções para manutenção ou por falhas de terceiros. Na extensão permitida pela lei, a
                    responsabilidade da Belivya limita-se ao valor pago nos últimos 12 meses.</p>
            </section>

            <section aria-labelledby="t-foro">
                <h2 id="t-foro" class="text-lg font-semibold text-zinc-900 dark:text-white">8. Lei e foro</h2>
                <p class="mt-2">Aplica-se a lei brasileira. Fica eleito o foro da comarca de
                    @if (filled(config('belivya.legal.jurisdiction_city')))
                        {{ config('belivya.legal.jurisdiction_city') }}.
                    @else
                        <em class="text-red-700 dark:text-red-400">{{ __('[to be filled in before launch]') }}</em>.
                    @endif
                </p>
            </section>
        </div>
    </div>
</x-layouts.public>
