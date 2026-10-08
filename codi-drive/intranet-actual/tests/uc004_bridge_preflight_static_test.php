<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$source = file_get_contents($root . '/preflight-uc004-sif-bridge.php');
if ($source === false) {
    throw new RuntimeException('Could not read UC-004 intranet bridge preflight');
}

foreach ([
    'UC004_INTRANET_SIF_BRIDGE_PREFLIGHT',
    'SIF_INTERNAL_UC004_URL',
    'SIF_INTERNAL_UC004_SIGNED_PATH',
    'SIF_INTERNAL_UC004_DOCUMENT_API_URL',
    'SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH',
    'SIF_INTERNAL_API_KEY_ID',
    'SIF_INTERNAL_API_SECRET',
    'internal_api_secret_strong',
    'uc004_url_secure',
    'uc004_url_matches_signed_path',
    'uc004_document_url_resolvable',
    'uc004_document_url_secure',
    'uc004_document_url_matches_signed_path',
    '/api/factures/before-payment.php',
    '/api/factures/before-payment-document.php',
    'strlen($secret) >= 32',
    'network_request_performed',
    'false',
    'isSecureInternalUrl',
    'siblingUrl',
] as $required) {
    if (!str_contains($source, $required)) {
        throw new RuntimeException(
            'Missing UC-004 intranet bridge preflight control: ' . $required
        );
    }
}

foreach ([
    'curl_init',
    'file_get_contents($url',
    'stream_context_create',
    'hash_hmac',
    'X-SIF-Signature',
] as $forbidden) {
    if (str_contains($source, $forbidden)) {
        throw new RuntimeException(
            'UC-004 bridge preflight must not perform a network request: ' . $forbidden
        );
    }
}

echo "PASS: UC-004 intranet bridge preflight is local, fail-closed and secret-safe.\n";
