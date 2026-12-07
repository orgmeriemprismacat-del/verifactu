<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Current producer -> immutable audit -> reader regression, with source hashes.
 *
 * The previous diagnostic used frozen synthetic producer shapes pinned to main
 * 0c7449ca7bbe28617bc52069cd2c8d7279f95809 and #1313
 * 7039d528ede10dc7e7fee99a364fef8d7d8ed7d2. Its recorded FAIL/STALE reports
 * remain historical evidence: they are not rewritten or promoted to PASS.
 * Updating those fixture pins would not test the repaired producer. This CLI
 * entrypoint now runs the actual approval services against SQL-only storage,
 * projects their captured audit event with the real canonical reader and emits
 * current Git blob/SHA-256 provenance. MySQL/hosting verification stays separate.
 */
require dirname(__DIR__, 3) . '/sif/tests/run-uc074-approval-snapshot-no-db.php';
