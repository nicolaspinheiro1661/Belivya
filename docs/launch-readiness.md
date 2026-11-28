# Relatório de prontidão para lançamento: Belivya

Data: 28/11/2026 · Branch: `fase-4/producao`

## Veredito

**O código está pronto para produção. O lançamento ainda não está liberado.**

- Nenhuma vulnerabilidade crítica conhecida permanece no código ou nas
  dependências enviadas para produção.
- O lançamento depende das **configurações externas** listadas abaixo (contas, chaves,
  domínio, dados jurídicos) e de **um ensaio completo em ambiente de homologação**
  com as credenciais de teste do Mercado Pago. Enquanto essas configurações não
  existirem, `php artisan belivya:production-check` falha, e o lançamento deve
  esperar.

## O que foi verificado e corrigido nesta fase

### Segurança

| Item | Situação |
|---|---|
| Dependências PHP | **91 alertas em 17 pacotes**, incluindo Guzzle (severidade alta). Corrigidos com atualização compatível: `composer audit` sem alertas. |
| Dependências JavaScript enviadas ao navegador | `npm audit --omit=dev`: 0 vulnerabilidades. Restam alertas só em ferramentas de teste locais (Lighthouse, pa11y), que não vão para produção. |
| Isolamento entre clínicas | Filtro por clínica em todos os modelos, que bloqueia tudo quando não há clínica definida. Testes cobrem cada página da área da clínica: visitante vai para o login, membro de outra clínica recebe 404. |
| Políticas RLS (Supabase) | A aplicação não usa a API REST do Supabase. Migração liga o RLS **sem políticas** em todas as tabelas e revoga os acessos de `anon` e `authenticated`, inclusive para tabelas futuras. Um teste falha se alguma tabela ficar sem RLS. |
| Autenticação | Senha forte em produção (com checagem de vazamento), 2FA e passkeys, limite de tentativas no login, no 2FA e na redefinição de senha, verificação de e-mail obrigatória e sessão criptografada e restrita a HTTPS em produção. |
| Autorização | Financeiro, Configurações, Privacidade (LGPD) e Assinatura só para proprietária e administradoras (testado). Profissionais veem apenas os próprios atendimentos. |
| Dados das clientes | Observações de clientes, agendamentos e lançamentos, e o texto dos pedidos LGPD, são **criptografados** com a `APP_KEY`. O token do WhatsApp também. |
| Cabeçalhos | CSP, X-Frame-Options, nosniff, Referrer-Policy e Permissions-Policy. Em produção com HTTPS: HSTS e `upgrade-insecure-requests`. |
| Webhooks | Mercado Pago: assinatura `x-signature` (HMAC). WhatsApp: `X-Hub-Signature-256`. São as únicas exceções ao CSRF. |
| Tarefas agendadas | `/internal/cron` exige `Authorization: Bearer CRON_SECRET`. |
| Validação no servidor | Todas as ações validam e autorizam no servidor (Livewire), inclusive valores, datas, arquivos (só JPG, PNG e WebP) e telefones. |

### LGPD

- Política de Privacidade e Termos de Uso em português, com papéis de controladora e
  operadora, bases legais, suboperadores, retenção e direitos do titular.
- **Consentimento:** o cadastro exige o aceite dos Termos e da Política e registra as
  versões aceitas. O WhatsApp exige consentimento explícito. O agendamento online
  informa o uso dos dados antes da confirmação.
- **Minimização:** o agendamento pede só nome, e-mail, telefone opcional e observações
  opcionais. Pedidos LGPD não confirmados são apagados em 7 dias.
- **Solicitações de titulares:** formulário público por clínica, confirmação por
  e-mail, caixa de entrada da clínica com prazo de 15 dias, **exportação** (JSON) e
  **anonimização** (apaga identidade, contato, observações e consentimento e mantém
  o histórico fiscal sem dados pessoais).

### Assinaturas e pagamentos (Mercado Pago)

