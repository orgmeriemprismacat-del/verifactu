<?php

declare(strict_types=1);

/** Offline UC069 dual-boundary contract with the real INTRANET dispatcher and
 * SIF HTTP validator. The V1 client is a recording double; no HMAC/network/DB. */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoiceBeforePaymentHttpInputValidator;

final class SifInternalApiClient
{
    public const UC004_RECIPIENT_CONTEXT_VERSION = 1;
    public array $calls = [];
    public function previewInvoiceBeforePayment(
        string $actor, array $roles, array $ids, int $entity,
        string $observations = '', array $context = []
    ): array {
        $this->calls[] = compact('actor', 'roles', 'ids', 'entity', 'observations', 'context');
        return ['ok' => true, 'context' => $context, 'ids' => $ids];
    }
    public function confirmInvoiceBeforePayment(
        string $actor, array $roles, array $ids, int $entity, string $fingerprint,
        string $observations = ''
    ): array {
        $this->calls[] = ['unexpected_confirm' => true];
        return ['ok' => true];
    }
}

require dirname(__DIR__, 2) . '/intranet/SifUc004IssueRequestValidator.php';
require dirname(__DIR__, 2) . '/intranet/SifUc004IssueCommand.php';

$actor = ['actor_id' => 'operator-fixture', 'roles' => ['FACTURACIO']];
$base = ['action' => 'preview', 'inscription_ids' => [11], 'entity_id' => 7];
$client = new SifInternalApiClient();
$passed = 0;
$failed = 0;
$check = static function (bool $valid, string $name) use (&$passed, &$failed): void {
    if ($valid) ++$passed; else ++$failed;
    echo ($valid ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
};
$rejectProxy = static function (array $payload, string $name) use ($actor, $client, $check): void {
    $before = count($client->calls);
    try {
        SifUc004IssueCommand::dispatch($client, $actor, $payload);
    } catch (RuntimeException $error) {
        $check($error->getCode() === 503 && count($client->calls) === $before, $name);
        return;
    }
    $check(false, $name);
};
$rejectSif = static function (array $payload, string $name) use ($check): void {
    try {
        InvoiceBeforePaymentHttpInputValidator::normalize($payload);
    } catch (SifException $error) {
        $check($error->getCode() === 422, $name);
        return;
    }
    $check(false, $name);
};

$empty = SifUc004IssueCommand::dispatch($client, $actor, $base);
$sifEmpty = InvoiceBeforePaymentHttpInputValidator::normalize([
    'contract_version' => 'UC004-V1', 'action' => 'preview',
    'inscription_ids' => $empty['ids'], 'entity_id' => 7,
]);
$check($sifEmpty['context'] === [] && count($client->calls) === 1,
    'V1 consultative preview stays empty across both boundaries');

$preview = SifUc004IssueCommand::dispatch($client, $actor, array_replace($base, [
    'billing_province' => ' Girona ',
]));
$sifProvince = InvoiceBeforePaymentHttpInputValidator::normalize([
    'contract_version' => 'UC004-V1', 'action' => 'preview',
    'inscription_ids' => $preview['ids'], 'entity_id' => 7,
    'billing_province' => $preview['context']['billing_province'],
]);
$check(($sifProvince['context']['billing_province'] ?? null) === 'Girona'
    && count($client->calls) === 2,
    'V1 province-only preview stays compatible across both boundaries');

foreach ([
    'country' => ['billing_country' => 'ES'],
    'id type' => ['billing_id_type' => 'NIF'],
    'document country' => ['billing_id_country' => 'ES'],
    'document' => ['billing_document' => 'A12345678'],
] as $name => $declared) {
    $rejectProxy(array_replace($base, $declared), 'INTRANET V1 blocks ' . $name);
    $rejectSif(array_replace([
        'contract_version' => 'UC004-V1', 'action' => 'preview',
        'inscription_ids' => [11], 'entity_id' => 7,
    ], $declared), 'SIF V1 independently blocks ' . $name);
}

$rejectProxy(array_replace($base, [
    'action' => 'confirm', 'billing_country' => 'ES',
    'expected_fingerprint' => str_repeat('a', 64),
    'confirmed_fiscal_snapshot' => true,
]), 'INTRANET V1 cannot confirm fiscal acceptance');
$rejectSif([
    'contract_version' => 'UC004-V1', 'action' => 'confirm',
    'inscription_ids' => [11], 'entity_id' => 7,
    'expected_fingerprint' => str_repeat('a', 64),
    'confirmed_fiscal_snapshot' => true,
], 'SIF V1 independently refuses confirmation');

printf("UC069 INTRANET→SIF V1 boundaries: %d PASS / %d FAIL (no HTTP/HMAC/DB)\n", $passed, $failed);
exit($passed === 12 && $failed === 0 ? 0 : 1);
