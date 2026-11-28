# WhatsApp Business (Cloud API) na Belivya

A Belivya envia mensagens automáticas pela **API oficial do WhatsApp Business
(Cloud API da Meta)**. Não há simulação: uma mensagem só aparece como
"Enviada" quando a Meta aceita o envio e devolve o identificador da mensagem
(`wamid`). Entregue, lida e falha chegam pelo webhook de status.

## O que é enviado

| Evento | Quando | Modelo (campo nas configurações) |
|---|---|---|
| Confirmação | agendamento confirmado (online, manual, ou aprovação de uma solicitação) | Modelo de confirmação |
| Lembrete | na antecedência do lembrete da clínica (padrão 24 h), pelo comando agendado `appointments:send-reminders` | Modelo de lembrete |
| Cancelamento | agendamento cancelado pela clínica ou pela cliente | Modelo de cancelamento |
| Contato com a clínica | botão "Falar no WhatsApp" na página pública (link `wa.me`, sem API) | campo "WhatsApp para contato" |

Uma mensagem só é enfileirada quando **todas** as condições valem:

1. a clínica ativou "Enviar mensagens automáticas de WhatsApp" e informou o
   ID do número e o token de acesso;
2. existe um modelo configurado para aquele evento;
3. a cliente **aceitou** receber mensagens (caixa no agendamento online, ou
   marcada pela equipe no cadastro da cliente) e tem um telefone válido.

Cada agendamento recebe no máximo uma mensagem de cada tipo. O envio roda na
fila (`php artisan queue:work`), com até 3 tentativas para erros temporários.
O histórico com o status real fica em **Configurações da clínica > Mensagens
automáticas de WhatsApp**.

## Configuração na Meta (feita por cada clínica)

1. Crie (ou use) uma conta no **Meta Business Suite** e um app do tipo
   *Business* em developers.facebook.com com o produto **WhatsApp**.
2. Adicione e verifique o número de telefone da clínica em **WhatsApp
   Manager**.
3. Crie um **usuário do sistema** com permissão
   `whatsapp_business_messaging` e gere um **token permanente**.
4. Em **WhatsApp Manager > Modelos de mensagem**, crie e aguarde a aprovação
   dos modelos (categoria *Utilidade*, idioma *Português (BR)*). Cada modelo
   usa 4 variáveis no corpo, nesta ordem:

   - `{{1}}` nome da cliente
   - `{{2}}` nome da clínica
   - `{{3}}` procedimento
   - `{{4}}` data e horário (ex.: `08/03/2027 às 13:00`)

   Sugestões de texto:

   - **confirmacao_agendamento**: "Olá, {{1}}! Seu agendamento na {{2}} está
     confirmado: {{3}} em {{4}}. Até lá!"
   - **lembrete_agendamento**: "Olá, {{1}}! Lembrete do seu horário na {{2}}:
     {{3}} em {{4}}. Precisa remarcar? Responda esta mensagem."
   - **cancelamento_agendamento**: "Olá, {{1}}. Seu agendamento de {{3}} na
     {{2}} em {{4}} foi cancelado. Quando quiser, é só agendar novamente."

5. Na Belivya, em **Configurações da clínica > Mensagens automáticas de
   WhatsApp**, informe o **ID do número de telefone**, o **token**, os nomes
   dos modelos e o idioma (`pt_BR`), e ative o envio. O token é guardado
   criptografado e nunca é exibido de novo.

## Configuração da plataforma (feita uma vez pela Belivya)

O webhook de status é único para todas as clínicas:

- URL de callback: `https://SEU-DOMINIO/webhooks/whatsapp`
- Token de verificação: o valor de `WHATSAPP_WEBHOOK_VERIFY_TOKEN`
- Campo assinado: `messages`

Variáveis de ambiente (`.env`):

```
WHATSAPP_API_VERSION=v21.0
WHATSAPP_APP_SECRET=          # App Secret do app da Meta (valida X-Hub-Signature-256)
WHATSAPP_WEBHOOK_VERIFY_TOKEN= # texto aleatório, igual ao cadastrado na Meta
```

Requisitos de produção: um worker de fila (`php artisan queue:work`) e o cron
do Laravel (`php artisan schedule:run` a cada minuto) para os lembretes.

## Custos

A Meta cobra por mensagem de modelo entregue, conforme a categoria e o país
(consulte a tabela de preços do WhatsApp Business Platform). Mensagens de
*Utilidade* ligadas a uma conversa já aberta pela cliente podem ser gratuitas.
