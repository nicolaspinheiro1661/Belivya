<x-layouts.public title="Privacy policy">
    <div class="mx-auto w-full max-w-3xl px-4 py-16 sm:px-6">
        <h1 class="font-display text-4xl font-semibold text-zinc-900 dark:text-white">Política de Privacidade</h1>
        <p class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">Versão {{ config('belivya.legal.privacy_version') }} &middot; Privacy policy</p>

        <div class="mt-8 max-w-prose space-y-8 text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
            <section aria-labelledby="p-quem">
                <h2 id="p-quem" class="text-lg font-semibold text-zinc-900 dark:text-white">1. Quem somos</h2>
                <p class="mt-2">
                    A Belivya é um sistema de gestão e agendamento online para clínicas de estética. Esta política
                    explica como tratamos dados pessoais conforme a Lei Geral de Proteção de Dados (Lei 13.709/2018, LGPD).
                </p>
                <x-legal.company />
            </section>

            <section aria-labelledby="p-papeis">
                <h2 id="p-papeis" class="text-lg font-semibold text-zinc-900 dark:text-white">2. Controladora e operadora</h2>
                <ul class="mt-2 list-disc space-y-2 ps-5">
                    <li><strong>Dados das clientes das clínicas</strong> (nome, contato, agendamentos, pagamentos e observações):
                        cada <strong>clínica é a controladora</strong> e decide como usa esses dados. A Belivya atua como
                        <strong>operadora</strong>, tratando-os apenas para prestar o serviço contratado pela clínica.</li>
                    <li><strong>Dados das contas da Belivya</strong> (proprietárias e equipes das clínicas) e de cobrança
                        da assinatura: a <strong>Belivya é a controladora</strong>.</li>
                </ul>
            </section>

            <section aria-labelledby="p-dados">
                <h2 id="p-dados" class="text-lg font-semibold text-zinc-900 dark:text-white">3. Quais dados tratamos</h2>
                <ul class="mt-2 list-disc space-y-2 ps-5">
                    <li><strong>Contas:</strong> nome, e-mail, senha (guardada apenas como hash), configurações de segurança
                        (2FA, passkeys) e registro do aceite destes termos.</li>
                    <li><strong>Clientes das clínicas:</strong> nome, e-mail, telefone (opcional), agendamentos, observações
                        e pagamentos registrados pela clínica, e o consentimento para receber mensagens de WhatsApp.</li>
                    <li><strong>Cobrança:</strong> plano, status da assinatura e identificadores de pagamento do Mercado Pago.
                        Não armazenamos números de cartão: o pagamento é feito no ambiente do Mercado Pago.</li>
                    <li><strong>Dados técnicos:</strong> registros de acesso necessários à segurança (endereço IP, data e hora),
                        mantidos pelo prazo exigido pelo Marco Civil da Internet (6 meses).</li>
                </ul>
                <p class="mt-2">Coletamos apenas o necessário (minimização): o agendamento online pede somente nome, e-mail,
                    telefone opcional e observações opcionais.</p>
            </section>

            <section aria-labelledby="p-finalidades">
                <h2 id="p-finalidades" class="text-lg font-semibold text-zinc-900 dark:text-white">4. Finalidades e bases legais</h2>
                <ul class="mt-2 list-disc space-y-2 ps-5">
                    <li>Prestar o serviço de agenda, cadastro, financeiro e página pública: <em>execução de contrato</em> (art. 7º, V).</li>
                    <li>Confirmações, lembretes e avisos por e-mail sobre um agendamento: <em>execução de contrato</em>.</li>
                    <li>Mensagens automáticas por WhatsApp: <em>consentimento</em> (art. 7º, I), que pode ser revogado a qualquer momento.</li>
                    <li>Cobrança da assinatura e obrigações fiscais: <em>execução de contrato</em> e <em>cumprimento de obrigação legal</em> (art. 7º, II).</li>
                    <li>Segurança, prevenção a fraudes e registros de acesso: <em>legítimo interesse</em> e <em>obrigação legal</em>.</li>
                </ul>
                <p class="mt-2">Observações sobre clientes podem conter informações de saúde (dado sensível). Elas são
                    criptografadas e acessíveis apenas à equipe autorizada da clínica, que é responsável por obter a base
                    legal adequada (art. 11).</p>
            </section>

            <section aria-labelledby="p-compartilhamento">
                <h2 id="p-compartilhamento" class="text-lg font-semibold text-zinc-900 dark:text-white">5. Compartilhamento</h2>
                <p class="mt-2">Não vendemos dados nem os usamos para publicidade. Compartilhamos apenas com fornecedores
                    (suboperadores) necessários ao serviço:</p>
                <ul class="mt-2 list-disc space-y-1 ps-5">
                    <li>Hospedagem da aplicação (Vercel) e banco de dados e arquivos (Supabase);</li>
                    <li>Pagamentos da assinatura (Mercado Pago);</li>
                    <li>Envio de e-mails transacionais (provedor de e-mail configurado);</li>
                    <li>Mensagens de WhatsApp, quando a clínica ativa e a cliente consente (Meta / WhatsApp Business Platform).</li>
                </ul>
                <p class="mt-2">Alguns desses fornecedores podem processar dados fora do Brasil, com garantias contratuais
                    compatíveis com a LGPD (art. 33).</p>
            </section>

            <section aria-labelledby="p-isolamento">
                <h2 id="p-isolamento" class="text-lg font-semibold text-zinc-900 dark:text-white">6. Segurança e isolamento</h2>
                <p class="mt-2">Cada clínica é isolada das demais: membros de uma clínica nunca acessam dados de outra.
                    Usamos conexão HTTPS, senhas com hash, autenticação em dois fatores opcional, criptografia de campos
                    sensíveis, controle de acesso por papel e registros de auditoria das mensagens enviadas.</p>
            </section>

            <section aria-labelledby="p-retencao">
                <h2 id="p-retencao" class="text-lg font-semibold text-zinc-900 dark:text-white">7. Por quanto tempo guardamos</h2>
                <p class="mt-2">Enquanto a conta da clínica estiver ativa. Após o encerramento, os dados são excluídos ou
                    anonimizados, exceto o que a lei obriga a manter (por exemplo, registros fiscais de pagamentos).
                    Solicitações de dados não confirmadas por e-mail são apagadas em {{ config('belivya.privacy.unverified_request_days') }} dias.</p>
            </section>

            <section aria-labelledby="p-direitos">
                <h2 id="p-direitos" class="text-lg font-semibold text-zinc-900 dark:text-white">8. Seus direitos</h2>
                <p class="mt-2">Você pode pedir confirmação e acesso aos dados, correção, anonimização ou exclusão, portabilidade,
                    informação sobre compartilhamento e revogação de consentimento (art. 18).</p>
                <ul class="mt-2 list-disc space-y-2 ps-5">
                    <li><strong>Cliente de uma clínica:</strong> use o link "Privacidade e seus dados" na página de agendamento
                        da clínica. Confirmamos seu e-mail e encaminhamos o pedido à clínica, que tem até
                        {{ config('belivya.privacy.response_days') }} dias para responder.</li>
                    <li><strong>Conta da Belivya:</strong> você pode excluir sua conta em Configurações &gt; Perfil, ou escrever
                        para o contato de privacidade acima.</li>
                </ul>
            </section>

            <section aria-labelledby="p-cookies">
                <h2 id="p-cookies" class="text-lg font-semibold text-zinc-900 dark:text-white">9. Cookies</h2>
                <p class="mt-2">Usamos apenas cookies essenciais: sessão de login e proteção contra falsificação de
                    requisições (CSRF). Não usamos cookies de publicidade nem de rastreamento.</p>
            </section>

            <section aria-labelledby="p-alteracoes">
                <h2 id="p-alteracoes" class="text-lg font-semibold text-zinc-900 dark:text-white">10. Alterações</h2>
                <p class="mt-2">Avisaremos as contas sobre mudanças relevantes. A versão vigente está indicada no topo.</p>
            </section>
        </div>
    </div>
</x-layouts.public>
