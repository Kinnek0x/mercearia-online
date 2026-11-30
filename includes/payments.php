<?php

// =========================================================
// Pagamento online
//
// O fornecedor escolhe-se em config/config.local.php ('payment_driver'):
//   'simulado' -> (por omissão) ecrã de pagamento da própria loja, em modo de demonstração:
//                 MB WAY, Multibanco e cartão a fingir. Nenhum dinheiro é cobrado.
// Para ligar a um fornecedor real (Stripe, Eupago, ifthenpay...), acrescenta-se aqui outro
// driver: a encomenda e os estados (pendente -> pago / falhado) ficam iguais.
//
// Estados do pagamento (coluna payment_status):
//   na_entrega -> o cliente paga ao estafeta
//   pendente   -> escolheu pagar online e ainda não pagou
//   pago       -> pagamento confirmado (paid_at tem a data)
//   falhado    -> a última tentativa falhou; pode tentar outra vez
// =========================================================

define('ONLINE_PAYMENT_METHODS', ['mbway', 'multibanco', 'cartao']);

// Entidade fictícia usada nas referências Multibanco simuladas
define('SIMULATED_MB_ENTITY', '12345');


function paymentConfig(): array {
    static $config = null;
    if ($config !== null) return $config;

    $file = ROOT_DIR . '/config/config.local.php';
    $local = is_file($file) ? require $file : [];
    $driver = $local['payment_driver'] ?? (getenv('PAYMENT_DRIVER') ?: 'simulado');

    return $config = ['driver' => $driver];
}


// Referência Multibanco a fingir, sempre a mesma para a mesma encomenda:
// 8 dígitos com o número da encomenda + 1 dígito de controlo.
function simulatedMultibancoRef(int $orderId, float $total): array {
    $base = str_pad((string)($orderId % 100000000), 8, '0', STR_PAD_LEFT);
    $sum = 0;
    foreach (str_split($base) as $i => $digit) {
        $sum += (int)$digit * ($i + 2);
    }
    $digits = $base . ($sum % 10);

    return [
        'entity'    => SIMULATED_MB_ENTITY,
        'reference' => implode(' ', str_split($digits, 3)),
        'amount'    => round($total, 2),
    ];
}


// Pagamento confirmado. Devolve true ou uma mensagem de erro (no idioma atual).
function markOrderPaid(int $orderId, string $method) {
    return setPaymentResult($orderId, $method, 'pago');
}

// Tentativa de pagamento falhada. Devolve true ou uma mensagem de erro.
function markOrderPaymentFailed(int $orderId, string $method) {
    return setPaymentResult($orderId, $method, 'falhado');
}


function setPaymentResult(int $orderId, string $method, string $result) {
    if (!in_array($method, ONLINE_PAYMENT_METHODS, true)) {
        return t('pay.err_method');
    }

    try {
        $db = Database::getConnection();
        $db->beginTransaction();

        // FOR UPDATE: dois pedidos ao mesmo tempo (duplo clique) não pagam duas vezes
        $stmt = $db->prepare("SELECT id, total, status, payment_status FROM orders WHERE id = ? FOR UPDATE");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        $error = null;
        if (!$order) {
            $error = t('pay.err_not_found');
        } elseif ($order['status'] === 'cancelada') {
            $error = t('pay.err_cancelled');
        } elseif ($order['payment_status'] === 'pago') {
            $error = t('pay.err_already_paid');
        } elseif (!in_array($order['payment_status'], ['pendente', 'falhado'], true)) {
            $error = t('pay.err_not_online');
        }
        if ($error) {
            $db->rollBack();
            return $error;
        }

        $ref = null;
        if ($method === 'multibanco') {
            $ref = simulatedMultibancoRef($orderId, (float)$order['total'])['reference'];
        }

        $db->prepare(
            "UPDATE orders SET payment_method = ?, payment_status = ?, payment_ref = ?,
                               paid_at = " . ($result === 'pago' ? 'NOW()' : 'NULL') . "
             WHERE id = ?"
        )->execute([$method, $result, $ref, $orderId]);

        $db->commit();
        return true;

    } catch (Exception $e) {
        Database::rollback();
        error_log('Erro ao registar o pagamento: ' . $e->getMessage());
        return t('api.server_error');
    }
}


// Nome do método, no idioma atual ("MB WAY", "Multibanco", "Cartão")
function paymentMethodName(?string $method): string {
    return $method ? t('pay.method.' . $method) : '';
}

// Texto do estado do pagamento, no idioma atual ("Pago com MB WAY", "Por pagar"...)
function paymentLabel(array $order): string {
    $status = $order['payment_status'] ?? 'na_entrega';
    if ($status === 'pago') {
        return t('pay.label.pago', ['method' => paymentMethodName($order['payment_method'] ?? null)]);
    }
    return t('pay.label.' . $status);
}
