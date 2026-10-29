<?php
declare(strict_types=1);

// The real SELECT-only adapters are loaded lazily. Empty DSNs make them reject
// configuration before constructing MySQLi; no database or network is used.
final class SifInternalApiClient
{
    public array $calls = [];
    public function __construct(private array $response) {}
    public function searchInvoices(string $actorId, array $roles, array $criteria, int $limit = 50): array
    {
        $this->calls[] = $criteria;
        return $this->response;
    }
}
final class Uc007LoadingActor
{
    public function getUsuari(): string { return 'fixture-reader'; }
    public function getRols(): array { return ['FACTURACIO']; }
}
require_once dirname(__DIR__) . '/SifLegacyInvoiceMutationGuard.php';

$passed = 0;
$errors = [];
function loadingCheck(string $label, bool $condition): void
{
    global $passed, $errors;
    if ($condition) ++$passed;
    else $errors[] = $label;
}
function loadingStatus(callable $operation): int
{
    try { $operation(); return 0; }
    catch (Throwable $error) { return (int) $error->getCode(); }
}
function loadingReply(bool $covered, int $status = 200): array
{
    return ['_http_status' => $status, 'ok' => true,
        'results' => $covered ? [['uuid_factura' => 'fixture']] : [],
        'count' => $covered ? 1 : 0, 'has_more' => false];
}

$settings = [
    'SIF_ENV' => 'development',
    'SIF_BLOCK_LEGACY_INVOICE_MUTATIONS' => '1',
    'SIF_UC007_QUERY_ENABLED' => '1',
    'SIF_LEGACY_HISTORY_DB_DSN' => '', 'SIF_LEGACY_HISTORY_DB_USER' => '',
    'SIF_LEGACY_HISTORY_DB_PASSWORD' => '',
    'SIF_LEGACY_DB_DSN' => '', 'SIF_LEGACY_DB_USER' => '', 'SIF_LEGACY_DB_PASSWORD' => '',
];
$previous = [];
foreach ($settings as $key => $value) {
    $previous[$key] = getenv($key);
    putenv($key . '=' . $value);
}
try {
    loadingCheck('read adapters are absent before the first SIF lookup',
        !class_exists(ConnexioGestio::class, false) && !class_exists(ConnexioWeb::class, false));

    $client = new SifInternalApiClient(loadingReply(true));
    loadingCheck('covered invoice stops with 409 before any local dependency',
        loadingStatus(static fn () => (new SifLegacyInvoiceMutationGuard($client))
            ->assertLegacyMutationAllowed(new Uc007LoadingActor(), 12)) === 409);
    loadingCheck('covered invoice queried its SIF source exactly once',
        $client->calls === [['source_type' => 'HISTORIC_WEB_FACTURES', 'source_ids' => [12]]]);
    loadingCheck('covered invoice did not load either read adapter',
        !class_exists(ConnexioGestio::class, false) && !class_exists(ConnexioWeb::class, false));

    $client = new SifInternalApiClient(loadingReply(false, 503));
    loadingCheck('unavailable SIF stops with 503 before loading history',
        loadingStatus(static fn () => (new SifLegacyInvoiceMutationGuard($client))
            ->assertLegacyMutationAllowed(new Uc007LoadingActor(), 12)) === 503);
    loadingCheck('failed SIF lookup did not load either read adapter',
        !class_exists(ConnexioGestio::class, false) && !class_exists(ConnexioWeb::class, false));

    $client = new SifInternalApiClient(loadingReply(false));
    loadingCheck('missing history configuration rejects with 503',
        loadingStatus(static fn () => (new SifLegacyInvoiceMutationGuard($client))
            ->assertLegacyMutationAllowed(new Uc007LoadingActor(), 12)) === 503);
    loadingCheck('invoice lookup loaded the real GESTIO read-only adapter',
        class_exists(ConnexioGestio::class, false)
        && is_subclass_of(ConnexioGestio::class, InvoiceReadDatabaseConnection::class));
    loadingCheck('unavailable history never loaded a WEB fallback', !class_exists(ConnexioWeb::class, false));
    loadingCheck('history configuration failure made no second SIF query',
        $client->calls === [['source_type' => 'HISTORIC_WEB_FACTURES', 'source_ids' => [12]]]);

    $client = new SifInternalApiClient(loadingReply(false));
    loadingCheck('missing enrollment configuration rejects with 503',
        loadingStatus(static fn () => (new SifLegacyInvoiceMutationGuard($client))
            ->assertLegacyEnrollmentAllowed(new Uc007LoadingActor(), 19)) === 503);
    loadingCheck('enrollment lookup loaded the real WEB read-only adapter',
        class_exists(ConnexioWeb::class, false)
        && is_subclass_of(ConnexioWeb::class, InvoiceReadDatabaseConnection::class));
    loadingCheck('enrollment failure retains the mandatory first SIF origin query',
        $client->calls === [['source_type' => 'INSCRIPCIO', 'source_ids' => [19]]]);
} finally {
    foreach ($previous as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}

foreach ($errors as $error) fwrite(STDERR, '[FAIL] ' . $error . PHP_EOL);
echo sprintf("UC-007 history reader dependency: %d passed, %d failed\n", $passed, count($errors));
exit($errors === [] ? 0 : 1);
