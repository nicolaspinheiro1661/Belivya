# Roteiro de demonstração (Clínica Bella)

A Clínica Bella é uma clínica **fictícia**: profissionais, clientes, agendamentos e
valores são inventados para a demonstração e aparecem com a faixa "Ambiente de
demonstração". Diga isso logo no início.

## Antes da reunião

1. Use o ambiente de demonstração, que é **separado** da produção: outro deploy, outro
   banco e `BELIVYA_DEMO_MODE=true`. Nesse modo o cadastro fica fechado, os e-mails
   vão só para o log e nenhum WhatsApp é enviado.
2. Recrie os dados para as datas ficarem atuais:
   `php artisan belivya:demo --reset` (no modo demonstração isso também roda sozinho
   todo dia às 03:00).
3. Login: `demo@clinicabella.demo`, com a senha definida em `DEMO_PASSWORD`.
4. Deixe abertas duas abas: o painel (computador) e `/clinica-bella` (celular ou
   modo celular do navegador).

## Roteiro (12 minutos)

| Tempo | Tela | O que mostrar | Frase-chave |
|---|---|---|---|
| 0–2 | Página pública no celular | Capa, procedimentos com preço e duração, profissionais, galeria, WhatsApp da clínica | "É isso que a sua cliente vê no link da bio." |
| 2–4 | Agendamento | Escolher procedimento, profissional e horário livre e confirmar | "Sem trocar mensagem: ela só vê horários realmente livres." |
| 4–6 | Painel | Agendamentos de hoje, próximos 7 dias, faturamento do mês e ocupação | "Você abre de manhã e sabe como está o dia." |
| 6–8 | Agenda | Visões de dia, semana e mês, filtro por profissional e o agendamento recém-criado | "O agendamento online cai direto aqui." |
| 8–9 | Clientes | Ficha com histórico e observações | "Tudo da cliente num lugar, protegido." |
| 9–10 | Financeiro | Entradas, saídas e resultado do mês | "Fechar o mês deixa de ser planilha." |
| 10–11 | Configurações da clínica | Logotipo, cores, horários e WhatsApp | "Na implantação deixamos tudo com a sua cara." |
| 11–12 | Implantação guiada | As 7 etapas do assistente | "É assim que a sua clínica começa." |

## Perguntas frequentes na demonstração

- **"Manda mensagem no WhatsApp sozinho?"** Sim, pela API oficial do WhatsApp
  Business, com modelos aprovados pela Meta e só para clientes que autorizaram. A
  conta Meta é da clínica, e configuramos isso na implantação. Sem ela, os lembretes
  saem por e-mail.
- **"Funciona no celular?"** Sim: a página de agendamento e o painel.
- **"E se eu quiser parar?"** Sem fidelidade. Você cancela e mantém o acesso até o fim
  do período pago, e pode pedir a exportação dos dados.
- **"Meus dados ficam seguros?"** Cada clínica é isolada, as observações são
  criptografadas e o pagamento fica com o Mercado Pago.

Não prometa recursos que não existem. Se pedirem algo fora do produto, anote como
sugestão.
