# Belivya

**Sua clínica. Sua gestão. Sua evolução.**

Belivya é o sistema de gestão para clínicas de estética: agenda online,
equipe, serviços, disponibilidade, página pública de agendamento e
confirmações automáticas, com várias clínicas isoladas na mesma instalação.

Identidade visual e regras de marca: [`docs/brand.md`](docs/brand.md).

## Módulos

- **Painel**: agendamentos do dia, clientes cadastradas, faturamento, despesas
  e saldo do mês, valores a receber, gráficos (faturamento em 6 meses e
  agendamentos dos próximos 7 dias) e próximos atendimentos. Os números
  financeiros aparecem só para proprietária e administradoras.
- **Agendamentos**: lista com filtros e calendário diário, semanal e mensal;
  criar (para cliente cadastrada ou nova, com telefone ou e-mail), editar
  observações, confirmar, concluir, marcar falta, cancelar, remarcar e
  registrar pagamento. Horários ocupados nunca são oferecidos e o PostgreSQL
  impede reservas simultâneas.
- **Clientes**: cadastro com telefone, e-mail e observações administrativas,
  busca por nome, telefone ou e-mail, histórico de agendamentos e de
  pagamentos.
- **Profissionais**: cadastro, foto, especialidades, procedimentos
  realizados, horário semanal e ausências.
- **Procedimentos**: nome, descrição, preço em reais, duração, intervalos,
  imagem e profissionais responsáveis.
- **Financeiro**: receitas e despesas (pagas ou pendentes), formas de
  pagamento brasileiras (Pix, cartão, boleto...), indicadores do mês, gráfico
  de 6 meses, receitas por forma de pagamento, despesas por categoria e
  exportação CSV.
- **Configurações da clínica**: nome, logotipo, telefone, endereço, horário
  de funcionamento e cor de destaque, aplicados ao sistema e à página
  pública de agendamento.

- **Página pública de cada clínica** (`belivya.com.br/slug-da-clinica`):
  capa, logotipo, descrição, procedimentos com preço e imagem, equipe com
  fotos, galeria, endereço com link para o mapa, horário de funcionamento e
  botão de WhatsApp. O agendamento online acontece na própria página
  (procedimento, profissional, dia, horário, dados e confirmação), pensado
  primeiro para celular, com animações suaves que respeitam a preferência
  de movimento reduzido.
- **WhatsApp Business (API oficial da Meta)**: confirmação, lembrete e aviso
  de cancelamento para clientes que aceitaram receber, com histórico do
  status real (enviada, entregue, lida, falhou) vindo do webhook. Nada é
  simulado. Configuração passo a passo em
  [`docs/whatsapp.md`](docs/whatsapp.md).
- **SEO**: título, descrição, URL canônica, Open Graph e dados estruturados
  schema.org (`BeautySalon`) por clínica, `sitemap.xml` e `robots.txt`;
  páginas pessoais (confirmação, gerenciar) ficam fora do Google.

- **Segurança e LGPD**: isolamento entre clínicas, RLS no Supabase, observações
  criptografadas, consentimento no cadastro, Política de Privacidade, Termos de
  Uso e atendimento de pedidos de titulares (exportação e anonimização).
- **Assinaturas** com Mercado Pago: oferta de lançamento com implantação de
  R$ 497 (Checkout Pro) e mensalidade de R$ 99 (assinatura recorrente),
  planos superiores prontos na estrutura, webhooks assinados, confirmação
  somente pelo servidor, controle de inadimplência e cancelamento.

- **Comercialização**: página comercial com pedido de demonstração
  (`/demonstracao`) e botão de WhatsApp (só quando `SALES_WHATSAPP` está
  configurado), implantação guiada da clínica em 7 etapas, clínica de
  demonstração fictícia **Clínica Bella** (`php artisan belivya:demo`, em um
  ambiente separado com `BELIVYA_DEMO_MODE=true`) e **painel administrativo
  da plataforma** (`/admin`): clínicas, assinaturas, pagamentos, planos,
  pedidos de demonstração, suspensão e reativação com motivo registrado em
  auditoria. Acesso: `php artisan belivya:make-admin email@exemplo.com`.
  Materiais de venda em [`docs/comercial/`](docs/comercial/) e auditoria
  final em [`docs/auditoria-final.md`](docs/auditoria-final.md).
- **Produção**: Vercel + Supabase ([`docs/deploy.md`](docs/deploy.md)) e o
  relatório [`docs/launch-readiness.md`](docs/launch-readiness.md). Antes de
  lançar: `php artisan belivya:production-check`.

A interface está em português (`lang/pt_BR.json`, `APP_LOCALE=pt_BR`); os
testes rodam em inglês (`phpunit.xml`). Imagens enviadas ficam no disco
`public`: rode `php artisan storage:link` uma vez em cada instalação.

## Base do projeto

O Belivya é construído sobre o [LibreNexus](https://github.com/FabianWesner/librenexus)
(licença MIT), que fornece:

- **Isolamento entre clínicas por construção**: um filtro global que bloqueia
  tudo quando não há clínica no contexto protege todos os modelos da clínica,
  com teste de arquitetura e bateria de regressão
  ([ADR-0002](docs/adr/0002-tenant-scoping.md)).
- **Agendamento duplo impossível**: restrição de exclusão GiST no PostgreSQL,
  provada por testes de concorrência ([ADR-0003](docs/adr/0003-double-booking-constraint.md)).
- **Motor de horários** com fusos, horário de verão, intervalos, antecedência e
  horizonte de agendamento.
- E-mails de confirmação, cancelamento, remarcação e lembrete; autoatendimento
  da cliente por link, sem conta.

O aviso de copyright original do LibreNexus é mantido em [`LICENSE`](LICENSE),
como exige a licença MIT. Os relatórios em `docs/reviews/`, `docs/bugs/`,
`docs/quality-report.md` e `specs/` são o registro histórico do benchmark do
projeto base e foram mantidos como estão.

## Requisitos e instalação

Requisitos: PHP 8.4, Composer, Node 22+, PostgreSQL (bancos `belivya` e
`belivya_test`), e para o pipeline completo `gitleaks`, `semgrep`,
`osv-scanner` e `syft`.

```bash
make setup    # dependências, .env, migrações, dados de demonstração, assets, navegadores
```

O seeder (idempotente, recusa rodar em produção) cria uma clínica de
demonstração em `/demo-clinic` e um login de demonstração
(`demo@belivya.test` / `password`).

## Qualidade

```bash
make setup && make verify
```

`make verify` encadeia formatação, complexidade, análise estática (PHPStan
nível 7), duplicação, dependências, testes, cobertura (>= 80%), mutação
(>= 70%), E2E no navegador, segredos, SAST, auditoria de dependências,
acessibilidade (WCAG 2.1 AA), performance (Lighthouse) e SBOM. `make help`
lista cada alvo. Detalhes: [`specs/quality-gates.md`](specs/quality-gates.md).

As verificações de acessibilidade e performance rodam contra `APP_URL`;
localmente use `php artisan serve` com `APP_URL=http://127.0.0.1:8000`.

## Documentação

- Identidade visual: [`docs/brand.md`](docs/brand.md)
- Decisões de arquitetura: [`docs/adr/`](docs/adr/)
- Premissas e decisões de escopo: [`docs/assumptions.md`](docs/assumptions.md)

## Licença

Código derivado do LibreNexus sob licença [MIT](LICENSE).
