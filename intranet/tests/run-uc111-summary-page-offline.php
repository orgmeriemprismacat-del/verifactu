<?php

declare(strict_types=1);

/**
 * No PHP DB, session, HTTP or SIF connections. Test early-disabled perimeter.
 * php intranet/tests/run-uc111-summary-page-offline.php
 */
$root = dirname(__DIR__);
$page = $root . '/alumnes-promocio-docent-novell.php';
$js = $root . '/js/alumnes-mostrar-alumne-uc111.js';
if (!is_file($page) || !is_file($js)) {
    throw new RuntimeException('Missing UC111 standalone page or JS.');
}
$pass = 0;
$messages = [];
foreach ([
    ['disabled GET', '0', 'GET', 404],
    ['disabled POST', '0', 'POST', 404],
    ['enabled POST', '1', 'POST', 405],
] as [$label, $flag, $method, $expected]) {
    putenv('SIF_NOVICE_PROMOTION_UI_ENABLED=' . $flag);
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SESSION = ['unchanged' => true];
    http_response_code(200);
    ob_start();
    include $page;
    $response = (string) ob_get_clean();
    if (http_response_code() !== $expected || $_SESSION !== ['unchanged' => true]
        || session_status() === PHP_SESSION_ACTIVE || $response === '') {
        throw new RuntimeException('UC111 summary page boundary failed: ' . $label);
    }
    $messages[] = "[PASS] {$label}: {$expected} before session/SQL/SIF";
    $pass++;
}
$source = file_get_contents($page);
$jsSource = file_get_contents($js);
if (!is_string($source) || !is_string($jsSource)
    || !str_contains($source, "LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/')")
    || !str_contains($source, "csrf-token-alumnes-lifecycle")
    || !str_contains($source, "id=\"uc111-promotion-lookup\"")
    || !str_contains($source, 'frame-ancestors')
    || str_contains($source, 'mostrarMain.php')
    || !str_contains($jsSource, "'submit.uc111'")
    || !str_contains($jsSource, "'ajaxComplete.uc111'")
    || !str_contains($jsSource, 'escapeHtml(value)')
) {
    throw new RuntimeException('Standalone UC111 read contract drift.');
}
$messages[] = "[PASS] canonical read auth, CSRF, UI hook, escaping and no legacy dispatcher";
$pass++;
echo implode(PHP_EOL, $messages), PHP_EOL;
echo "UC111 standalone staff summary: {$pass} PASS / 0 FAIL; MySQL/HTTP/browser NO EXECUTATS\n";
