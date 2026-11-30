# Pagamento online (simulado) — desenho

## Porquê
Projeto de portfólio: mostrar um fluxo de pagamento online completo (MB WAY, Multibanco, cartão)
sem abrir conta em nenhum fornecedor. Tem de ficar pronto e com commit hoje (30/11/2026).

## Objetivos
- No checkout o cliente escolhe **Pagar na entrega** (como hoje) ou **Pagar online agora**.
- Online: ecrã de pagamento da própria loja, com a faixa "Modo de demonstração: nenhum dinheiro é cobrado"
  e três separadores: MB WAY (telemóvel + "Aprovar na app"), Multibanco (entidade/referência fictícias +
  "Simular pagamento") e Cartão (cartão de teste 4242…). Há também um botão "Simular falha".
- A encomenda guarda o **método** e o **estado do pagamento** (na entrega / por pagar / pago / falhado),
  mais a data do pagamento.
- Encomendas online só enviam os emails (cliente e loja) depois de pagas.
- O painel mostra o pagamento de cada encomenda.
- `'payment_driver' => 'simulado'` no config, para trocar por Stripe mais tarde.

## Não-objetivos
Dinheiro real, devoluções, cancelamento automático de encomendas por pagar.

## Anti-objetivos
- O número do cartão **nunca** vai para o servidor nem é gravado: a validação (Luhn, validade, CVC)
  é só no browser e ao servidor chega apenas o método.
- Ninguém pode marcar como paga uma encomenda que não é sua (só a sessão que a criou).
- Não pode parecer pagamento real: a faixa de demonstração está sempre visível.

## Abordagens consideradas
1. Stripe Checkout em modo de teste: real e conhecido, mas exige conta. Fica para depois.
2. Eupago / ifthenpay: MB WAY e Multibanco nativos, mas exige conta sandbox aprovada.
3. **Simulado dentro da loja (escolhida):** funciona sem contas, qualquer pessoa testa a demo.
   A lógica de estados (por pagar → pago / falhado) é a mesma que um fornecedor real usaria.

## Desenho
- `migracao_v7.sql` e `database.sql`: colunas `payment_method` ENUM('entrega','mbway','multibanco','cartao'),
  `payment_status` ENUM('na_entrega','pendente','pago','falhado'), `paid_at` DATETIME NULL,
  `payment_ref` VARCHAR(40) NULL (referência simulada).
- `api/orders.php` POST aceita `payment_method` ('entrega' ou 'online'). Online ⇒ cria com `pendente` e
  responde com o endereço de `pages/pagamento.php?order_id=…`. Os emails só saem na entrega ou depois de pago.
- `includes/payments.php`: config do driver, gerar a referência Multibanco simulada e `markOrderPaid()`
  / `markOrderPaymentFailed()`, com transação e `FOR UPDATE`, que recusam encomendas canceladas ou já pagas.
- `api/payment.php` POST {order_id, method, outcome: 'success'|'fail'}: só a sessão dona, só se estiver por
  pagar ou falhado, só com o driver 'simulado'. Sucesso ⇒ envia os emails.
- `pages/pagamento.php`: o ecrã. Depois de pagar ⇒ `success.php`. Depois de uma falha, pode tentar outra vez.
- `success.php`: mostra "Pago ✓ (MB WAY)", "Por pagar" com link para pagar, ou "Paga na entrega".
- Emails: a linha de pagamento depende do método.
- Painel: etiqueta de pagamento em cada encomenda.
- Textos PT/EN, termos, rodapé, README.

## Decidido por mim (o Guilherme pode corrigir)
- Uma encomenda online por pagar reserva o stock, tal como hoje. O admin pode cancelá-la e o stock volta.
- O limite "encomendas pendentes por email" continua a contar estas encomendas.
- No cartão, as diferenças de peso acertam-se na entrega (nota no ecrã e nos termos).
