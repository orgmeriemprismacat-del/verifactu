<?php
declare(strict_types=1);

// Real V1 supports province context in consultative preview, but not UC087
// recipient identity nor fiscal confirmation. Do not confuse extra PHP args
// with evidence that HMAC signed the required V2 context.
final class SifInternalApiClient
{
    public const UC004_RECIPIENT_CONTEXT_VERSION = 1;
    public int $calls = 0;
    public array $lastContext = [];
    public function previewInvoiceBeforePayment(string $actor, array $roles, array $ids, int $entity,
        string $obs = '', array $context = []): array
    {
        ++$this->calls;
        $this->lastContext = $context;
        return ['ok' => true, 'kind' => 'V1_PREVIEW', 'ids' => $ids];
    }
    public function confirmInvoiceBeforePayment(
        string $actor, array $roles, array $ids, int $entity, string $fingerprint, string $obs = ''
    ): array {
        ++$this->calls;
        return ['ok' => true, 'kind' => 'V1_CONFIRM'];
    }
}
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';
require dirname(__DIR__) . '/SifUc004IssueCommand.php';

$actor = ['actor_id' => 'synthetic-operator', 'roles' => ['FACTURACIO']];
$base = ['action' => 'preview', 'inscription_ids' => ['11', 7], 'entity_id' => '5'];
$passed = 0;
$failed = 0;
$check = static function (bool $ok, string $name) use (&$passed, &$failed): void {
    $ok ? ++$passed : ++$failed;
    echo ($ok ? '[PASS] ' : '[FAIL] '), $name, "\n";
};
$client = new SifInternalApiClient();
try {
    $result = SifUc004IssueCommand::dispatch($client, $actor, $base);
    $check(($result['kind'] ?? '') === 'V1_PREVIEW'
        && ($result['ids'] ?? null) === [7, 11] && $client->calls === 1,
        'legacy consultative preview only, without fiscal declarations');
} catch (Throwable) {
    $check(false, 'legacy consultative preview only, without fiscal declarations');
}

// The actual V1 context transports a province-only consultative preview.
$client = new SifInternalApiClient();
try {
    $result = SifUc004IssueCommand::dispatch($client, $actor,
        array_replace($base, ['billing_province' => 'Girona']));
    $check(($result['kind'] ?? '') === 'V1_PREVIEW'
        && $client->calls === 1 && $client->lastContext === ['billing_province' => 'Girona'],
        'V1 province-only consultative preview preserves its supported context');
} catch (Throwable) {
    $check(false, 'V1 province-only consultative preview preserves its supported context');
}

foreach ([
    'country declaration' => ['billing_country' => 'ES'],
    'document type declaration' => ['billing_id_type' => 'NIF'],
    'document country declaration' => ['billing_id_country' => 'ES'],
    'document correction' => ['billing_document' => 'A12345678'],
] as $name => $fields) {
    // An independent client avoids masking other downgrades after one flaw.
    $client = new SifInternalApiClient();
    $blocked = false;
    try {
        SifUc004IssueCommand::dispatch($client, $actor, array_replace($base, $fields));
    } catch (RuntimeException $error) {
        $blocked = $error->getCode() === 503;
    }
    $check($blocked && $client->calls === 0, $name . ' must fail before V1 call');
}

$client = new SifInternalApiClient();
$confirm = array_replace($base, [
    'action' => 'confirm', 'billing_country' => 'ES',
    'expected_fingerprint' => str_repeat('a', 64),
    'confirmed_fiscal_snapshot' => true,
]);
$blocked = false;
try {
    SifUc004IssueCommand::dispatch($client, $actor, $confirm);
} catch (RuntimeException $error) {
    $blocked = $error->getCode() === 503;
}
$check($blocked && $client->calls === 0,
    'V1 confirm cannot drop acceptance or fiscal country');

echo "UC-069 V1 signed-client fail-closed: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 && $passed === 7 ? 0 : 1);
