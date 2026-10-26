<?php

declare(strict_types=1);

// Run against the UNMODIFIED #1316 checkout. Reproduces integration gaps;
// exit 0 means the documented gaps were reproduced, not that UC-076 is ready.
require ($argv[1] ?? dirname(__DIR__, 4)) . '/sif/tests/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceQueryService;

$pdo = (new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
foreach ([
    [Prisma\Sif\Tests\Integration\AeatWorkflowTest::class, 'service', 'createSubsanationByUuid'],
    [Prisma\Sif\Tests\Integration\FiscalLifecycleCoverageTest::class, 'fiscalRecordService', 'createCancellationByUuid'],
] as [$class, $factory, $method]) {
    $test = new $class();
    $service = (new ReflectionMethod($class, $factory))->invoke($test, $pdo);
    try {
        $service->$method('synthetic-uuid', ['reason' => 'SYNTHETIC']);
        throw new RuntimeException('Expected the unmigrated legacy test caller to fail');
    } catch (SifException $error) {
        if ($error->getCode() !== 403) {
            throw $error;
        }
        echo "[REPRODUCED] $class::$factory -> legacy call 403 before DB; test fixture not migrated\n";
    }
}

$reader = (new ReflectionClass(InvoiceQueryService::class))->newInstanceWithoutConstructor();
$event = [
    'UUID_EVENT' => '11111111-1111-4111-8111-111111111111',
    'CHANGESET_JSON' => json_encode([
        // Shape emitted by FiscalRecordUc074ApprovalService, synthetic values.
        'classification' => ['decision' => 'REGISTER_SUBSANATION', 'source_uc' => 'UC-74',
            'record_type' => 'SUBSANACIO', 'record_mode' => 'RECHAZO_PREVIO',
            'policy_version' => 'synthetic-policy', 'source_fiscal_order' => 1],
        'source_fingerprint' => str_repeat('a', 64),
        'request_fingerprint' => str_repeat('b', 64),
        'approval_evidence' => ['legal_basis' => 'synthetic', 'business_facts' => 'synthetic'],
    ], JSON_THROW_ON_ERROR),
];
$result = (new ReflectionMethod(InvoiceQueryService::class, 'correctionDecisionProjection'))
    ->invoke($reader, $event);
if ($result !== null) {
    throw new RuntimeException('Projection gap changed; revalidate the dossier');
}
echo "[REPRODUCED] InvoiceQueryService hides REGISTER_SUBSANATION without correction_fingerprint\n";
echo "3 gaps reproduced; MySQL/HTTP/AEAT NO EXECUTAT; no production data\n";
