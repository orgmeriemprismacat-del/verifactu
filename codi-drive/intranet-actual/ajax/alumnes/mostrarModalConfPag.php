<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

http_response_code(410);
echo json_encode([
    'ok' => false,
    'error' => 'La confirmació legacy de pagaments està retirada. Utilitza l’espai econòmic SIF de /alumnes/pagaments/.',
    'resolution' => 'LEGACY_PAYMENT_CONFIRMATION_RETIRED',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
