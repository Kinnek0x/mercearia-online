# Pagamento online (simulado) — plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** No checkout, o cliente escolhe pagar na entrega ou pagar online já, num ecrã de pagamento simulado (MB WAY / Multibanco / cartão).

**Architecture:** As encomendas ganham método e estado de pagamento. `includes/payments.php` concentra a lógica: marcar como pago ou falhado, com transação. `api/payment.php` recebe o resultado simulado. `pages/pagamento.php` é o ecrã. Os emails das encomendas online saem só quando ficam pagas.

**Tech Stack:** PHP 8.3 sem bibliotecas, MySQL/MariaDB, JS sem frameworks.

**Spec:** `docs/superpowers/specs/2026-11-30-pagamento-online-design.md`

## Global Constraints
- O número do cartão nunca é enviado ao servidor. O POST para `api/payment.php` leva só `order_id`, `method` e `outcome`.
- A faixa "Modo de demonstração: nenhum dinheiro é cobrado" aparece sempre em `pagamento.php`.
- Só a sessão que criou a encomenda (`$_SESSION['my_orders']`) pode pagá-la.
- Todos os textos para o cliente existem em `includes/lang/pt.php` e `en.php`. O painel fica só em PT.
- Valores dos ENUM: `payment_method` ∈ {entrega, mbway, multibanco, cartao}; `payment_status` ∈ {na_entrega, pendente, pago, falhado}.

## Review Focus
1. Pagar duas vezes (duplo clique, ou voltar atrás e pagar de novo) → o segundo pedido é recusado e só sai um email.
2. Pagar uma encomenda que o admin já cancelou → recusado, com mensagem clara.
3. Abrir `pagamento.php` de uma encomenda de outra sessão, ou já paga → não mostra o formulário (redireciona para `success.php` ou mostra "não encontrada").
4. Base de dados antiga, sem a migração v7 → erro claro no log, sem ecrã branco. O README indica a migração.
5. Cartão inválido ou fora de validade → erro no browser, sem pedido ao servidor.

Não há framework de testes no projeto ("Testes automatizados" está nos próximos passos). A verificação é feita com `curl` contra o servidor local (`php -S 127.0.0.1:8000 router.php`) e no browser. Os casos acima estão nos passos de verificação de cada tarefa.

---

### Task 1: Base de dados + lógica de pagamento

**Files:**
- Create: `migracao_v7.sql`, `includes/payments.php`
- Modify: `database.sql` (tabela orders), `includes/functions.php` (`createOrder`), `config/config.local.example.php`

**Interfaces — Produces:**
- `paymentConfig(): array` → `['driver' => 'simulado']` (lê `payment_driver` do config.local)
- `createOrder(array $customer, array $cart, string $payment = 'entrega')`: 'entrega' ⇒ `payment_method='entrega'` e `payment_status='na_entrega'`. 'online' ⇒ `payment_method=NULL` (a coluna aceita NULL e é preenchida quando o cliente paga) e `payment_status='pendente'`.
- `simulatedMultibancoRef(int $orderId, float $total): array` → `['entity' => '12345', 'reference' => '123 456 789', 'amount' => float]`. A referência é determinística a partir do id (9 dígitos com o id preenchido com zeros + dígito de controlo simples).
- `markOrderPaid(int $orderId, string $method): true|string` (o método é mbway, multibanco ou cartao). Transação com `SELECT … FOR UPDATE`. Recusa se a encomenda estiver cancelada, já paga ou for na entrega. Grava `payment_status='pago'`, `payment_method`, `paid_at=NOW()` e `payment_ref` (referência MB ou os últimos dígitos do telemóvel). Devolve true ou uma mensagem traduzida.
- `markOrderPaymentFailed(int $orderId, string $method): true|string`. As mesmas regras. Grava `falhado`.
- `paymentLabel(array $order): string` → texto traduzido ("Pago com MB WAY", "Por pagar", "Pagamento falhado", "Paga na entrega").

- [ ] Escrever `migracao_v7.sql` (ALTER TABLE com as 4 colunas, AFTER `total`; encomendas antigas ficam `na_entrega`) e atualizar `database.sql`.
- [ ] Aplicar: `mysql mercearia_online < migracao_v7.sql`. Esperado: `DESCRIBE orders` mostra as 4 colunas.
- [ ] Implementar `includes/payments.php` e o parâmetro `$paymentMethod` em `createOrder`.
- [ ] Verificar com um script CLI no scratchpad: criar uma encomenda online, `markOrderPaid` → true; segunda chamada → mensagem "já paga"; cancelar outra encomenda e depois `markOrderPaid` → recusado.

