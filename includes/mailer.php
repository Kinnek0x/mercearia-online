<?php

// =========================================================
// Envio de emails, sem bibliotecas externas.
//
// O modo de envio escolhe-se em config/config.local.php ('mail_driver'):
//   'log'  -> (por omissão) grava cada email em logs/mail/ como ficheiro .eml,
//             que abre em qualquer programa de email. Ideal para desenvolvimento.
//   'smtp' -> envia por um servidor SMTP (Gmail, Brevo, Mailtrap, o do alojamento...)
//   'mail' -> usa a função mail() do PHP (precisa de um sendmail configurado)
//   'off'  -> não envia nada
// =========================================================

function mailConfig(): array {
    static $config = null;
    if ($config !== null) return $config;

    $file = ROOT_DIR . '/config/config.local.php';
    $local = is_file($file) ? require $file : [];
    $get = fn(string $key, $default) => $local[$key] ?? (getenv(strtoupper($key)) ?: $default);

    return $config = [
        'driver'     => $get('mail_driver', 'log'),
        'from'       => $get('mail_from', STORE_EMAIL),
        'from_name'  => $get('mail_from_name', STORE_NAME),
        'admin_to'   => $get('mail_admin_to', STORE_EMAIL),
        'site_url'   => rtrim((string)$get('site_url', ''), '/'),
        'smtp_host'  => $get('smtp_host', ''),
        'smtp_port'  => (int)$get('smtp_port', 587),
        'smtp_user'  => $get('smtp_user', ''),
        'smtp_pass'  => $get('smtp_pass', ''),
        'smtp_secure'=> $get('smtp_secure', 'tls'),   // 'tls' (STARTTLS, porta 587), 'ssl' (porta 465) ou ''
    ];
}


// Enviar um email com versão HTML e versão em texto simples.
// Devolve true/false; os erros ficam no log do PHP e nunca interrompem quem chama.
// $replyTo: para onde vão as respostas (por omissão, o email da loja).
function sendMail(string $to, string $toName, string $subject, string $html, string $text,
                  string $replyTo = '', string $replyToName = ''): bool {
    $cfg = mailConfig();
    if ($cfg['driver'] === 'off') return true;

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log("Email não enviado: endereço inválido ($to)");
        return false;
    }

    try {
        if (!filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            [$replyTo, $replyToName] = [STORE_EMAIL, STORE_NAME];
        }
        $message = buildMimeMessage($cfg, $to, $toName, $subject, $html, $text, $replyTo, $replyToName);

        switch ($cfg['driver']) {
            case 'smtp': return smtpSend($cfg, $to, $message);
            case 'mail': return phpMailSend($message, $to, $subject, $cfg);
            default:     return logMail($message, $to, $subject);
        }
    } catch (Throwable $e) {
        error_log('Erro ao enviar email: ' . $e->getMessage());
        return false;
    }
}


// "Nome" <email> com o nome codificado (acentos) e sem quebras de linha (evita injeção de cabeçalhos)
function mailAddress(string $email, string $name = ''): string {
    $email = str_replace(["\r", "\n"], '', $email);
    $name = trim(str_replace(["\r", "\n", '"'], ' ', $name));
    return $name === '' ? "<$email>" : mb_encode_mimeheader($name, 'UTF-8', 'B') . " <$email>";
}


// Mensagem MIME completa (cabeçalhos + corpo multipart/alternative)
function buildMimeMessage(array $cfg, string $to, string $toName, string $subject, string $html, string $text,
                          string $replyTo, string $replyToName): string {
    $boundary = 'b_' . bin2hex(random_bytes(12));
    $domain = substr(strrchr($cfg['from'], '@') ?: '@localhost', 1);
    $subject = str_replace(["\r", "\n"], ' ', $subject);

    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: ' . mailAddress($cfg['from'], $cfg['from_name']),
        'To: ' . mailAddress($to, $toName),
        'Reply-To: ' . mailAddress($replyTo, $replyToName),
        'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'B'),
        'Message-ID: <' . bin2hex(random_bytes(16)) . "@$domain>",
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"$boundary\"",
    ];

    $part = fn(string $type, string $body) =>
        "--$boundary\r\n"
        . "Content-Type: $type; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($body), 76, "\r\n");

    return implode("\r\n", $headers) . "\r\n\r\n"
        . $part('text/plain', $text)
        . $part('text/html', $html)
        . "--$boundary--\r\n";
}


