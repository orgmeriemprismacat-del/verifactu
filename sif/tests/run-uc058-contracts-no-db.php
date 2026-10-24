<?php

declare(strict_types=1);

/**
 * UC-058: entrypoint for the standalone offline consumer-ownership contract.
 *
 * This runner deliberately does NOT load tests/bootstrap.php, open a PDO
 * connection, run migrations, contact SMTP, or invoke the destructive
 * sif/tests/run-tests.php integration suite.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
if (count($argv) !== 1) {
    fwrite(STDERR, "Usage: php sif/tests/run-uc058-contracts-no-db.php\n");
    exit(2);
}
$contract = __DIR__ . '/Contract/uc058-consumer-ownership-no-db.php';
if (!is_file($contract) || !is_readable($contract)) {
    fwrite(STDERR, "UC-058 contract file missing or unreadable\n");
    exit(2);
}

// This contract prints each check and exits 0 on all PASS, 1 on any FAIL.
// require preserves its output and exit code without shell/network services.
require $contract;
