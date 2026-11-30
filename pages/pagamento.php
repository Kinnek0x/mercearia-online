<?php
require_once '../includes/layout.php';
require_once '../includes/payments.php';
start_session_safe();

$orderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
$order = null;

// Só quem fez a encomenda (nesta sessão) a pode pagar
if ($orderId && in_array($orderId, $_SESSION['my_orders'] ?? [], true)) {
    $order = getOrderWithItems($orderId);
}

// Já paga, paga na entrega ou cancelada: não há nada a pagar aqui, mostra o comprovativo
if ($order && ($order['status'] === 'cancelada' || !in_array($order['payment_status'] ?? '', ['pendente', 'falhado'], true))) {
    redirect('success.php?order_id=' . $orderId);
}
$payable = $order && paymentConfig()['driver'] === 'simulado';

renderHead($order ? t('pay.title', ['id' => $orderId]) : t('success.order'), '../');
renderTopbar('../');
?>
    <div id="alert-container" role="status" aria-live="polite"></div>

    <main class="container" id="conteudo">
        <?php if ($payable):
            $id = (int)$order['id'];
            $total = formatPrice($order['total']);
            $mb = simulatedMultibancoRef($id, (float)$order['total']);
            $byWeight = (bool)array_filter($order['items'], fn($i) => ($i['unit'] ?? '') === 'kg');
        ?>
            <div class="page-head">
                <a href="success.php?order_id=<?php echo $id; ?>" class="back-link">← <?php echo e(t('pay.back_order')); ?></a>
                <h1><?php echo e(t('pay.title', ['id' => $id])); ?></h1>
                <p><?php echo e(t('pay.subtitle')); ?></p>
                <ol class="steps">
                    <li class="done"><b>✓</b> <?php echo e(t('checkout.step_cart')); ?></li>
                    <li class="done"><b>✓</b> <?php echo e(t('checkout.step_data')); ?></li>
                    <li class="current"><b>3</b> <?php echo e(t('success.payment')); ?></li>
                </ol>
            </div>

            <div class="checkout-container">
                <section class="card pay-card">
                    <p class="demo-banner"><?php echo t('pay.demo'); ?></p>

                    <div class="tabs pay-tabs" role="tablist" aria-label="<?php echo e(t('success.payment')); ?>">
                        <?php foreach (ONLINE_PAYMENT_METHODS as $i => $m): ?>
                            <button type="button" class="tab" role="tab" id="tab-<?php echo $m; ?>" aria-controls="panel-<?php echo $m; ?>"
                                    aria-selected="<?php echo $i === 0 ? 'true' : 'false'; ?>" tabindex="<?php echo $i === 0 ? '0' : '-1'; ?>">
                                <?php echo e(ucfirst(paymentMethodName($m))); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- MB WAY -->
                    <div class="tab-panel" role="tabpanel" id="panel-mbway" aria-labelledby="tab-mbway">
                        <div class="form-group">
                            <label for="mbway_phone"><?php echo e(t('pay.mbway_phone')); ?></label>
                            <input type="tel" id="mbway_phone" inputmode="tel" autocomplete="tel" value="<?php echo e(formatPhone($order['phone'])); ?>">
                            <p class="form-hint"><?php echo e(t('pay.mbway_hint')); ?></p>
                        </div>
                        <p class="pay-waiting" id="mbway-waiting" hidden><span class="spinner spinner-sm"></span> <?php echo e(t('pay.mbway_wait')); ?></p>
                        <button type="button" class="btn btn-accent btn-lg btn-full" id="mbway-send"><?php echo e(t('pay.mbway_send')); ?></button>
                    </div>

                    <!-- Multibanco -->
                    <div class="tab-panel" role="tabpanel" id="panel-multibanco" aria-labelledby="tab-multibanco" hidden>
                        <dl class="mb-ref">
                            <div><dt><?php echo e(t('pay.mb_entity')); ?></dt><dd><?php echo e($mb['entity']); ?></dd></div>
                            <div><dt><?php echo e(t('pay.mb_reference')); ?></dt><dd><?php echo e($mb['reference']); ?></dd></div>
                            <div><dt><?php echo e(t('pay.mb_amount')); ?></dt><dd><?php echo formatPrice($mb['amount']); ?></dd></div>
                        </dl>
                        <p class="form-hint" style="margin-bottom:18px"><?php echo e(t('pay.mb_hint')); ?></p>
                        <button type="button" class="btn btn-accent btn-lg btn-full" data-pay="multibanco"><?php echo e(t('pay.mb_simulate')); ?></button>
                    </div>

                    <!-- Cartão: os campos não têm "name" e o formulário nunca é submetido.
                         O número do cartão é verificado aqui e não sai do browser. -->
                    <div class="tab-panel" role="tabpanel" id="panel-cartao" aria-labelledby="tab-cartao" hidden>
                        <form id="card-form" novalidate autocomplete="off">
                            <div class="form-group">
                                <label for="card_number"><?php echo e(t('pay.card_number')); ?></label>
                                <input type="text" id="card_number" inputmode="numeric" maxlength="23" placeholder="4242 4242 4242 4242">
                            </div>
                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="card_expiry"><?php echo e(t('pay.card_expiry')); ?></label>
                                    <input type="text" id="card_expiry" inputmode="numeric" maxlength="5" placeholder="12/30">
                                </div>
                                <div class="form-group">
                                    <label for="card_cvc"><?php echo e(t('pay.card_cvc')); ?></label>
                                    <input type="text" id="card_cvc" inputmode="numeric" maxlength="4" placeholder="123">
                                </div>
                            </div>
                            <p class="form-hint" style="margin:-6px 0 18px"><?php echo e(t('pay.card_hint')); ?></p>
                            <button type="submit" class="btn btn-accent btn-lg btn-full"><?php echo e(t('pay.card_pay', ['total' => $total])); ?></button>
                        </form>
                    </div>

                    <button type="button" class="btn btn-ghost btn-sm pay-fail" id="simulate-fail"><?php echo e(t('pay.simulate_fail')); ?></button>
                </section>

                <aside class="card order-summary">
                    <h3><?php echo e(t('pay.to_pay')); ?></h3>
                    <?php foreach ($order['items'] as $item): ?>
                        <div class="summary-item">
                            <span><?php echo e(productName($item)); ?> <small>× <?php echo (int)$item['quantity']; ?> <?php echo e($item['unit'] ? unitShort($item['unit']) : ''); ?></small></span>
                            <span><?php echo formatPrice($item['price'] * $item['quantity']); ?></span>
                        </div>
                    <?php endforeach; ?>
                    <div class="summary-lines">
                        <div><span><?php echo e(t('common.subtotal')); ?></span><span><?php echo formatPrice($order['subtotal']); ?></span></div>
                        <div><span><?php echo e(t('common.delivery')); ?></span><span><?php echo (float)$order['delivery_fee'] == 0 ? e(t('common.free')) : formatPrice($order['delivery_fee']); ?></span></div>
                    </div>
                    <div class="summary-total">
                        <span><?php echo e(t('common.total')); ?></span>
                        <strong><?php echo $total; ?></strong>
                    </div>
                    <?php if ($byWeight): ?>
                        <p class="form-hint"><?php echo e(t('pay.weight_note')); ?></p>
                    <?php endif; ?>
                </aside>
            </div>
        <?php else: ?>
            <div class="success-container">
                <div class="success-hero">
                    <div class="success-icon is-muted" aria-hidden="true">?</div>
                    <h1><?php echo e(t('success.not_found')); ?></h1>
                    <p><?php echo e($order ? t('pay.err_driver') : t('success.not_found_text')); ?></p>
                </div>
                <div class="actions-row">
                    <a href="../index.php" class="btn btn-lg"><?php echo e(t('common.back_shop')); ?></a>
                </div>
            </div>
        <?php endif; ?>
    </main>

