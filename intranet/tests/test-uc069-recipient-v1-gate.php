<?php
declare(strict_types=1);

// Synthetic client that supports only the old province/consent context V1.
// No HMAC, network, database or fiscal issuance is performed by this test.
final class SifInternalApiClient
{
    public const UC004_RECIPIENT_CONTEXT_VERSION = 1;
    public array $calls = [];

    public function previewInvoiceBeforePayment(
        string $actorId, array $roles, array $inscriptionIds,
        int $entityId, string $observations = '', array $context = []
    ): array {
        $this->calls[] = ['preview', $context];
        return ['action' => 'preview', 'context' => $context];
    }

    public function confirmInvoiceBeforePayment(
        string $actorId, array $roles, array $inscriptionIds,
        int $entityId, string $fingerprint, string $observations = '',
        array $context = []
    ): array {
        $this->calls[] = ['confirm', $context];
        throw new LogicException('V1 client must never receive fiscal confirmation');
    }
}

require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';
require dirname(__DIR__) . '/SifUc004IssueCommand.php';

$client = new SifInternalApiClient();
$actor = ['actor_id' => 'synthetic-operator', 'roles' => ['FACTURACIO']];
$preview = ['action' => 'preview', 'inscription_ids' => [11],
    'entity_id' => 7, 'billing_province' => 'Girona'];
$checks = 0;

$result = SifUc004IssueCommand::dispatch($client, $actor, $preview);
if (($result['context']['billing_province'] ?? null) !== 'Girona'
    || count($client->calls) !== 1 || $client->calls[0][0] !== 'preview') {
    throw new RuntimeException('Province-only V1 preview compatibility regressed');
}
++$checks;

// None of the recipient identity fields belongs to the V1 signed context.
$cases = [
    'billing_country' => 'ES',
    'billing_id_type' => 'NIF',
    'billing_id_country' => 'ES',
    'billing_document' => 'B12345674',
];
foreach ($cases as $field => $value) {
    $input = $preview;
    $input[$field] = $value;
    $before = count($client->calls);
    try {
        SifUc004IssueCommand::dispatch($client, $actor, $input);
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 503 || count($client->calls) !== $before) {
            throw new RuntimeException('V1 preview incorrectly signed ' . $field, 0, $error);
        }
        ++$checks;
        continue;
    }
    throw new RuntimeException('V1 silently accepted new recipient field: ' . $field);
}

$confirm = array_replace($preview, [
    'action' => 'confirm',
    'billing_country' => 'ES',
    'confirmed_fiscal_snapshot' => true,
    'expected_fingerprint' => str_repeat('a', 64),
]);
$before = count($client->calls);
try {
    SifUc004IssueCommand::dispatch($client, $actor, $confirm);
} catch (RuntimeException $error) {
    if ($error->getCode() !== 503 || count($client->calls) !== $before) {
        throw new RuntimeException('V1 client was allowed to confirm an unverified snapshot', 0, $error);
    }
    ++$checks;
    echo "UC069 recipient V1 capability gate: {$checks}/6 PASS (client is a test double)\n";
    exit(0);
}
throw new RuntimeException('V1 client received a V2 fiscal confirmation');