- Planos **Essencial**, **Profissional** e **Premium**, com valores e limites
  configuráveis (padrão R$ 97, R$ 197 e R$ 347 por mês; limite de 2, 6 e ilimitadas
  profissionais; WhatsApp automático no Profissional e no Premium).
- Teste gratuito de 14 dias, checkout por assinatura recorrente (*preapproval*),
  troca de plano e cancelamento.
- **Confirmação somente pelo servidor:** o retorno do navegador não ativa nada. A
  ativação vem de dados lidos da API do Mercado Pago, depois de um webhook assinado ou
  de consulta direta pelo servidor. Isso está testado, inclusive o caso em que o
  navegador diz "aprovado" e a API ainda diz "pendente".
- **Inadimplência:** cobrança recusada abre 7 dias de tolerância; depois disso a
  clínica é suspensa (gestão e agendamento online pausados, dados preservados).
  Cancelamento mantém o acesso até o fim do período pago.

### Produção

- `vercel.json` (runtime PHP, rotas, cache dos arquivos estáticos, agendamento a cada
  minuto pelo Vercel Schedules), `api/index.php`, `.env.production.example` e o guia
  passo a passo [`docs/deploy.md`](deploy.md): Supabase, migrações, domínio, HTTPS,
  e-mail, logs, monitoramento e backups.
- Arquivos no Supabase Storage (S3) e banco pelo pooler, com *prepared statements*
  emulados.
- Logs em JSON no stderr (Vercel Logs) e verificação de saúde em `/health`.
- Comando **`php artisan belivya:production-check`**, que bloqueia o lançamento
  enquanto houver configuração insegura ou faltando.

## Testes executados

| Área | Resultado |
|---|---|
| Testes de unidade e integração | **577 passaram**, 2.137 verificações |
| Testes no navegador real (Chrome, com auditoria de acessibilidade axe) | **49 passaram**, em duas execuções seguidas |
| Análise estática (PHPStan nível 7) | 0 erros |
| Formatação (Pint) | OK |

Cobertura do que você pediu:

| Pedido | Onde está testado |
|---|---|
| Cadastro | Aceite obrigatório dos termos (integração) e cadastro completo no celular (navegador) |
| Login | Login, 2FA, limite de tentativas (integração) e login no celular (navegador) |
| Agendamento | Fluxo público completo no desktop e no celular, concorrência real no PostgreSQL, horário ocupado nunca oferecido |
| Cancelamento | Pela clínica, pela cliente via link pessoal, com e-mail e WhatsApp |
| Isolamento entre clínicas | Varredura de todas as páginas da clínica, IDs de outras clínicas em cada módulo, RLS |
| Pagamentos | Checkout, retorno sem confiar no navegador, webhook assinado e forjado, cobrança aprovada e recusada, tolerância, suspensão, cancelamento, troca de plano |
| Permissões | Áreas exclusivas de proprietária e administradoras, limites de plano |
| Responsividade | Página pública, agendamento, cadastro, login, formulário LGPD e páginas jurídicas em tela de celular (375 px) |

### Correções feitas por causa dos testes nesta fase

- Os links dentro do rótulo da caixa de aceite ficavam ocultos para leitores de tela.
  A caixa e os links foram separados.
- O Livewire atualizado passou a responder "registro não encontrado" com 404 em vez de
  lançar exceção. O isolamento continua igual; só os testes foram adaptados.
- A verificação de produção lia uma variável de ambiente que some quando a
  configuração está em cache. Agora ela lê pela configuração.

## Riscos residuais (não críticos)

1. **CSP com `unsafe-eval`**, exigido pelo Alpine/Livewire. Risco médio, conhecido e
   mitigado pelo restante da política, pelo escape de saída e pela validação.
2. **Runtime PHP na Vercel é comunitário** (`vercel-php`). Confirme a versão com PHP
   8.4 e faça o ensaio em homologação. Alternativa nativa: Laravel Cloud ou Forge.
3. **Integrações testadas com simulação HTTP:** Mercado Pago, WhatsApp e os envios
   temporários do Livewire para o S3 do Supabase precisam ser testados com contas
   reais de teste em homologação.
