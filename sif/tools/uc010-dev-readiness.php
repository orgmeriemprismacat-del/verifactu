<?php

declare(strict_types=1);

/**
 * Temporary, manual FTP-only UC-010 diagnostic for PAY-DEV (no SSH).
 * Copy to <htdocs>/public/uc010-dev-readiness.php; never deploy automatically.
 * Store a fresh 32+ character token at <htdocs>/private/config/uc010-readiness.token.
 * Delete both files immediately after the check. No DDL, writer or activation.
 */
ini_set('display_errors', '0');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$respond = static function (int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};

$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
if (!$https || $host !== 'pay-dev.prisma.cat') {
    $respond(403, ['ok' => false, 'error' => 'DEV_HTTPS_HOST_REQUIRED']);
    return;
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if ($method === 'GET') {
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>UC-010 · PAY-DEV</title>';
    echo '<body><h1>UC-010 · Diagnòstic de només lectura</h1>';
    echo '<p>No aplica SQL, no registra versions i no activa el SIF.</p>';
    echo '<form method="post" autocomplete="off"><label>Token temporal ';
    echo '<input type="password" name="token" minlength="32" required autocomplete="off"></label> ';
    echo '<button type="submit">Verificar</button></form></body></html>';
    return;
}
if ($method !== 'POST') {
    header('Allow: GET, POST');
    $respond(405, ['ok' => false, 'error' => 'METHOD_NOT_ALLOWED']);
    return;
}

// The script lives in tools/ in Git, but is manually copied to public/ in PAY-DEV.
$root = realpath(dirname(__DIR__));
if ($root === false || !is_file($root . '/src/autoload.php')
    || !is_file($root . '/config/sif.php')) {
    $respond(500, ['ok' => false, 'error' => 'SIF_RUNTIME_NOT_FOUND']);
    return;
}

$tokenPath = $root . '/private/config/uc010-readiness.token';
$token = is_file($tokenPath) && is_readable($tokenPath)
    ? trim((string) file_get_contents($tokenPath)) : '';
$provided = $_POST['token'] ?? null;
$mtime = is_file($tokenPath) ? filemtime($tokenPath) : false;
$fresh = is_int($mtime) && $mtime <= time() + 120 && $mtime >= time() - 3600;
if (!$fresh || strlen($token) < 32 || strlen($token) > 256
    || !is_string($provided) || strlen($provided) > 256
    || !hash_equals($token, $provided)) {
    $respond(403, ['ok' => false, 'error' => 'NOT_AUTHORIZED']);
    return;
}

try {
    require_once $root . '/src/autoload.php';
    $config = require $root . '/config/sif.php';
    $environment = strtolower(trim((string) ($config['env'] ?? '')));
    $dsn = (string) ($config['db']['dsn'] ?? '');
    $dsnSchema = '';
    if (str_starts_with($dsn, 'mysql:')
        && preg_match('/(?:^|;)dbname=([^;]+)/i', substr($dsn, 6), $matches) === 1) {
        $dsnSchema = trim((string) $matches[1]);
    }
    // Check the target BEFORE creating a connection, to avoid even reading PROD.
    if ($environment !== 'development' || $dsnSchema !== 'sif_dev') {
        $respond(403, ['ok' => false, 'error' => 'DEV_SIF_DB_REQUIRED']);
        return;
    }

    $expectedServerUuid = strtolower(trim((string) getenv('SIF_UC010_DEV_EXPECTED_SERVER_UUID')));
    if (preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $expectedServerUuid) !== 1) {
        $respond(422, ['ok' => false, 'error' => 'EXPECTED_SERVER_UUID_NOT_CONFIGURED']);
        return;
    }

    $checks = [
        'private_runtime_secrets_loaded' => getenv('SIF_RUNTIME_SECRETS_LOADED') === '1',
        'version_activation_disabled' => ($config['version_governance']['activation_enabled'] ?? null) === false,
    ];
    $db = \Prisma\Sif\Database\ConnectionFactory::make($config);
    // Enforce read-only at MySQL level, not merely by convention in inspectors.
    // SET TRANSACTION applies to the next transaction on this connection.
    if ($db->exec('SET TRANSACTION READ ONLY') === false || !$db->beginTransaction()) {
        throw new \RuntimeException('Cannot open the read-only diagnostic transaction');
    }
    try {
        $schema = trim((string) $db->query('SELECT DATABASE()')->fetchColumn());
        if ($schema !== 'sif_dev') {
            $respond(403, ['ok' => false, 'error' => 'DB_SCHEMA_MISMATCH']);
            return;
        }
        $checks['connected_schema_is_sif_dev'] = true;

        $statement = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        foreach (['sif_schema_migration', 'sif_seed_migration', 'sif_version',
            'sif_declaration', 'sif_version_state', 'sif_version_activation',
            'backup_restore_evidence'] as $table) {
            $statement->execute([$table]);
            $checks['table_' . $table] = (int) $statement->fetchColumn() === 1;
        }

        $runner = new \Prisma\Sif\Database\MigrationRunner($root . '/database');
        try {
            // Canonical UC-010 read-only inspector binds this report to MySQL @@server_uuid
            // and checks the first pending migration without applying any SQL.
            $migration = (new \Prisma\Sif\Database\Uc010MigrationReadinessInspector())->inspect(
                $db, $runner->files(), 'sif_dev', $expectedServerUuid
            );
        } catch (\Throwable) {
            $respond(422, ['ok' => false, 'error' => 'MIGRATION_IDENTITY_OR_PREFLIGHT_FAILED']);
            return;
        }
        $checks['server_identity_and_migration_preflight_verified'] = ($migration['ok'] ?? false) === true;

        $runtime = (new \Prisma\Sif\Service\RuntimeVersionInspector(
            $root, $runner
        ))->inspect($db, $config);
        $checks['release_manifest_verified'] = ($runtime['manifest']['ok'] ?? false) === true;
        $checks['runtime_revision_matches_manifest'] = ($runtime['git_revision'] ?? null) !== null;
        $checks['database_migrations_and_schema_verified'] = ($runtime['schema_verified'] ?? false) === true;
        $checks['runtime_complete'] = ($runtime['complete'] ?? false) === true;

        $failed = array_keys(array_filter($checks, static fn ($value): bool => $value !== true));
        $pending = (int) ($migration['pending_count'] ?? 0);
        $respond(200, [
            'ok' => true,
            'scope' => 'uc010-pay-dev-readonly-diagnostic',
            'environment' => 'development',
            'checks' => $checks,
            'blocking_checks' => $failed,
            'pending_migration_count' => $pending,
            'migration_status' => (string) ($migration['status'] ?? 'BLOCKED'),
            'next_pending_migration' => $migration['next_pending'] ?? null,
            'runtime_readiness' => $failed === [] ? 'TECHNICALLY_COMPLETE_REQUIRES_QA' : 'BLOCKED',
            'activation_authorized' => false,
            'sql_writes_executed' => false,
        ]);
    } finally {
        // MySQL must never retain an open transaction after a diagnostic.
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }

} catch (\Throwable) {
    // Never return DSNs, credentials, SQL diagnostics or private paths.
    $respond(500, ['ok' => false, 'error' => 'READONLY_INSPECTION_FAILED']);
}
