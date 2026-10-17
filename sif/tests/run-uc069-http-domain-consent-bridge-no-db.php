<?php

declare(strict_types=1);

/**
 * UC069: literal HTTP consent must reach the domain command, then be
 * excluded from the fiscal snapshot. No actual DB, HMAC, HTTP or invoice.
 */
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

final class Uc069BridgeNoDbPdo extends PDO
{
    public int $reads = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->reads;
        throw new RuntimeException('UC069_VALIDATED_CONSENT_REACHED_SQL_BOUNDARY');
    }
}

$db = new Uc069BridgeNoDbPdo();
$prepare = new InvoiceBeforePaymentLegacyPreparationService(
    new InvoiceBeforePaymentSelectionRepository(),
    new InvoiceBeforePaymentBillingPartyRepository(),
    new InvoiceBeforePaymentServerPayloadAssembler(),
    new InvoiceBeforePaymentPayloadBuilder(),
    new PayloadIdempotencyValidator()
);
$command = new InvoiceBeforePaymentCommandService($db, $db, $prepare);
$pass = 0;
$assert = static function (bool $ok, string $name) use (&$pass): void {
    if (!$ok) throw new RuntimeException('UC069 bridge failed: ' . $name);
    ++$pass;
    echo '[PASS] ' . $name . PHP_EOL;
};

$request = [
    'contract_version' => 'UC004-V2',
    'action' => 'confirm',
    'inscription_ids' => [11],
    'entity_id' => 7,
    'billing_country' => 'ES',
    'billing_province' => 'Girona',
    'confirmed_fiscal_snapshot' => true,
    'expected_fingerprint' => str_repeat('a', 64),
];
$normalized = InvoiceBeforePaymentHttpInputValidator::normalize($request);
$assert($normalized['action'] === 'confirm'
    && ($normalized['context']['confirmed_fiscal_snapshot'] ?? null) === true,
    'SIF validator forwards ONLY verified true consent into domain context');

try {
    $command->confirm(
        $normalized['inscription_ids'],
        $normalized['entity_id'],
        'operator-uc069',
        $normalized['expected_fingerprint'],
        $normalized['context']
    );
    throw new RuntimeException('Missing expected synthetic SQL sentinel');
} catch (RuntimeException $error) {
    if ($error->getMessage() !== 'UC069_VALIDATED_CONSENT_REACHED_SQL_BOUNDARY') throw $error;
}
$assert($db->reads === 1,
    'Valid HTTP consent crosses domain guard and reaches first authoritative SQL read');

foreach ([null, false, 0, 1, 'true', []] as $value) {
    $bad = $request;
    if ($value === null) unset($bad['confirmed_fiscal_snapshot']);
    else $bad['confirmed_fiscal_snapshot'] = $value;
    try {
        InvoiceBeforePaymentHttpInputValidator::normalize($bad);
        throw new RuntimeException('Invalid HTTP consent was accepted');
    } catch (SifException $error) {
        $assert($error->getCode() === 422 && $db->reads === 1,
            'Non-boolean/missing consent denied before domain or SQL');
    }
}

$unverified = $normalized['context'];
unset($unverified['confirmed_fiscal_snapshot']);
try {
    $command->confirm(
        $normalized['inscription_ids'], $normalized['entity_id'],
        'operator-uc069', $normalized['expected_fingerprint'], $unverified
    );
    throw new RuntimeException('Internal consent-less caller reached SQL');
} catch (SifException $error) {
    $assert($error->getCode() === 422 && $db->reads === 1,
        'Direct domain caller without consent is denied before SQL');
}

$preview = $request;
$preview['action'] = 'preview';
unset($preview['confirmed_fiscal_snapshot'], $preview['expected_fingerprint']);
$view = InvoiceBeforePaymentHttpInputValidator::normalize($preview);
$assert(!array_key_exists('confirmed_fiscal_snapshot', $view['context']),
    'Read-only preview never manufactures acceptance');

$source = file_get_contents(dirname(__DIR__) . '/src/Service/InvoiceBeforePaymentCommandService.php');
$assert(is_string($source)
    && str_contains($source, "unset(\$preparationContext['confirmed_fiscal_snapshot'])"),
    'Domain strips consent before rebuilding and hashing frozen fiscal payload');

printf("UC069 HTTP→domain consent bridge: %d PASS / 0 FAIL (PDO sentinel)\n", $pass);
exit($pass === 11 ? 0 : 1);