### Task 2: API (criar encomenda online + pagar)

**Files:** Modify `api/orders.php`; Create `api/payment.php`

**Consumes:** Task 1.
- `api/orders.php` POST lê `payment` ('entrega'|'online', por omissão 'entrega'; outro valor ⇒ 400). Online ⇒ não chama `notifyNewOrder` e responde com `redirect: "pagamento.php?order_id=ID"`. Entrega ⇒ `redirect: "success.php?order_id=ID"`.
- Mover `sendAfterResponse` para `includes/emails.php`, para as duas APIs a usarem.
- `api/payment.php` POST JSON `{order_id, method, outcome}`. 405 fora de POST. 403 se a encomenda não está em `my_orders`. 400 se o método é inválido ou o driver não é 'simulado'. `outcome='success'` ⇒ `markOrderPaid` e depois `sendAfterResponse(notifyNewOrder)`. `'fail'` ⇒ `markOrderPaymentFailed`. Resposta `{success, message, redirect?}`.
- [ ] Verificar com curl (com cookie de sessão): pagar com sucesso → 200; repetir → 409/400 "já paga"; outra sessão → 403; ver em `logs/mail/` que saiu **um** par de emails.

### Task 3: Ecrãs (checkout, pagamento, sucesso)

**Files:** Modify `pages/checkout.php`, `pages/success.php`, `css/style.css`; Create `pages/pagamento.php`

- Checkout: grupo de rádio "Como quer pagar?" com Na entrega (dinheiro ou MB WAY) e Online agora (MB WAY, Multibanco ou cartão). O botão muda para "Continuar para o pagamento". O JS envia `payment` e segue `result.redirect`. O `trust_pay` passa a ser neutro.
- `pagamento.php`: só se a encomenda for desta sessão e estiver `pendente`/`falhado` (se paga ⇒ redireciona para success; se cancelada ou alheia ⇒ "não encontrada"). Faixa de demonstração, total, separadores acessíveis (`role=tablist`):
  - MB WAY: telemóvel já preenchido com o da encomenda, e botão "Enviar pedido para a app". Mostra um contador "A aguardar aprovação…" de 3 s e depois o pedido de sucesso.
  - Multibanco: entidade, referência e valor de `simulatedMultibancoRef`, e o botão "Simular pagamento no multibanco".
  - Cartão: número, validade MM/AA e CVC. Validação Luhn, data futura e 3–4 dígitos, só em JS. Os campos não têm `name` e o form não faz submit nativo. Dica: "Use o cartão de teste 4242 4242 4242 4242".
  - Link "Simular falha" em cada separador. Falha ⇒ alerta e a página fica para tentar de novo.
- `success.php`: linha "Pagamento" com `paymentLabel`. Se pendente/falhado, botão "Pagar agora". Trocar `success.pay_on_delivery` por um texto conforme o método.
- [ ] Verificar no browser: os três métodos com sucesso, a falha seguida de sucesso, e um cartão inválido sem pedido de rede.

### Task 4: Emails, painel, textos, README + commit

**Files:** Modify `includes/emails.php`, `admin/dashboard.php`, `includes/lang/pt.php`, `includes/lang/en.php`, `includes/legal/terms.*.php`, `includes/layout.php` (rodapé), `README.md`

- Linha de pagamento do email: cliente → `paymentLabel`; loja → "Pago online (MB WAY)" ou "O cliente paga na entrega…".
- Painel: etiqueta de pagamento na linha resumo de cada encomenda e "Pagamento" no `<dl>`.
- Termos: pagamento na entrega **ou** online (demonstração), com diferenças de peso acertadas na entrega. Rodapé: "Pagamento na entrega ou online".
- README: funcionalidade, `migracao_v7.sql`, `payment_driver`, cartão de teste, e marcar o próximo passo.
- [ ] Verificar: `php -l` em todos os ficheiros alterados; percorrer o fluxo completo no browser em PT e EN; olhar para o painel.
- [ ] Commit.