// Modo 'log': guarda o email em logs/mail/ (a pasta logs/ está bloqueada ao público)
function logMail(string $message, string $to, string $subject): bool {
    $dir = ROOT_DIR . '/logs/mail/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) return false;

    $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $subject) ?: 'email'));
    $file = $dir . date('Ymd-His') . '-' . substr(trim($slug, '-'), 0, 50) . '-' . bin2hex(random_bytes(3)) . '.eml';
    return file_put_contents($file, $message, LOCK_EX) !== false;
}


// Modo 'mail': separa cabeçalhos e corpo para a função mail() do PHP
function phpMailSend(string $message, string $to, string $subject, array $cfg): bool {
    [$head, $body] = explode("\r\n\r\n", $message, 2);
    // To: e Subject: são passados à parte pela própria mail()
    $head = preg_replace('/^(To|Subject): .*\r\n/m', '', $head . "\r\n");
    return mail($to, mb_encode_mimeheader($subject, 'UTF-8', 'B'), $body, rtrim($head), '-f' . $cfg['from']);
}


// Modo 'smtp': cliente SMTP mínimo (EHLO, STARTTLS, AUTH LOGIN, DATA)
function smtpSend(array $cfg, string $to, string $message): bool {
    if ($cfg['smtp_host'] === '') {
        throw new RuntimeException('smtp_host não configurado');
    }

    $remote = ($cfg['smtp_secure'] === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['smtp_host'] . ':' . $cfg['smtp_port'];
    $socket = stream_socket_client($remote, $errno, $errstr, 10);
    if (!$socket) {
        throw new RuntimeException("Ligação SMTP falhou: $errstr ($errno)");
    }
    stream_set_timeout($socket, 15);

    // Ler a resposta (pode ter várias linhas "250-...") e confirmar o código esperado
    $expect = function (array $codes) use ($socket): string {
        $reply = '';
        while (($line = fgets($socket, 1024)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        if (!in_array((int)substr($reply, 0, 3), $codes, true)) {
            throw new RuntimeException('SMTP: resposta inesperada: ' . trim($reply));
        }
        return $reply;
    };
    $send = function (string $command, array $codes) use ($socket, $expect): string {
        fwrite($socket, $command . "\r\n");
        return $expect($codes);
    };

    try {
        $host = gethostname() ?: 'localhost';
        $expect([220]);
        $send("EHLO $host", [250]);

        if ($cfg['smtp_secure'] === 'tls') {
            $send('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new RuntimeException('SMTP: não foi possível ativar o TLS');
            }
            $send("EHLO $host", [250]);
        }

        if ($cfg['smtp_user'] !== '') {
            $send('AUTH LOGIN', [334]);
            $send(base64_encode($cfg['smtp_user']), [334]);
            $send(base64_encode($cfg['smtp_pass']), [235]);
        }

        $send('MAIL FROM:<' . $cfg['from'] . '>', [250]);
        $send("RCPT TO:<$to>", [250, 251]);
        $send('DATA', [354]);

        // Linhas que começam por "." têm de ser duplicadas (dot-stuffing)
        $data = preg_replace('/^\./m', '..', $message);
        $send(rtrim($data, "\r\n") . "\r\n.", [250]);
        // O email já foi aceite: um erro no QUIT não conta como falha
        try { $send('QUIT', [221]); } catch (RuntimeException $e) {}
        return true;
    } finally {
        fclose($socket);
    }
}
