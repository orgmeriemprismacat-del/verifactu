<?php
declare(strict_types=1);

// Read-only audit of PHP includes in a prepared private runtime.
// Does not execute checkout code, access databases or read secrets.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require_once dirname(__DIR__) . '/src/Service/PayCheckoutIncludeAudit.php';

try {
    $runtime = $argv[1] ?? '';
    $result = \Prisma\Sif\Service\PayCheckoutIncludeAudit::inspect((string) $runtime);
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit($result['ok'] ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, 'AUDIT_FAILED: ' . get_class($error) . PHP_EOL);
    exit(2);
}
