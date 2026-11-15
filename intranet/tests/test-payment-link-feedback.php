<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetPaymentLinkFailure.php';

$examples = [
    ['SIF internal API is not configured', 'SIF_PREVIEW', 'SIF_CLIENT_CONFIG'],
    ['Unexpected signed payment link block path', 'SIF_PREVIEW', 'SIF_CLIENT_CONFIG'],
    ['Payment link block URL must use the configured SIF endpoint', 'SIF_PREVIEW', 'SIF_CLIENT_CONFIG'],
    ['Could not reach SIF internal API: synthetic network error', 'SIF_BLOCK', 'SIF_TRANSPORT'],
    ['Invalid SIF internal API response', 'SIF_PREVIEW', 'SIF_RESPONSE_INVALID'],
    ['Preparació del deute de baixes desactivada', 'INTRA_VALIDATION', 'FEATURE_DISABLED'],
    ['synthetic unknown SIF error', 'SIF_BLOCK', 'SIF_ACTION_UNAVAILABLE'],
    ['synthetic unknown INTRA error', 'INTRA_AUTHORIZATION', 'INTRANET_RUNTIME_UNAVAILABLE'],
];
$reference = 'aabbccddeeff0011';
foreach ($examples as [$message, $stage, $expected]) {
    $error = new RuntimeException($message);
    $actual = IntranetPaymentLinkFailure::reason($error, $stage);
    if ($actual !== $expected) throw new RuntimeException('Unexpected category: ' . $actual);
    $public = IntranetPaymentLinkFailure::publicMessage($actual, $reference);
    if (!str_contains($public, $reference)
        || !str_contains($public, 'suport.informatic@prisma.cat')
        || str_contains($public, $message)
        || str_contains($public, 'synthetic')) {
        throw new RuntimeException('Unsafe or incomplete public error');
    }
}
echo 'INTRA_PAYMENT_LINK_FAILURE_PURE PASS: ' . count($examples) . ' categories' . PHP_EOL;
