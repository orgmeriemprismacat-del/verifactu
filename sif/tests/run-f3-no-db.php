<?php

declare(strict_types=1);

/**
 * DEC-AEAT-F3-2026-10-04.
 * Isolated F3 regression from the real invoice payload validator.
 * This entrypoint does not connect to MySQL or AEAT and does not mutate data.
 */
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/Unit/InvoicePayloadValidatorTest.php';

try {
    (new \Prisma\Sif\Tests\Unit\InvoicePayloadValidatorTest())
        ->testRejectsF3ForAllEntryChannelsAndSeries();

    fwrite(STDOUT, "[PASS] F3 rejected for 3 channels x 2 invoice series\n");
    exit(0);
} catch (\Throwable $exception) {
    fwrite(STDERR, "[FAIL] F3 regression: " . $exception->getMessage() . "\n");
    exit(1);
}
