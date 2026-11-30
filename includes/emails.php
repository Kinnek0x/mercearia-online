<?php

// =========================================================
// Emails das encomendas
//   - cliente: encomenda recebida e cada mudança de estado (no idioma em que comprou)
//   - loja:    aviso de nova encomenda (em português)
// Os textos estão em includes/lang/*.php (chaves "mail.*").
// =========================================================

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/payments.php';


// Nova encomenda: confirmação ao cliente + aviso à loja
function notifyNewOrder(int $orderId): void {
    $order = getOrderWithItems($orderId);
    if (!$order) return;

    withLang($order['lang'] ?? DEFAULT_LANG, function () use ($order) {
        $intro = t('mail.received.text', [
            'id'       => $order['id'],
            'estimate' => storeText('DELIVERY_ESTIMATE'),
        ]);
        sendMail(
            $order['email'],
            $order['customer_name'],
            t('mail.received.subject', ['id' => $order['id'], 'store' => STORE_NAME]),
            ...renderOrderEmail($order, t('mail.received.title', ['name' => firstName($order['customer_name'])]), $intro, true)
        );
    });

    withLang('pt', function () use ($order) {
        $cfg = mailConfig();
        $intro = 'Chegou uma nova encomenda. Ligue ao cliente para a confirmar.';
        if ($cfg['site_url']) {
            $intro .= ' Painel: ' . $cfg['site_url'] . '/admin/dashboard.php';
        }
        [$html, $text] = renderOrderEmail($order, 'Nova encomenda #' . $order['id'], $intro, true, true);
        sendMail(
            $cfg['admin_to'],
            STORE_NAME,
            'Nova encomenda #' . $order['id'] . ' — ' . formatPrice($order['total']) . ' — ' . $order['customer_name'],
            $html,
            $text,
            $order['email'],            // "Responder" escreve ao cliente
            $order['customer_name']
        );
    });
}


// Mudança de estado feita no painel: avisa o cliente
function notifyStatusChange(int $orderId): void {
    $order = getOrderWithItems($orderId);
    if (!$order || !in_array($order['status'], ['confirmada', 'enviada', 'entregue', 'cancelada'], true)) return;

    withLang($order['lang'] ?? DEFAULT_LANG, function () use ($order) {
        $key = 'mail.' . $order['status'];
        $paid = ($order['payment_status'] ?? '') === 'pago';
        $params = [
            'id'       => $order['id'],
            'name'     => firstName($order['customer_name']),
            'estimate' => storeText('DELIVERY_ESTIMATE'),
            'total'    => formatPrice($order['total']),
            'phone'    => STORE_PHONE,
            'store'    => STORE_NAME,
        ];
        sendMail(
            $order['email'],
            $order['customer_name'],
            t("$key.subject", $params),
            // O resumo dos produtos só faz sentido enquanto a encomenda não foi entregue
            // "Em entrega": quem já pagou online não tem de ter o dinheiro à mão
            ...renderOrderEmail($order, t("$key.title", $params),
                t($paid && $order['status'] === 'enviada' ? "$key.text_paid" : "$key.text", $params),
                $order['status'] !== 'entregue')
        );
    });
}


function firstName(string $name): string {
    return explode(' ', trim($name))[0] ?: $name;
}


