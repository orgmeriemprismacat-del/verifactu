<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$tested = 0;
foreach (['sif-registres-aeat.php', 'ajax/sif/sifAeat.php'] as $entry) {
    foreach (['GET', 'POST', 'PUT', 'HEAD'] as $method) {
        $_SERVER['REQUEST_METHOD'] = $method;
        http_response_code(200);
        ob_start();
        require $root . '/' . $entry;
        $result = json_decode((string) ob_get_clean(), true);
        if (http_response_code() !== 503 || ($result['ok'] ?? null) !== false
            || ($result['error_code'] ?? '') !== 'UC009_PANEL_PENDING_CUTOVER') {
            throw new RuntimeException($entry . ' ' . $method . ' escaped cutover barrier');
        }
        ++$tested;
    }
}
echo "UC009 disabled entries: {$tested} PASS / 0 FAIL; no session, HTTP or SQL\n";
