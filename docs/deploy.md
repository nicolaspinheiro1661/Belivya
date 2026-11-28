# Publicação da Belivya: Vercel + Supabase

Este guia leva a Belivya para produção com a aplicação na **Vercel** e o banco
de dados e os arquivos no **Supabase**. Siga na ordem. Nenhum passo cria
cobranças sem a sua confirmação nos painéis desses serviços.

> **Antes de abrir para clientes:** `php artisan belivya:production-check`
> precisa terminar sem nenhum `FAIL`. O relatório de prontidão está em
> [`launch-readiness.md`](launch-readiness.md).

## Arquitetura em produção

| Peça | Onde roda |
|---|---|
| Aplicação Laravel (PHP 8.4) | Vercel Functions, runtime comunitário `vercel-php` (`api/index.php`) |
| Arquivos estáticos (CSS/JS do Vite, ícones) | CDN da Vercel (`public/`) |
| Banco PostgreSQL | Supabase (região São Paulo, `sa-east-1`) |
| Fotos e logotipos | Supabase Storage, bucket público via API compatível com S3 |
| Fila (e-mails, WhatsApp) e agendador (lembretes, cobrança, LGPD) | Vercel Schedules chama `/internal/cron` a cada minuto (protegido por `CRON_SECRET`) |
| Pagamentos | Mercado Pago (assinaturas + webhook `/webhooks/mercadopago`) |
| Logs | Vercel Runtime Logs (stderr em JSON); Log Drain opcional |

### Limitações conhecidas desta arquitetura

- O `vercel-php` é um runtime **mantido pela comunidade**, não pela Vercel. Confira
  a versão mais recente com suporte a PHP 8.4 e ajuste `vercel.json`
  (`"runtime": "vercel-php@x.y.z"`) antes do primeiro deploy.
- O sistema de arquivos é somente leitura (exceto `/tmp`): por isso as fotos e os
  envios temporários do Livewire vão para o Supabase Storage.
- Não há processo contínuo: a fila é processada pelo agendamento de um minuto. E-mails
  e WhatsApp podem levar até cerca de 1 minuto para sair.
- O agendamento a cada minuto exige o plano **Pro** da Vercel (no Hobby o intervalo
  mínimo é de 15 minutos, o que atrasaria lembretes e mensagens).
- Se preferir um ambiente nativo para Laravel (worker de fila contínuo, disco local),
  Laravel Cloud ou um servidor com Laravel Forge também funcionam com o mesmo código.

## 1. Supabase (banco e arquivos)

1. Crie um projeto na região **South America (São Paulo)**. Guarde a senha do banco.
2. **Banco:** em *Project Settings > Database > Connection string*:
   - *Transaction pooler* (porta 6543) vai em `DB_URL` da Vercel, com
     `DB_EMULATE_PREPARES=true` e `DB_SSLMODE=require`;
   - *Session pooler* (porta 5432) é usado para rodar as migrações do seu computador.
3. **Arquivos:** em *Storage*, crie o bucket **`belivya`** como **público**. Em
   *Project Settings > Storage > S3 Connection*, crie uma chave de acesso e preencha
   `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_ENDPOINT` e `AWS_URL`.
4. **API pública do Supabase:** a Belivya não usa a API REST do Supabase. A migração
   de segurança liga o RLS em todas as tabelas e revoga o acesso dos papéis `anon` e
   `authenticated`. Opcionalmente, desative a Data API em *Project Settings > API*.

## 2. Migrações

Do seu computador, apontando para o *Session pooler*:

```powershell
$env:DB_URL = "postgresql://postgres.PROJECT_REF:SENHA@aws-0-sa-east-1.pooler.supabase.com:5432/postgres"
php artisan migrate --force
```

A migração cria a extensão `btree_gist` (impede agendamentos duplicados), liga o
RLS e criptografa as observações. Nunca rode `db:seed` em produção (o seeder de
demonstração se recusa a rodar).

## 3. Vercel (aplicação)

1. Em *Add New > Project*, importe o repositório `nicolaspinheiro1661/belivya`.
   O `vercel.json` já define a build (`npm ci && npm run build`), o runtime PHP, as
   rotas e o agendamento.