<?php renderFooter('../'); ?>

<?php if ($payable): ?>
    <script>
        const ORDER_ID = <?php echo (int)$order['id']; ?>;
        const $ = (id) => document.getElementById(id);
        const I18N = window.I18N || { strings: {} };
        const t = (key) => I18N.strings[key] ?? key;
        let busy = false;

        // ---------- Separadores (setas do teclado incluídas) ----------
        const tabs = [...document.querySelectorAll('.pay-tabs [role="tab"]')];
        const currentMethod = () => tabs.find(tab => tab.getAttribute('aria-selected') === 'true').id.replace('tab-', '');

        function selectTab(tab) {
            tabs.forEach(other => {
                const on = other === tab;
                other.setAttribute('aria-selected', String(on));
                other.tabIndex = on ? 0 : -1;
                $(other.getAttribute('aria-controls')).hidden = !on;
            });
            tab.focus();
        }
        tabs.forEach((tab, i) => {
            tab.addEventListener('click', () => selectTab(tab));
            tab.addEventListener('keydown', (e) => {
                const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
                if (step) selectTab(tabs[(i + step + tabs.length) % tabs.length]);
            });
        });

        // ---------- Enviar o resultado (simulado) ao servidor ----------
        async function sendPayment(method, outcome, button) {
            if (busy) return;
            busy = true;
            const label = button ? button.textContent : '';
            if (button) { button.disabled = true; button.textContent = t('pay_processing'); }
            try {
                const response = await fetch('../api/payment.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ order_id: ORDER_ID, method, outcome })
                });
                const result = await response.json();
                if (result.success && result.redirect) {
                    window.location.href = result.redirect;
                    return;
                }
                showAlert(result.declined ? 'warning' : 'error', result.message || t('connection'));
                // Já paga ou cancelada noutra janela: mostrar o estado atual
                if (response.status === 409) setTimeout(() => window.location.reload(), 2500);
            } catch (error) {
                console.error('Erro no pagamento:', error);
                showAlert('error', t('connection'));
            }
            busy = false;
            if (button) { button.disabled = false; button.textContent = label; }
            $('mbway-waiting').hidden = true;
        }

        // ---------- MB WAY: "aprovado na app" ao fim de 3 segundos ----------
        $('mbway-send').addEventListener('click', (e) => {
            const phone = $('mbway_phone').value.replace(/[^\d+]/g, '');
            if (!/^(\+351)?9[1236]\d{7}$/.test(phone)) {
                showAlert('error', t('pay_phone'));
                return;
            }
            const button = e.currentTarget;
            button.disabled = true;
            $('mbway-waiting').hidden = false;
            setTimeout(() => sendPayment('mbway', 'success', button), 3000);
        });

        // ---------- Multibanco ----------
        document.querySelector('[data-pay="multibanco"]').addEventListener('click', (e) => sendPayment('multibanco', 'success', e.currentTarget));

        // ---------- Cartão (validado só aqui) ----------
        function luhnOk(digits) {
            let sum = 0;
            [...digits].reverse().forEach((d, i) => {
                let n = Number(d);
                if (i % 2 === 1) { n *= 2; if (n > 9) n -= 9; }
                sum += n;
            });
            return digits.length >= 13 && digits.length <= 19 && sum % 10 === 0;
        }
        function expiryOk(value) {
            const m = /^(\d{2})\/(\d{2})$/.exec(value);
            if (!m || +m[1] < 1 || +m[1] > 12) return false;
            const endOfMonth = new Date(2000 + +m[2], +m[1], 1);   // 1.º dia do mês seguinte
            return endOfMonth > new Date();
        }

        $('card_number').addEventListener('input', (e) => {
            e.target.value = e.target.value.replace(/\D/g, '').slice(0, 19).replace(/(\d{4})(?=\d)/g, '$1 ');
        });
        $('card_expiry').addEventListener('input', (e) => {
            const d = e.target.value.replace(/\D/g, '').slice(0, 4);
            e.target.value = d.length > 2 ? d.slice(0, 2) + '/' + d.slice(2) : d;
        });
        $('card_cvc').addEventListener('input', (e) => { e.target.value = e.target.value.replace(/\D/g, '').slice(0, 4); });

        $('card-form').addEventListener('submit', (e) => {
            e.preventDefault();
            const errors = [];
            if (!luhnOk($('card_number').value.replace(/\D/g, ''))) errors.push(t('pay_card_number'));
            if (!expiryOk($('card_expiry').value)) errors.push(t('pay_card_expiry'));
            if (!/^\d{3,4}$/.test($('card_cvc').value)) errors.push(t('pay_card_cvc'));
            if (errors.length) {
                showAlert('error', errors.join(' · '));
                return;
            }
            // Ao servidor só vai o método: nunca o número do cartão
            sendPayment('cartao', 'success', e.submitter);
            $('card-form').reset();
        });

        // ---------- Simular recusa (no método aberto) ----------
        $('simulate-fail').addEventListener('click', (e) => sendPayment(currentMethod(), 'fail', e.currentTarget));

        function showAlert(type, message) {
            const container = $('alert-container');
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type}`;
            const span = document.createElement('span');
            span.textContent = message;
            const close = document.createElement('button');
            close.className = 'alert-close';
            close.setAttribute('aria-label', t('close'));
            close.textContent = '×';
            close.onclick = () => alertDiv.remove();
            alertDiv.append(span, close);
            container.innerHTML = '';
            container.appendChild(alertDiv);
            setTimeout(() => alertDiv.remove(), 7000);
        }
    </script>
<?php endif; ?>
</body>
</html>