4. **Sem teste de carga.** O agendamento é protegido contra reservas simultâneas pelo
   banco, mas a vazão não foi medida.
5. **Textos jurídicos** foram redigidos com base na LGPD e **precisam de revisão por
   advogado** antes do lançamento.
6. **Valores dos planos** são sugestões e devem ser definidos por você
   (`BILLING_PRICE_*`).

## Configurações externas pendentes

Nada abaixo pode ser feito pelo código. Cada item precisa da sua conta ou de uma
decisão sua.

**Contas e infraestrutura**

1. Conta **Vercel no plano Pro** (o agendamento a cada minuto exige o Pro), com o
   projeto importado do GitHub.
2. Projeto **Supabase** em São Paulo, em plano pago, para ter backups diários
   (opcional: *Point in Time Recovery*).
3. Bucket público **`belivya`** no Supabase Storage e chave de acesso S3.
4. Domínio **belivya.com.br** no Registro.br, com DNS apontado para a Vercel (o HTTPS
   é automático).
5. Provedor de **e-mail transacional** com o domínio verificado (SPF, DKIM, DMARC).
6. Monitor de disponibilidade para `/health` e, se quiser, rastreamento de erros
   (Sentry) e Log Drain.

**Variáveis de ambiente na Vercel** (modelo em `.env.production.example`)

7. `APP_KEY` (gerar e guardar num cofre: perdê-la torna ilegíveis as observações
   criptografadas).
8. `DB_URL` (pooler de transação), `AWS_*` (Supabase Storage) e `MAIL_*`.
9. `CRON_SECRET` (texto aleatório de 32 caracteres ou mais).
10. `MERCADOPAGO_ACCESS_TOKEN` e `MERCADOPAGO_WEBHOOK_SECRET` (produção).
11. `WHATSAPP_APP_SECRET` e `WHATSAPP_WEBHOOK_VERIFY_TOKEN` (se for oferecer WhatsApp).
12. `BILLING_PRICE_ESSENCIAL`, `BILLING_PRICE_PROFISSIONAL` e `BILLING_PRICE_PREMIUM`
    (valores finais).

**Mercado Pago**

13. Aplicação de assinaturas, credenciais de produção e webhook
    `https://belivya.com.br/webhooks/mercadopago` com os eventos de assinaturas.
14. Ensaio completo com credenciais de teste e contas de teste em homologação:
    assinar, aprovar, recusar, cancelar.

**Meta / WhatsApp** (opcional no lançamento)

15. App da Meta com o webhook `https://belivya.com.br/webhooks/whatsapp`. Cada
    clínica cadastra seu número, token e modelos ([`docs/whatsapp.md`](whatsapp.md)).

**Jurídico**

16. `LEGAL_COMPANY_NAME`, `LEGAL_CNPJ`, `LEGAL_ADDRESS`, `LEGAL_PRIVACY_EMAIL`,
    `LEGAL_DPO_NAME` e `LEGAL_JURISDICTION_CITY`. Sem eles, os Termos e a Política
    mostram "[preencher antes do lançamento]".
17. Revisão dos Termos de Uso e da Política de Privacidade por advogado.

**Antes de abrir para clientes**

18. Rodar as migrações no Supabase (`php artisan migrate --force`).
19. `php artisan belivya:production-check` sem nenhum `FAIL`.
20. Restaurar um backup num projeto de teste (ensaio de recuperação).

## Ordem sugerida de lançamento

1. Itens 1 a 6 (contas e infraestrutura).
2. Homologação na Vercel (Preview) com credenciais de teste: itens 7 a 14, depois 18.
3. Ensaio completo: cadastro, agendamento, cancelamento, assinatura (aprovar,
   recusar, cancelar), pedido LGPD, upload de fotos.
4. Itens 16 e 17 (jurídico).
5. Produção com credenciais reais, item 19, e abertura gradual para as primeiras
   clínicas.
