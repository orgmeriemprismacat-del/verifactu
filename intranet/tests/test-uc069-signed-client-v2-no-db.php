<?php
declare(strict_types=1);

// This captures argument delivery to a V2-capable client; it is NOT an HMAC
// or HTTP test. The real transport is owned by #1064.
final class SifInternalApiClient
{
    public const UC004_RECIPIENT_CONTEXT_VERSION = 2;
    public array $calls = [];
    public function previewInvoiceBeforePayment(
        string $actor, array $roles, array $ids, int $entity, string $obs = '', array $fiscal = []
    ): array {
        $this->calls[] = ['kind' => 'preview', 'actor' => $actor, 'roles' => $roles,
            'ids' => $ids, 'entity' => $entity, 'obs' => $obs, 'fiscal' => $fiscal];
        return ['ok' => true, 'kind' => 'preview'];
    }
    public function confirmInvoiceBeforePayment(
        string $actor, array $roles, array $ids, int $entity, string $fingerprint,
        string $obs = '', array $fiscal = []
    ): array {
        $this->calls[] = ['kind' => 'confirm', 'actor' => $actor, 'roles' => $roles,
            'ids' => $ids, 'entity' => $entity, 'fingerprint' => $fingerprint,
            'obs' => $obs, 'fiscal' => $fiscal];
        return ['ok' => true, 'kind' => 'confirm'];
    }
}
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';
require dirname(__DIR__) . '/SifUc004IssueCommand.php';

$client = new SifInternalApiClient();
$actor = ['actor_id' => 'synthetic-operator', 'roles' => ['FACTURACIO']];
$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $name);
    echo "[PASS] {$name}\n";
    ++$passed;
};
$preview = ['action' => 'preview', 'inscription_ids' => ['11', 7], 'entity_id' => '5',
    'observations' => 'observació de prova', 'billing_country' => 'FR',
    'billing_id_type' => 'NIF', 'billing_id_country' => 'ES',
    'billing_document' => 'A12345678', 'billing_province' => 'Girona'];
SifUc004IssueCommand::dispatch($client, $actor, $preview);
$call = $client->calls[0] ?? [];
$check(($call['kind'] ?? '') === 'preview' && ($call['ids'] ?? []) === [7, 11]
    && ($call['entity'] ?? null) === 5, 'preview preserves canonical IDs');
$check(($call['fiscal']['billing_country'] ?? null) === 'FR'
    && ($call['fiscal']['billing_id_country'] ?? null) === 'ES'
    && ($call['fiscal']['billing_id_type'] ?? null) === 'NIF',
    'foreign domicile remains distinct from Spanish NIF identity');
$check(($call['fiscal']['billing_document'] ?? null) === 'A12345678'
    && ($call['fiscal']['billing_province'] ?? null) === 'Girona'
    && !array_key_exists('confirmed_fiscal_snapshot', $call['fiscal']),
    'preview sends declared data but not issuance consent');

$confirm = array_replace($preview, [
    'action' => 'confirm', 'expected_fingerprint' => str_repeat('A', 64),
    'confirmed_fiscal_snapshot' => true,
]);
SifUc004IssueCommand::dispatch($client, $actor, $confirm);
$call = $client->calls[1] ?? [];
$check(($call['kind'] ?? '') === 'confirm' && ($call['fingerprint'] ?? '') === str_repeat('a', 64),
    'confirm keeps canonical frozen preview digest');
$check(($call['fiscal']['confirmed_fiscal_snapshot'] ?? null) === true,
    'literal consent is forwarded to V2 signed client');
$check(($call['fiscal']['billing_country'] ?? null) === 'FR'
    && ($call['fiscal']['billing_document'] ?? null) === 'A12345678',
    'confirmation preserves explicit country and document');

foreach ([
    'no consent' => ['confirmed_fiscal_snapshot' => false],
    'no country' => ['billing_country' => null],
    'invalid fingerprint' => ['expected_fingerprint' => 'not-a-hash'],
] as $name => $change) {
    try {
        SifUc004IssueCommand::dispatch($client, $actor, array_replace($confirm, $change));
        throw new LogicException($name . ' was accepted');
    } catch (InvalidArgumentException $error) {
        $check($error->getCode() === 422 && count($client->calls) === 2,
            $name . ' fails before any signed client invocation');
    }
}

echo "UC-069 V2 signed-command arguments: {$passed} PASS / 0 FAIL (not HMAC/E2E)\n";
exit($passed === 9 ? 0 : 1);
