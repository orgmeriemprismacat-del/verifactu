<?php

declare(strict_types=1);

// Real final domain classes and a strict PDO sentinel. No DB, HTTP or invoice.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceBeforePaymentBillingPartyRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentSelectionRepository;
use Prisma\Sif\Service\InvoiceBeforePaymentCommandService;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;
use Prisma\Sif\Service\InvoiceBeforePaymentLegacyPreparationService;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentServerPayloadAssembler;
use Prisma\Sif\Service\PayloadIdempotencyValidator;

if (!class_exists('PDO')) {
    fwrite(STDERR, "PDO extension required for the no-DB seam; run with php, not php -n.\n");
    exit(2);
}

/** Signals the first SQL access without using a database connection. */
final class Uc069ConsentProbePDO extends PDO
{
    public int $reads = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->reads;
        throw new RuntimeException('UC069_SQL_PREPARATION_REACHED');
    }
}

$db = new Uc069ConsentProbePDO();
$preparation = new InvoiceBeforePaymentLegacyPreparationService(
    new InvoiceBeforePaymentSelectionRepository(),
    new InvoiceBeforePaymentBillingPartyRepository(),
    new InvoiceBeforePaymentServerPayloadAssembler(),
    new InvoiceBeforePaymentPayloadBuilder(),
    new PayloadIdempotencyValidator()
);
$command = new InvoiceBeforePaymentCommandService($db, $db, $preparation);

$count = 0;
foreach ([
    'missing' => [],
    'false' => ['confirmed_fiscal_snapshot' => false],
    'integer-one' => ['confirmed_fiscal_snapshot' => 1],
    'textual-true' => ['confirmed_fiscal_snapshot' => 'true'],
    'empty-array' => ['confirmed_fiscal_snapshot' => []],
    'null' => ['confirmed_fiscal_snapshot' => null],
] as $name => $context) {
    try {
        $command->confirm([11], 7, 'operator-test', str_repeat('a', 64), $context);
        throw new RuntimeException('Missing strict consent accepted: ' . $name);
    } catch (SifException $error) {
        if ($error->getCode() !== 422 || $db->reads !== 0) {
            throw new RuntimeException('Invalid consent reached SQL or wrong code: ' . $name);
        }
    }
    ++$count;
    echo "PASS direct command rejects {$name} before any SQL\n";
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
echo "PASS signed HTTP validator propagates accepted literal true\n";

try {
    $command->confirm(
        [11], 7, 'operator-test', str_repeat('a', 64),
        $normalized['context']
    );
    throw new RuntimeException('Confirmed caller did not reach legacy read');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'UC069_SQL_PREPARATION_REACHED' || $db->reads !== 1) {
        throw $error;
    }
}
++$count;
echo "PASS real domain command reaches expected SQL boundary only on true\n";

$preview = $payload;
$preview['action'] = 'preview';
unset($preview['confirmed_fiscal_snapshot'], $preview['expected_fingerprint']);
$proposed = InvoiceBeforePaymentHttpInputValidator::normalize($preview);
if (array_key_exists('confirmed_fiscal_snapshot', $proposed['context'])) {
    throw new RuntimeException('Preview falsely carries acceptance');
}
++$count;
echo "PASS consultative preview never manufactures acceptance\n";
echo "{$count}/9 PASS (real validator, command and PDO sentinel; no DB)\n";
exit($count === 9 ? 0 : 1);
