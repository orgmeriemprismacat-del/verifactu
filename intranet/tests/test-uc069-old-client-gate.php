<?php

declare(strict_types=1);

// Deliberate old-client double: extra userland arguments must not be silently
// mistaken for signed fiscal context. No HTTP, sessions or database.
final class SifInternalApiClient { public const UC004_FISCAL_CONTEXT_VERSION = 1; }
require dirname(__DIR__) . '/SifUc004IssueRequestValidator.php';
require dirname(__DIR__) . '/SifUc004IssueCommand.php';
$input = ['action' => 'confirm', 'inscription_ids' => [11], 'entity_id' => 7,
    'confirmed_fiscal_snapshot' => true, 'expected_fingerprint' => str_repeat('a', 64),
    'billing_province' => 'Girona', 'billing_country' => 'ES'];
try {
    SifUc004IssueCommand::dispatch(new SifInternalApiClient(), ['actor_id' => 'test', 'roles' => ['FACTURACIO']], $input);
    throw new LogicException('Old client was allowed to drop fiscal context');
} catch (RuntimeException $error) {
    if ($error->getCode() !== 503) throw $error;
}
echo "UC-069 old-client gate: 1 PASS / 0 FAIL\n";
