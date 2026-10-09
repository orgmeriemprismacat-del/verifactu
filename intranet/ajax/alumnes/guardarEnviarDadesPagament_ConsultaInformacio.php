<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
http_response_code(410);

echo json_encode([
    'ok' => false,
    'error' => 'Mutació legacy de pagaments retirada. Utilitza el workspace SIF de /alumnes/pagaments/.',
    'route' => '/alumnes/pagaments/',
    'mutation_performed' => false,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
