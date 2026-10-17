<?php

declare(strict_types=1);

// Synthetic pre-upgrade signed client, intentionally supports fiscal context
// version 1 but NOT a declared document number. No HTTP or database.
final class SifInternalApiClient
{
    public const UC004_RECIPIENT_CONTEXT_VERSION = 1;
    public static int $calls = 0;
    public function previewInvoiceBeforePayment(
        string $actorId,
        array $roles,
        array $inscriptionIds,
        int $entityId,
        string $observations = '',
        array $fiscalContext = []
    ): array {
        ++self::$calls;
        return ['ok' => true, 'context' => $fiscalContext];
    }
}
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';
require dirname(__DIR__) . '/SifUc004IssueCommand.php';

$actor = ['actor_id' => 'synthetic-operator', 'roles' => ['FACTURACIO']];
$old = new SifInternalApiClient();
$input = ['action' => 'preview', 'inscription_ids' => [11],
    'entity_id' => 7, 'billing_country' => 'ES'];
$first = SifUc004IssueCommand::dispatch($old, $actor, $input);
if (($first['ok'] ?? false) !== true || SifInternalApiClient::$calls !== 1) {
    throw new RuntimeException('Existing fiscal V1-capability preview regressed');
}
$input['billing_document'] = 'B12345674';
try {
    SifUc004IssueCommand::dispatch($old, $actor, $input);
    throw new RuntimeException('Old signer ignored the material fiscal document');
} catch (RuntimeException $exception) {
    if ($exception->getCode() !== 503 || SifInternalApiClient::$calls !== 1) {
        throw $exception;
    }
}
echo "UC087 old signed-client downgrade boundary: 2/2 PASS\n";
