# Auditoria final: Fase 5 (comercialização)

Data: 29/11/2026 · Branch: `fase-5/comercial`

> **Atualização pré-deploy (29/11/2026, branch `pre-deploy/auditoria`).** Esta
> revisão substitui os pontos abaixo que tratam de região e runtime:
>
> - **Banco de produção agora em São Paulo:** projeto `belivya-producao`
>   (`ysquuvkmggtmzexatlfj`, sa-east-1), com a mesma estrutura (29 tabelas, RLS em
>   todas, sem permissões para `anon`/`authenticated`, `btree_gist` e as 26
>   migrações registradas) e o bucket público `belivya` (só JPEG, PNG e WebP, até
>   12 MB). O projeto dos EUA (`suwggpjrnygjedsbwjnz`) continua intacto e vazio:
>   pause-o quando quiser.
> - **Vercel:** `vercel-php@0.8.0` (PHP 8.4; o 0.7.4 roda PHP 8.3 e o
>   `composer.lock` exige 8.4.1) e funções em `gru1` (São Paulo). O `vercel-php`
>   foi arquivado pelos mantenedores em 29/10/2026: funciona, mas não recebe mais
>   correções. A médio prazo, prefira o Laravel Cloud.
> - **Cobrança, corrigido:** assinatura duplicada no Mercado Pago ao repetir o
>   checkout; um aviso de assinatura "autorizada" tirava a clínica da inadimplência
>   sem pagamento aprovado; um pagamento aprovado derrubava a suspensão manual ou
>   reativava uma assinatura cancelada; a taxa de implantação não conferia valor e
>   moeda. Uma segunda taxa de implantação paga gera alerta no log, para estorno.
> - **`belivya:production-check`** também confere o acesso ao armazenamento de
>   imagens, o modo demonstração e os contatos comerciais.
> - Testes: 601 de unidade e integração e 52 de navegador passando; PHPStan sem
>   erros.

## Veredito

**A Belivya está pronta para ser demonstrada e vendida.** O banco de produção no
Supabase já tem a estrutura completa. Para receber a primeira clínica pagante ainda
faltam as **configurações externas** da seção 2, que dependem das suas contas.
Enquanto elas não existirem, `php artisan belivya:production-check` continua
bloqueando o lançamento.

Nada foi inventado: a landing page não tem depoimentos, números de clientes nem
resultados. A Clínica Bella é fictícia e aparece identificada como demonstração em
todas as telas.

---

## 1. O que está pronto

| Entrega | Situação | Onde testado |
|---|---|---|
| Landing page comercial: apresentação, benefícios, funcionalidades, demonstração visual, como funciona, preços, FAQ e chamadas para ação | Pronta, **sem depoimentos** | Integração + navegador (axe) |
| Botão de WhatsApp comercial (cabeçalho e flutuante) | Aparece **só** com `SALES_WHATSAPP` configurado | Integração |
| Pedido de demonstração (`/demonstracao`): consentimento obrigatório, anti-spam e limite de envios | Pronto. Fica salvo em `/admin/leads` e vai por e-mail para `SALES_EMAIL` | Integração + celular no navegador |
| Oferta R$ 497 de implantação + R$ 99 por mês | Pronta. A implantação é cobrada antes (Checkout Pro) e depois vem a mensalidade (assinatura). **Pago só quando o Mercado Pago confirma ao servidor** | Integração: retorno do navegador, webhook e referência de outra clínica |
| Estrutura para planos superiores | Profissional e Premium existem, fora de venda. Liberação e preços pelo painel | Integração |
| Clínica Bella (demonstração) | 3 profissionais, 7 procedimentos, 24 clientes, cerca de 440 agendamentos (−90 a +14 dias) e 6 meses de financeiro, tudo fictício (e-mails `@clinicabella.demo`, sem telefones) | Integração |
| Separação demonstração × dados reais | Recusa rodar em produção sem `BELIVYA_DEMO_MODE`. A clínica fica marcada `is_demo`, fora das métricas e do sitemap, com `noindex`. No modo demonstração: cadastro fechado, e-mail só no log, nenhum WhatsApp e recriação diária às 03:00 | Integração |
| Implantação guiada em 7 etapas (dados, logotipo, endereço, horários, profissionais, serviços e personalização) | Pronta. Cada etapa salva na hora. Profissionais novos herdam o horário da clínica como disponibilidade. Convite no painel até concluir | Integração + navegador (axe) |
| Painel administrativo (`/admin`) | Visão geral (MRR, receita de 30 dias, implantações recebidas, situação das clínicas e pedidos abertos), clínicas, pagamentos, planos e pedidos de demonstração | Integração + navegador (axe, 6 telas) |
| Suspender, reativar, estender teste e dispensar implantação | Motivo obrigatório, registrado em auditoria com quem fez a ação. A reativação automática do Mercado Pago não derruba uma suspensão manual | Integração |
| Acesso ao painel | 404 para quem não é administrador. Exige 2FA em produção (`ADMIN_REQUIRE_TWO_FACTOR`). Concedido por `belivya:make-admin` | Integração |
| Privacidade no painel | Só contadores de uso. Nenhum dado de cliente das clínicas aparece | Revisão de código |
| Materiais comerciais | [`docs/comercial/`](comercial/): apresentação, roteiro de demonstração, mensagens de prospecção, fechamento e implantação | — |
| Tradução | 149 textos novos em português | — |
| **Banco de produção (Supabase)** | **Aplicado** no projeto `suwggpjrnygjedsbwjnz`: 29 tabelas, RLS em todas, nenhuma permissão para `anon` e `authenticated`, as 26 migrações registradas e a trava de agenda (`btree_gist`) ativa | Consultas de verificação + Security Advisor |

