<?php

// Copie este ficheiro para config.local.php e preencha com os seus dados.
// O config.local.php está no .gitignore: as passwords nunca vão para o GitHub.

return [
    'db_host' => 'localhost',
    'db_name' => 'mercearia_online',
    'db_user' => 'mercearia',
    'db_pass' => 'mude-esta-password',

    // ---- Emails das encomendas ----
    // 'log'  -> grava os emails em logs/mail/*.eml em vez de os enviar (por omissão)
    // 'smtp' -> envia pelo servidor SMTP abaixo
    // 'mail' -> usa a função mail() do PHP
    // 'off'  -> não envia emails
    'mail_driver'    => 'log',
    'mail_from'      => 'encomendas@mercearia-online.pt',  // remetente (tem de ser aceite pelo SMTP)
    'mail_from_name' => 'Mercearia Online',
    'mail_admin_to'  => 'encomendas@mercearia-online.pt',  // quem recebe o aviso de nova encomenda
    'site_url'       => 'http://localhost:8000',           // usado no link para o painel

    'smtp_host'   => 'smtp.exemplo.pt',
    'smtp_port'   => 587,
    'smtp_secure' => 'tls',        // 'tls' (porta 587), 'ssl' (porta 465) ou '' (sem encriptação)
    'smtp_user'   => 'utilizador',
    'smtp_pass'   => 'password-ou-chave-de-app',

    // ---- Pagamento online ----
    // 'simulado' -> ecrã de pagamento de demonstração (MB WAY, Multibanco, cartão); nada é cobrado
    'payment_driver' => 'simulado',
];
