<?php

declare(strict_types=1);

// Real command + real HTTP validator, without a database, server or invoice.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentCommandService;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService;

final class Uc069ConsentProbePreparation extends InvoiceBeforePaymentLegacyPreparationService
{
    public array $contexts = [];
    public function __construct() {}
    public function prepare(
        PDO $legacyWebDb,
        PDO $legacyIntranetDb,
        array $inscriptionIds,
        int $entityId,
        array $context = []
    ): array {
        $this->contexts[] = $context;
        return ['fingerprint' => str_repeat('a', 64)];
    }
}

$pdo = (new ReflectionClass(PDO::class))->newInstanceWithoutConstructor();
$preparation = new Uc069ConsentProbePreparation();
$command = new InvoiceBeforePaymentCommandService($pdo, $pdo, $preparation);

$count = 0;
foreach ([
    'missing' => [],
    'false' => ['confirmed_fiscal_snapshot' => false],
    'integer-one' => ['confirmed_fiscal_snapshot' => 1],
    'textual-true' => ['confirmed_fiscal_snapshot' => 'true'],
    'empty-object' => ['confirmed_fiscal_snapshot' => []],
    'null' => ['confirmed_fiscal_snapshot' => null],
] as $name => $context) {
    try {
        $command->confirm([11], 7, 'operator-test', str_repeat('a', 64), $context);
        throw new RuntimeException('Missing strict consent accepted: ' . $name);
    } catch (SifException $error) {
        if ($error->getCode() !== 422 || count($preparation->contexts) !== 0) {
            throw new RuntimeException('Bad consent reached the preparation or wrong code: ' . $name);
        }
    }
    ++$count;
    echo "PASS direct command blocks {$name} before DB preparation\n";
}

$payload = [
    'contract_version' => 'UC004-V2', 'action' => 'confirm',
    'inscription_ids' => [11], 'entity_id' => 7,
    'billing_country' => 'ES', 'confirmed_fiscal_snapshot' => true,
    'expected_fingerprint' => str_repeat('a', 64),
];
$normalized = InvoiceBeforePaymentHttpInputValidator::normalize($payload);
if (($normalized['context']['confirmed_fiscal_snapshot'] ?? null) !== true) {
    throw new RuntimeException('HTTP validation erased explicit fiscal consent');
}
++$count;
echo "PASS signed HTTP consent propagated to the command boundary\n";

try {
    $command->confirm(
        [11], 7, 'operator-test', str_repeat('a', 64),
        $normalized['context']
    );
    throw new RuntimeException('A probe without invoice dependencies unexpectedly issued');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'Invoice-before-payment issuer is not configured') {
        throw $error;
    }
}
if (count($preparation->contexts) !== 1
    || array_key_exists('confirmed_fiscal_snapshot', $preparation->contexts[0])
    || ($preparation->contexts[0]['created_by'] ?? null) !== 'operator-test') {
    throw new RuntimeException('Confirmed consent leaked into immutable fiscal preparation');
}
++$count;
echo "PASS strict consent reaches command but is excluded from preview fingerprint\n";

$preview = $payload;
$preview['action'] = 'preview';
unset($preview['confirmed_fiscal_snapshot'], $preview['expected_fingerprint']);
$proposed = InvoiceBeforePaymentHttpInputValidator::normalize($preview);
if (array_key_exists('confirmed_fiscal_snapshot', $proposed['context'])) {
    throw new RuntimeException('Preview falsely carries acceptance');
}
++$count;
echo "PASS consultative preview cannot manufacture consent\n";
echo "{$count}/9 PASS (real validator and command, synthetic preparation, no DB)\n";