2. Em *Settings > Environment Variables > Production*, cadastre todas as variáveis de
   [`.env.production.example`](../.env.production.example). Gere:
   - `APP_KEY` com `php artisan key:generate --show` (guarde em local seguro: ela
     também descriptografa observações e tokens; se perdida, esses dados se perdem);
   - `CRON_SECRET` com um texto aleatório de pelo menos 32 caracteres.
3. Faça o deploy (*Deploy*, ou um push no `main`).
4. Em *Settings > Schedules*, confirme o agendamento `laravel-scheduler-and-queue`
   ativo em produção.

## 4. Domínio próprio e HTTPS

1. Em *Settings > Domains*, adicione `belivya.com.br` e `www.belivya.com.br`.
2. No registro do domínio (Registro.br), crie os registros DNS que a Vercel indicar
   (A/ALIAS para o domínio raiz e CNAME para `www`).
3. O certificado HTTPS é emitido e renovado automaticamente pela Vercel. Em produção
   a Belivya envia HSTS e `upgrade-insecure-requests`, e os cookies de sessão só
   trafegam por HTTPS (`SESSION_SECURE_COOKIE=true`).
4. Confirme que `APP_URL=https://belivya.com.br`.

## 5. Mercado Pago (assinaturas)

1. Em *Suas integrações*, crie uma aplicação do tipo *Pagamentos online /
   Assinaturas* e copie o **Access Token de produção** para `MERCADOPAGO_ACCESS_TOKEN`.
2. Em *Webhooks*, cadastre `https://belivya.com.br/webhooks/mercadopago` com os
   eventos **Planos e assinaturas** (`subscription_preapproval` e
   `subscription_authorized_payment`) e copie a **assinatura secreta** para
   `MERCADOPAGO_WEBHOOK_SECRET`.
3. Teste antes com as **credenciais de teste** e contas de teste do Mercado Pago num
   ambiente de Preview.

Como funciona a confirmação: o retorno do navegador após o checkout **não** ativa
nada. A assinatura só fica *Ativa* quando o servidor lê do Mercado Pago (via webhook
assinado ou consulta direta à API) que ela está autorizada ou que a cobrança foi
aprovada. Pagamento recusado abre o período de tolerância (`BILLING_GRACE_DAYS`);
depois dele, a clínica é suspensa até pagar. Os dados nunca são apagados por
inadimplência.

## 6. E-mail

Configure um provedor transacional (Resend, Amazon SES, Postmark) com o domínio
`belivya.com.br` verificado (SPF, DKIM e DMARC no DNS) e preencha `MAIL_*`.

## 7. Logs e monitoramento

- **Logs:** a Vercel guarda os logs da função (*Logs*). Para retenção maior, crie
  um *Log Drain* para um serviço como Better Stack, Axiom ou Datadog.
- **Disponibilidade:** monitore `https://belivya.com.br/health` (responde 200 com o
  banco acessível, 503 se não) a cada minuto com um monitor de uptime.
- **Erros:** recomenda-se um serviço de rastreamento de erros (por exemplo Sentry),
  configurado por `ERROR_TRACKING_DSN`.
- **Agendamento:** em *Schedules*, acompanhe o histórico de execuções de
  `/internal/cron`; falhas aparecem como 500.

## 8. Backups

- **Banco:** o Supabase faz backup diário nos planos pagos (7 dias no Pro). Para
  recuperação em qualquer ponto no tempo, ative o add-on *Point in Time Recovery*.
- **Arquivos:** os backups do banco não incluem o Storage. Programe uma cópia
  periódica do bucket `belivya` (por exemplo com `rclone` usando as chaves S3) para
  outro provedor.
- **Chave da aplicação:** guarde o `APP_KEY` num cofre de senhas. Sem ele, os backups
  não descriptografam as observações.
- **Teste de restauração:** restaure um backup num projeto de teste uma vez por mês.

## 9. Checklist final

```powershell
php artisan belivya:production-check
```

Rode-o com as variáveis de produção (por exemplo `vercel env pull` e depois o
comando). Ele confere ambiente, HTTPS, sessão, banco (RLS, `btree_gist`,
migrações), e-mail, Mercado Pago, agendamento, armazenamento e dados jurídicos.
