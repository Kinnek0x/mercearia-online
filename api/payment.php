<?php

// API de pagamento online (modo simulado)
//   POST { order_id, method: 'mbway'|'multibanco'|'cartao', outcome: 'success'|'fail' }
//
// Os dados do cartão nunca chegam aqui: são verificados só no browser.
// Só a sessão que criou a encomenda a pode pagar.

require_once '../includes/functions.php';
require_once '../includes/emails.php';
require_once '../includes/payments.php';
start_session_safe();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método não permitido'], 405);
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    $orderId = (int)($input['order_id'] ?? 0);
    $method  = (string)($input['method'] ?? '');
    $outcome = (string)($input['outcome'] ?? '');

    if (!in_array($orderId, $_SESSION['my_orders'] ?? [], true)) {
        jsonResponse(['success' => false, 'message' => t('pay.err_not_found')], 403);
    }
    if (paymentConfig()['driver'] !== 'simulado') {
        jsonResponse(['success' => false, 'message' => t('pay.err_driver')], 400);
    }
    if (!in_array($method, ONLINE_PAYMENT_METHODS, true) || !in_array($outcome, ['success', 'fail'], true)) {
        jsonResponse(['success' => false, 'message' => t('pay.err_method')], 400);
    }

    if ($outcome === 'fail') {
        $result = markOrderPaymentFailed($orderId, $method);
        if ($result !== true) {
            jsonResponse(['success' => false, 'message' => $result], 409);
        }
        jsonResponse(['success' => false, 'declined' => true, 'message' => t('pay.failed')]);
    }

    $result = markOrderPaid($orderId, $method);
    if ($result !== true) {
        jsonResponse(['success' => false, 'message' => $result], 409);
    }

    // Só agora a encomenda conta: confirmação ao cliente e aviso à loja
    sendAfterResponse(fn() => notifyNewOrder($orderId));

    jsonResponse([
        'success'  => true,
        'message'  => t('pay.ok'),
        'redirect' => 'success.php?order_id=' . $orderId,
    ]);

} catch (Exception $e) {
    error_log('API Payment Error: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => t('api.server_error')], 500);
}
