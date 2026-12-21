<?php

return [
    'access_digest' => env('BETA_ACCESS_DIGEST'),
    'mail_recipients' => array_values(array_filter(array_map('trim', explode(',', strtolower((string) env('BETA_MAIL_RECIPIENTS', '')))))),
    'sender_domain' => strtolower(trim((string) env('BETA_SENDER_DOMAIN', ''))),
];
