<?php

declare(strict_types=1);

// Pure UC-001 endpoint-policy regression: no configuration, DB or transport.
// Does not certify HTTP authentication, issuance, UC-005 execution or E2E.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/autoload.php';
require_once __DIR__ . '/Support/Assert.php';
require_once __DIR__ . '/Unit/InternalInvoiceIssuePayloadPolicyTest.php';

$test = new Prisma\Sif\Tests\Unit\InternalInvoiceIssuePayloadPolicyTest();
$passed = 0;
$failed = 0;
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});
try {
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            $test->$method();
            ++$passed;
            echo "PASS {$method}\n";
        } catch (Throwable $error) {
            ++$failed;
            fwrite(STDERR, "FAIL {$method}: {$error->getMessage()}\n");
        }
    }
} finally {
    restore_error_handler();
}
echo "UC-001 pure issue policy: {$passed} PASS, {$failed} FAIL; no HTTP/MySQL/E2E\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
