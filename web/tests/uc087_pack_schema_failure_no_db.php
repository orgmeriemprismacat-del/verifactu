<?php
declare(strict_types=1);
// Prepared native route-fragment regression. NOT EXECUTED until native tests
// are authorized. Uses the production preflight/catch/finally source, with
// offline doubles only; no database, SMTP, HTTP or endpoint include.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class Uc087EnrollmentSchemaGuard
{
    public static ?Throwable $failure = null;
    public static function assertReady(mixed $connection): void
    {
        if ($connection !== 'OFFLINE_CONNECTION') throw new RuntimeException('Unexpected connection');
        if (self::$failure !== null) throw self::$failure;
    }
}

final class Uc087PackOfflineConnection
{
    public string $connexio = 'OFFLINE_CONNECTION';
    public int $closed = 0;
    public function __construct(private bool $failClose = false) {}
    public function desconectarBD(): void
    {
        ++$this->closed;
        if ($this->failClose) throw new RuntimeException('OFFLINE_CLOSE_FAILURE');
    }
}

$legacyRendererCalls = 0;
function missatgeError(mixed $code): string
{
    ++$GLOBALS['legacyRendererCalls'];
    return 'Unexpected legacy renderer';
}
function mostrarPagina404(): string
{
    ++$GLOBALS['legacyRendererCalls'];
    return 'Unexpected 404 renderer';
}

$source = file_get_contents(dirname(__DIR__) . '/public/ajax/enviarInscripcioPack.php');
if (!is_string($source)
    || preg_match('/\$uc087SchemaPreflightPending = true;\s*Uc087EnrollmentSchemaGuard::assertReady\(\$connexio->connexio\);\s*\$uc087SchemaPreflightPending = false;/', $source, $guard) !== 1
    || preg_match('/catch\(Throwable \$e\) \{([\s\S]*?)\n\}\nfinally \{([\s\S]*?)\n\}/', $source, $handler) !== 1) {
    throw new RuntimeException('Production route fragments not found');
}

$run = static function (?Throwable $failure, bool $failClose = false) use ($guard, $handler): array {
    Uc087EnrollmentSchemaGuard::$failure = $failure;
    $connexio = new Uc087PackOfflineConnection($failClose);
    $uc087SchemaPreflightPending = false;
    $uc107Batch = null;
    $uc107Attempted = false;
    $uc107Acknowledged = false;
    $packTransactionStarted = false;
    $packEnrollmentCommitted = false;
    $packRequestLockReserved = false;
    http_response_code(200);
    ob_start();
    try {
        eval('try {' . $guard[0] . '} catch(Throwable $e) {' . $handler[1]
            . '} finally {' . $handler[2] . '}');
        $body = (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }
    return [http_response_code(), $body, $connexio->closed, $uc087SchemaPreflightPending];
};

$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$checks;
};

$failures = [
    new RuntimeException('UC087_WEB_SCHEMA_MIGRATION_REQUIRED'),
    new RuntimeException('UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE'),
    new Error('OFFLINE_UNEXPECTED_METADATA_FAILURE'),
];
if (class_exists('mysqli_sql_exception')) {
    $failures[] = new mysqli_sql_exception('OFFLINE_DATABASE_ERROR');
}
foreach ($failures as $failure) {
    foreach ([false, true] as $failClose) {
        [$status, $body, $closed, $pending] = $run($failure, $failClose);
        $check($status === 503, 'schema failure returns 503');
        $check(str_starts_with($body, 'Error:') && !str_contains($body, $failure->getMessage()), 'generic response hides exception');
        $check($closed === 1 && $pending === true, 'failed preflight closes connection');
        $check($legacyRendererCalls === 0, 'no legacy SMTP error renderer');
    }
}
[$status, $body, $closed, $pending] = $run(null);
$check($status === 200 && $body === '' && $closed === 0 && $pending === false, 'successful preflight resumes ordinary writer');
$check($legacyRendererCalls === 0, 'no renderer invoked by successful preflight');
echo "UC087 PACK schema failure offline fragments: {$checks} PASS; no database/SMTP/HTTP.\n";