// Devolve [html, texto] de um email de encomenda, no idioma atual
function renderOrderEmail(array $order, string $title, string $intro, bool $withSummary, bool $forStore = false): array {
    $ink = '#2a2622'; $muted = '#6a5d52'; $line = '#e2d9c9'; $brand = '#7a4a2c';

    $rows = '';
    $textRows = '';
    foreach ($order['items'] as $item) {
        // "Maçãs × 2 kg", mas "Pão × 3" (a unidade "un" não acrescenta nada)
        $unit = (string)($item['unit'] ?? '');
        $name = productName($item) . ' × ' . (int)$item['quantity'] . ($unit !== '' && $unit !== 'un' ? ' ' . unitShort($unit) : '');
        $price = formatPrice($item['price'] * $item['quantity']);
        $rows .= '<tr><td style="padding:8px 0;border-bottom:1px solid ' . $line . '">' . e($name) . '</td>'
               . '<td style="padding:8px 0;border-bottom:1px solid ' . $line . ';text-align:right;white-space:nowrap">' . e($price) . '</td></tr>';
        $textRows .= "  $name — $price\n";
    }

    $delivery = (float)$order['delivery_fee'] > 0 ? formatPrice($order['delivery_fee']) : t('common.free');
    $address = $order['address'] . "\n" . $order['postal_code'] . ' ' . $order['city'];

    // O email da loja fala com a loja, não com o cliente
    $summaryTitle = $forStore ? 'Produtos' : t('mail.summary');
    $paidWith     = paymentMethodName($order['payment_method'] ?? null);
    $isPaid       = ($order['payment_status'] ?? '') === 'pago';
    if ($forStore) {
        $paymentLine = $isPaid ? "Pago online com $paidWith (modo de demonstração)." : 'O cliente paga na entrega (dinheiro ou MB WAY).';
    } else {
        $paymentLine = $isPaid ? t('mail.payment_paid', ['method' => $paidWith]) : t('mail.payment');
    }
    $helpLine     = $forStore ? 'Responder a este email escreve diretamente ao cliente.' : t('mail.help', ['phone' => STORE_PHONE]);

    $summaryHtml = '';
    $summaryText = '';
    if ($withSummary) {
        $summaryHtml = '
          <h2 style="font-family:Georgia,serif;font-weight:normal;font-size:20px;margin:28px 0 8px">' . e($summaryTitle) . '</h2>
          <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:15px">' . $rows . '
            <tr><td style="padding:10px 0 2px;color:' . $muted . '">' . e(t('common.subtotal')) . '</td><td style="padding:10px 0 2px;text-align:right;color:' . $muted . '">' . e(formatPrice($order['subtotal'])) . '</td></tr>
            <tr><td style="padding:2px 0;color:' . $muted . '">' . e(t('common.delivery')) . '</td><td style="padding:2px 0;text-align:right;color:' . $muted . '">' . e($delivery) . '</td></tr>
            <tr><td style="padding:10px 0;font-weight:bold">' . e(t('common.total')) . '</td><td style="padding:10px 0;text-align:right;font-family:Georgia,serif;font-size:22px">' . e(formatPrice($order['total'])) . '</td></tr>
          </table>
          <p style="margin:6px 0 0;color:' . $muted . ';font-size:14px">' . e($paymentLine) . '</p>
          <h2 style="font-family:Georgia,serif;font-weight:normal;font-size:20px;margin:28px 0 8px">' . e(t('mail.address')) . '</h2>
          <p style="margin:0;line-height:1.6">' . nl2br(e($address)) . '</p>';

        $summaryText = "\n" . $summaryTitle . ":\n" . $textRows
            . '  ' . t('common.subtotal') . ': ' . formatPrice($order['subtotal']) . "\n"
            . '  ' . t('common.delivery') . ": $delivery\n"
            . '  ' . t('common.total') . ': ' . formatPrice($order['total']) . "\n"
            . $paymentLine . "\n\n"
            . t('mail.address') . ":\n$address\n";

        if ($forStore) {
            $contact = $order['customer_name'] . "\n" . formatPhone($order['phone']) . "\n" . $order['email'];
            $notes = trim((string)$order['notes']);
            $summaryHtml .= '
              <h2 style="font-family:Georgia,serif;font-weight:normal;font-size:20px;margin:28px 0 8px">Cliente</h2>
              <p style="margin:0;line-height:1.6">' . nl2br(e($contact)) . '</p>'
              . ($notes !== '' ? '<p style="margin:12px 0 0;padding:12px 14px;background:#f7f3ec;border-radius:6px"><strong>Observações:</strong> ' . e($notes) . '</p>' : '');
            $summaryText .= "\nCliente:\n$contact\n" . ($notes !== '' ? "\nObservações: $notes\n" : '');
        }
    }

    $footer = STORE_NAME . ' · ' . STORE_PHONE . ' · ' . STORE_EMAIL;

    $html = '<!DOCTYPE html>
<html lang="' . e(htmlLang()) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"><title>' . e($title) . '</title></head>
<body style="margin:0;padding:0;background:#f7f3ec;color:' . $ink . ';font-family:-apple-system,\'Segoe UI\',Roboto,Arial,sans-serif">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f7f3ec"><tr><td align="center" style="padding:28px 12px">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px">
      <tr><td style="padding:0 4px 16px;font-family:Georgia,serif;font-size:22px;color:' . $ink . '">' . e(STORE_NAME) . '</td></tr>
      <tr><td style="background:#fffdf9;border:1px solid ' . $line . ';border-radius:10px;padding:32px 28px">
        <h1 style="font-family:Georgia,serif;font-weight:normal;font-size:28px;line-height:1.2;margin:0 0 14px;color:' . $ink . '">' . e($title) . '</h1>
        <p style="margin:0;font-size:16px;line-height:1.6;color:' . $ink . '">' . e($intro) . '</p>'
        . $summaryHtml . '
      </td></tr>
      <tr><td style="padding:18px 4px;font-size:13px;line-height:1.6;color:' . $muted . '">
        ' . e($helpLine) . '<br>
        <span style="color:' . $brand . '">' . e($footer) . '</span>
      </td></tr>
    </table>
  </td></tr></table>
</body></html>';

    $text = "$title\n\n$intro\n$summaryText\n--\n$helpLine\n$footer\n";

    return [$html, $text];
}


// Enviar os emails depois de responder ao browser: o cliente não fica à espera
// do servidor de email (com PHP-FPM a resposta sai logo; com o "php -S" sai no fim).
// Um erro no envio nunca afeta a encomenda, que já está gravada.
function sendAfterResponse(callable $send): void {
    register_shutdown_function(function () use ($send) {
        if (function_exists('fastcgi_finish_request')) {
            session_write_close();
            fastcgi_finish_request();
        }
        try {
            $send();
        } catch (Throwable $e) {
            error_log('Erro nos emails da encomenda: ' . $e->getMessage());
        }
    });
}
