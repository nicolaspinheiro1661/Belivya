# Belivya

**Sua clínica. Sua gestão. Sua evolução.**

Belivya é o sistema de gestão para clínicas de estética: agenda online,
equipe, serviços, disponibilidade, página pública de agendamento e
confirmações automáticas, com várias clínicas isoladas na mesma instalação.

Identidade visual e regras de marca: [`docs/brand.md`](docs/brand.md).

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
