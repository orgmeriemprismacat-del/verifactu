<?php

declare(strict_types=1);

// CLI regression against the real guard; no database, network or fiscal writes.
final class SifInternalApiClient
{
    public array $calls = [];

    public function searchInvoices(string $actorId, array $roles, array $criteria, int $limit = 50): array
    {
        $this->calls[] = $criteria;
        return [
            '_http_status' => 200,
            'ok' => true,
            'results' => [['uuid_factura' => 'fixture-covered']],
            'count' => 1,
            'has_more' => false,
        ];
    }
}
final class Uc001IdTestUser
{
    public function getUsuari(): string { return 'staff-001'; }
    public function getRols(): array { return ['FACTURACIO']; }
}

require_once dirname(__DIR__) . '/SifLegacyInvoiceMutationGuard.php';

$passes = 0;
$errors = [];
function idCheck(string $name, callable $run, ?int $error = null, mixed $expected = null): void
{
    global $passes, $errors;
    try {
        $actual = $run();
        if ($error !== null || $actual !== $expected) {
            $errors[] = "$name: unexpected result";
            return;
        }
        ++$passes;
    } catch (Throwable $e) {
        if ($error !== null && $e->getCode() === $error) {
            ++$passes;
        } else {
            $errors[] = "$name: {$e->getCode()} {$e->getMessage()}";
        }
    }
}

$oldBlock = getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
$oldQuery = getenv('SIF_UC007_QUERY_ENABLED');
putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1');
putenv('SIF_UC007_QUERY_ENABLED=1');
try {
    $user = new Uc001IdTestUser();
    $bad = [
        'above max' => '9223372036854775808',
        'long digits' => str_repeat('9', 100),
        'zero' => '000000',
        'negative' => '-7',
        'decimal' => '12.5',
        'float' => 12.0,
        'boolean' => true,
        'array' => [12],
    ];
    foreach (['assertLegacyMutationAllowed', 'assertLegacyEnrollmentAllowed', 'assertLegacyRelationAllowed'] as $method) {
        foreach ($bad as $label => $value) {
            $client = new SifInternalApiClient();
            $guard = new SifLegacyInvoiceMutationGuard($client);
            idCheck("$method rejects $label", static fn () => $guard->$method($user, $value), 422);
            idCheck("$method has no SIF call for $label", static fn () => count($client->calls), null, 0);
        }
        foreach (['leading zeros' => '00000012', 'largest int' => (string) PHP_INT_MAX] as $label => $value) {
            $client = new SifInternalApiClient();
            $guard = new SifLegacyInvoiceMutationGuard($client);
            idCheck("$method accepts $label but blocks covered invoice", static fn () =>
                $guard->$method($user, $value), 409);
            $key = $method === 'assertLegacyRelationAllowed' ? 'factura_relacionada' : 'source_ids';
            idCheck("$method preserves numeric identity $label", static function () use ($client, $key): int {
                $value = $client->calls[0][$key] ?? null;
                return $key === 'source_ids' ? $value[0] : $value;
            }, null, $label === 'leading zeros' ? 12 : PHP_INT_MAX);
        }
    }
} finally {
    if ($oldBlock === false) putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS');
    else putenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=' . $oldBlock);
    if ($oldQuery === false) putenv('SIF_UC007_QUERY_ENABLED');
    else putenv('SIF_UC007_QUERY_ENABLED=' . $oldQuery);
}
foreach ($errors as $error) fwrite(STDERR, "[FAIL] $error\n");
echo "UC-001 legacy ID range: {$passes} PASS / " . count($errors) . " FAIL\n";
exit($errors === [] ? 0 : 1);