### Resultado dos testes

| Suíte | Resultado |
|---|---|
| Unidade e integração | **594 passaram** (2.266 verificações), 17 deles novos desta fase |
| Navegador real com auditoria de acessibilidade | **52 passaram**, duas execuções seguidas |
| PHPStan nível 7 | 0 erros |
| Pint | OK |
| Supabase Security Advisor | Sem alertas. Restam só os avisos informativos "RLS sem políticas", que são intencionais: tudo fica bloqueado para a API pública |

### Corrigido durante a auditoria

- Selo "Administração da plataforma" com contraste insuficiente (4,2:1). Corrigido.
- Ações do painel mantinham o erro da tentativa anterior. Agora cada ação limpa os
  erros antes de validar.
- O worker de fila da rota `/internal/cron` parava com o limite padrão de 128 MB.
  O limite agora é configurável (`CRON_QUEUE_MEMORY_MB`, padrão 512).
- No Supabase, a função `rls_auto_enable()` (criada pelo próprio Supabase) podia
  ser chamada pela API pública. A permissão foi revogada, e o RLS automático em
  tabelas novas continua funcionando (verificado).
- Testes de navegador da fase 4 esperavam os três planos antigos à venda. Foram
  atualizados para a oferta atual.

---

## 2. O que precisa de configuração (suas contas)

Isto não depende de código. Os itens da fase 4 continuam valendo
([`launch-readiness.md`](launch-readiness.md)). Novos nesta fase:

1. **Conexão da aplicação ao Supabase.** Em *Project Settings › Database*, copie a
   URL do *Transaction pooler* (porta 6543) para `DB_URL` na Vercel. A senha do banco
   é sua e não passou por aqui. Depois do deploy, `php artisan migrate --force` deve
   informar que não há nada a migrar.
2. **Região do Supabase:** o projeto conectado está em **us-east-2 (EUA)**. Para
   latência menor e para simplificar a LGPD (transferência internacional), o
   recomendado é **São Paulo (sa-east-1)**. Como o banco está vazio, trocar agora não
   custa nada: crie o projeto em São Paulo e eu aplico a mesma estrutura.
3. **Plano pago do Supabase** para ter backups diários.
4. `SALES_WHATSAPP` (WhatsApp comercial no formato 55 + DDD + número) e
   `SALES_EMAIL` (recebe os pedidos de demonstração).
5. **Mercado Pago:** credenciais de produção e webhook com os eventos
   **`payment`** (implantação) e **`subscription_preapproval`** e
   **`subscription_authorized_payment`** (mensalidade), apontando para
   `https://SEU-DOMINIO/webhooks/mercadopago`.
6. Seu usuário administrador: crie a conta no site, ative o 2FA e rode
   `php artisan belivya:make-admin seu@email.com`.
7. **Ambiente de demonstração separado:** segundo projeto na Vercel com outro banco
   (nunca o de produção), `BELIVYA_DEMO_MODE=true`, `DEMO_PASSWORD` próprio e
   `php artisan belivya:demo`. Informe o endereço em `DEMO_URL`.
8. **Revisão jurídica** dos Termos e da Política (já constava na fase 4), agora
   também do texto de consentimento do pedido de demonstração.

## 3. O que não funciona ou não existe ainda

- **Capturas de tela na landing:** a seção de demonstração visual mostra capturas só
  se existirem `public/images/produto/painel.png`, `agenda.png`,
  `pagina-celular.png` e `financeiro.png`. Elas ainda não foram geradas, então a
  seção aparece no formato sem imagens. Capture a partir da Clínica Bella (ambiente
  de demonstração) e salve com esses nomes.
- **Depoimentos e números de clientes:** propositalmente inexistentes. Entram quando
  houver clientes reais, com autorização por escrito.
- **Nota fiscal da implantação e da mensalidade:** o sistema não emite NFS-e. Use o
  emissor da sua prefeitura ou um serviço como NFE.io ou eNotas.
- **Contrato assinado eletronicamente:** o aceite dos Termos fica registrado no
  cadastro, mas não há assinatura digital de contrato.
- **Mudança de preço em assinaturas existentes:** um preço novo vale só para novas
  contratações. Assinaturas já ativas no Mercado Pago mantêm o valor até a clínica
  trocar de plano (isso aparece no painel).
- **Planos Profissional e Premium:** prontos na estrutura, mas sem diferença de
  recursos validada comercialmente. Defina o que cada um inclui antes de colocá-los
  à venda.

## 4. O que precisa ser corrigido ou verificado antes da primeira venda

Não há falha conhecida no código. Faltam verificações que só podem ser feitas com
contas reais:

1. **Ensaio completo em homologação** com as credenciais de **teste** do Mercado
   Pago: pagar a implantação, ver o webhook `payment` confirmar, ativar a mensalidade
   e simular uma cobrança recusada. Todas as integrações foram testadas com
   simulação HTTP.
2. **Confirmar o webhook `payment` no painel do Mercado Pago:** o Checkout Pro
   envia esse evento, que é novo nesta fase, e ele precisa estar marcado.
3. **E-mail transacional real** (pedido de demonstração, verificação de cadastro e
   lembretes) com SPF e DKIM configurados.
4. Os riscos residuais da fase 4 continuam: CSP com `unsafe-eval` (exigência do
   Livewire), runtime PHP comunitário na Vercel e nenhum teste de carga.
