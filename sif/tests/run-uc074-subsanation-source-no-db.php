<?php

declare(strict_types=1);

/** UC-074 official subsanation source is fail-closed until an owner verifier. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalRecordUc074SubsanationSourceUnavailable;
use Prisma\Sif\Service\FiscalRecordUc074SubsanationSourceVerifier;

// PDO is only a type parameter here. No constructor / connection is invoked.
$db = (new \ReflectionClass(\PDO::class))->newInstanceWithoutConstructor();
$verifier = new FiscalRecordUc074SubsanationSourceUnavailable();

if (!$verifier instanceof FiscalRecordUc074SubsanationSourceVerifier) {
    fwrite(STDERR, "[FAIL] UC-074 source contract not implemented\n");
    exit(1);
}
try {
    $verifier->assertAuthoritative(
        $db,
        ['UUID_FACTURA' => 'synthetic-uuid'],
        ['FISCAL_ORDER' => 1],
        ['corrected_fields' => ['IDFactura' => ['NumSerieFactura' => 'UNTRUSTED']]]
    );
    fwrite(STDERR, "[FAIL] Unverified subsanation input was accepted\n");
    exit(1);
} catch (SifException $e) {
    if ($e->getCode() !== 503) {
        fwrite(STDERR, "[FAIL] Expected 503; received {$e->getCode()}\n");
        exit(1);
    }
    echo "[PASS] UC-074 subsanation source missing -> 503, no DB/HTTP\n";
}
