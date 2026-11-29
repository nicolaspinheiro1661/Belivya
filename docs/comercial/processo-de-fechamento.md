# Processo de fechamento

Do primeiro contato até a clínica pagante. Use o painel administrativo
(`/admin/leads`) para acompanhar cada contato: **Novo → Contatado → Demonstração
agendada → Fechado (ganho) ou Perdido**, com anotações internas.

## Etapas

1. **Contato recebido** (formulário `/demonstracao` ou prospecção ativa)
   - Responda em até 1 dia útil ([mensagem 3](mensagens-de-prospeccao.md)).
   - Marque como **Contatado**.
2. **Demonstração agendada**
   - Confirme a data por mensagem na véspera.
   - Peça antes: lista de procedimentos (nome, duração e preço) e de profissionais.
   - Marque como **Demonstração agendada**.
3. **Demonstração** ([roteiro](roteiro-de-demonstracao.md))
   - Termine com uma pergunta de fechamento: "Podemos marcar a implantação para
     [data]?"
4. **Proposta** (no mesmo dia)
   - Envie o resumo ([mensagem 5](mensagens-de-prospeccao.md)): R$ 497 de implantação
     e R$ 99 por mês, sem fidelidade.
   - Envie os Termos de Uso e a Política de Privacidade (`/terms` e
     `/privacy`).
5. **Aceite e pagamento**
   - A clínica cria a conta em `/register`. O aceite dos Termos fica registrado no
     cadastro.
   - Em **Assinatura**, ela paga a **implantação (etapa 1 de 2)** pelo Mercado Pago
     e depois ativa a **mensalidade (etapa 2 de 2)**.
   - Confirme no painel administrativo (`/admin/clinics/{id}`) que a implantação
     aparece como **paga** e a assinatura como **ativa**. Só vale o que o Mercado
     Pago confirmou ao servidor. Não considere pago pelo print ou pela tela de
     retorno.
   - Implantação negociada como cortesia? Use **Dispensar implantação** com o motivo
     (fica no histórico de auditoria).
6. **Implantação** ([processo](processo-de-implantacao.md))
   - Marque o contato como **Fechado (ganho)**.

## Objeções comuns

| Objeção | Resposta |
|---|---|
| "Está caro" | Compare com o tempo da recepção respondendo horários e com uma falta por semana. A implantação é única e inclui a configuração completa. |
| "Já uso agenda do Google ou caderno" | A diferença é a cliente agendar sozinha só nos horários livres, com histórico e financeiro juntos. |
| "Preciso pensar" | Ofereça o teste gratuito de 14 dias para ela navegar sozinha e marque o retorno. |
| "E o WhatsApp?" | API oficial, com a conta Meta da clínica, configurada na implantação. Sem ela, os lembretes saem por e-mail. |

## Depois do fechamento

- Inadimplência: o sistema dá 7 dias de tolerância e depois suspende
  automaticamente. Para uma suspensão por contrato, use **Suspender** no painel, com
  o motivo.
- Contato perdido: marque como **Perdido** e anote o motivo para aprender com ele.
