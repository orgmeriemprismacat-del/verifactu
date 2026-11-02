<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// A warning from a legacy include, upload or SMTP path must fail the test.
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});
$passed = 0;
$failed = 0;
ob_start(); // Prevent output from interfering with subsequent header calls.
foreach (['GET', 'POST', 'PUT', 'DELETE', 'HEAD'] as $method) {
    try {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = ['codiCurs' => '../not-a-course', 'documentacio' => ['invalid']];
        $_FILES = ['file' => ['name' => 'untrusted.php', 'tmp_name' => '/nonexistent/uc111-upload', 'error' => 0]];
        $before = get_included_files();
        $level = ob_get_level();
        ob_start();
        try {
            require dirname(__DIR__) . '/public/ajax/enviarImatgeSocRecentTitulat.php';
            $body = ob_get_contents();
        } finally {
            while (ob_get_level() > $level) { ob_end_clean(); }
        }
        $payload = json_decode((string) $body, true, 512, JSON_THROW_ON_ERROR);
        $extra = array_values(array_diff(get_included_files(), $before));
        $target = realpath(dirname(__DIR__) . '/public/ajax/enviarImatgeSocRecentTitulat.php');
        if (http_response_code() !== 503 || ($payload['ok'] ?? null) !== false
            || ($payload['error_code'] ?? '') !== 'UC111_PRIVATE_EVIDENCE_BRIDGE_PENDING'
            || ($payload['mutation_performed'] ?? null) !== false
            || ($payload['document_stored'] ?? null) !== false
            || ($payload['notification_queued'] ?? null) !== false
            || array_diff($extra, [$target]) !== []
        ) {
            throw new RuntimeException('Unexpected response or dependency loaded.');
        }
        ++$passed;
        echo "[PASS] {$method}: 503, no document, no notification, no dependencies\n";
    } catch (Throwable $e) {
        ++$failed;
        echo "[FAIL] {$method}: {$e->getMessage()}\n";
    }
}
restore_error_handler();
echo "UC-111 evidence boundary (CLI): {$passed} passed, {$failed} failed\n";
ob_end_flush();
exit($failed > 0 || $passed === 0 ? 1 : 0);
