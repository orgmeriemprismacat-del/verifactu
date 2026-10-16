<?php

declare(strict_types=1);

/** Early guard test only: no authentication, DB, HMAC or PAY server. */
$endpoint = dirname(__DIR__) . '/public/api/novice-promotion/summary.php';
$passes = 0;
$messages = [];
foreach ([
    ['disabled POST', '0', 'POST', 503, 'NOVICE_PROMOTION_READ_DISABLED'],
    ['disabled GET', '0', 'GET', 503, 'NOVICE_PROMOTION_READ_DISABLED'],
    ['enabled GET', '1', 'GET', 405, 'METHOD_NOT_ALLOWED'],
    ['enabled PUT', '1', 'PUT', 405, 'METHOD_NOT_ALLOWED'],
] as [$label, $flag, $method, $status, $code]) {
    putenv('SIF_NOVICE_PROMOTION_READ_ENABLED=' . $flag);
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SESSION = ['uc111_sentinel' => true];
    http_response_code(200);
    ob_start();
    include $endpoint;
    $result = json_decode((string) ob_get_clean(), true);
    if (http_response_code() !== $status
        || ($result['error'] ?? null) !== $code
        || ($result['ok'] ?? null) !== false
        || $_SESSION !== ['uc111_sentinel' => true]
        || session_status() === PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Failed UC111 summary API boundary: ' . $label);
    }
    $messages[] = "[PASS] {$label}: {$status}";
    $passes++;
}
$source = file_get_contents($endpoint);
if (!is_string($source)
    || !str_contains($source, "InternalApiAuthenticator")
    || !str_contains($source, "'/api/novice-promotion/summary.php'")
    || !str_contains($source, "['manage_roles']")
    || !str_contains($source, "'summary_by_identity'")
    || str_contains($source, 'ConnectionFactory::makeLegacy')) {
    throw new RuntimeException('UC111 summary API security contract drift.');
}
$messages[] = '[PASS] signed actor, role policy and no legacy DB';
$passes++;
echo implode(PHP_EOL, $messages), PHP_EOL;
echo "UC111 SIF summary API (offline): {$passes} PASS / 0 FAIL; signed MySQL/HTTP NO EXECUTATS\n";
