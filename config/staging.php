<?php

return [
    'access_digest' => env('BETA_ACCESS_DIGEST'),
    'allow_account_mail' => env('BETA_ALLOW_ACCOUNT_MAIL', false) === true,
    'mail_recipients' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('BETA_MAIL_RECIPIENTS', '')))))),
    'sender_domain' => strtolower(trim((string) env('APP_ENV') === 'production' ? 'iskolink.abrdns.com' : env('BETA_SENDER_DOMAIN', ''))),
];
