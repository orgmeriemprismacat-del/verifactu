<?php
declare(strict_types=1);

/**
 * UC-044: operator-only, DEV-only, strictly read-only relation discrepancy preview.
 * Usage: php sif/scripts/inspect-fact-relations-uc044.php UUID_FACTURA
 * Requires SELECT-only SIF/WEB credentials; output contains counts and reason codes only.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\InvoiceReadRepository;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\FactRelationAuditPolicy;

try {
    if ($argc !== 2) {
        throw new RuntimeException('UUID_REQUIRED');
    }
    $uuid = strtolower(trim((string) $argv[1]));
    if (preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D', $uuid) !== 1) {
        throw new RuntimeException('INVALID_UUID');
    }
    // Load the environment selector without requiring the application's fiscal
    // write credentials. Both PDO connections below use dedicated read accounts.
    require dirname(__DIR__) . '/config/load-runtime-secrets.php';
    if (!in_array(strtolower(trim((string) (getenv('SIF_ENV') ?: ''))), ['dev', 'development'], true)) {
        throw new RuntimeException('DEV_ONLY');
    }
    $sifReadDsn = trim((string) (getenv('UC044_SIF_READ_DSN') ?: ''));
    $sifReadUser = trim((string) (getenv('UC044_SIF_READ_USER') ?: ''));
    $sifReadPassword = getenv('UC044_SIF_READ_PASSWORD');
    if ($sifReadDsn === '' || $sifReadUser === ''
        || !is_string($sifReadPassword) || $sifReadPassword === ''
        || preg_match('/(?:^|;)dbname=sif_dev(?:;|$)/i', $sifReadDsn) !== 1) {
        throw new RuntimeException('SIF_READ_ONLY_CONFIG_REQUIRED');
    }
    $dsn = trim((string) (getenv('WEB_BRIDGE_DEV_DSN') ?: ''));
    $user = trim((string) (getenv('WEB_BRIDGE_DEV_USER') ?: ''));
    $password = getenv('WEB_BRIDGE_DEV_PASSWORD');
    if ($dsn === '' || $user === '' || !is_string($password) || $password === ''
        || preg_match('/(?:^|;)dbname=web_dev(?:;|$)/i', $dsn) !== 1) {
        throw new RuntimeException('WEB_READ_ONLY_CONFIG_REQUIRED');
    }
    // Dedicated SELECT-only DB accounts must be provisioned by operations.
    // The CLI never falls back to the fiscal application's write-capable SIF account.
    $sif = ConnectionFactory::make(['db'=>[
        'dsn'=>$sifReadDsn,'user'=>$sifReadUser,'password'=>$sifReadPassword,
    ]]);
    $web = ConnectionFactory::make(['db'=>['dsn'=>$dsn,'user'=>$user,'password'=>$password]]);
    foreach ([$sif,$web] as $connection) {
        $connection->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
        $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
    }
    if ($sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev'
        || $web->query('SELECT DATABASE()')->fetchColumn() !== 'web_dev') {
        throw new RuntimeException('DEV_DATABASE_PAIR_REQUIRED');
    }
    $invoice = $sif->prepare('SELECT UUID_FACTURA FROM factura WHERE UUID_FACTURA = ? LIMIT 2');
    $invoice->execute([$uuid]);
    if (count($invoice->fetchAll(PDO::FETCH_ASSOC)) !== 1) {
        throw new RuntimeException('INVOICE_NOT_UNIQUE_OR_NOT_FOUND');
    }
    $relations = (new InvoiceReadRepository())->findResolvedRelations($sif, $uuid);
    if (count($relations) > 200) {
        throw new RuntimeException('TOO_MANY_SIF_RELATIONS');
    }
    $sourceIds = [];
    foreach ($relations as $relation) {
        if (strtoupper(trim((string) ($relation['SOURCE_TYPE'] ?? ''))) !== 'INSCRIPCIO') {
            continue;
        }
        $raw = (string) ($relation['SOURCE_ID'] ?? '');
        if (preg_match('/^[1-9][0-9]{0,9}$/D', $raw) === 1 && (int) $raw <= 2147483647) {
            $sourceIds[(int) $raw] = true;
        }
    }
    $webSources = [];
    if ($sourceIds !== []) {
        $ids = array_keys($sourceIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $web->prepare("SELECT ID, FACTURA_RELACIONADA FROM inscripcions WHERE ID IN ($placeholders) LIMIT 201");
        $stmt->execute($ids);
        $webSources = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($webSources) > 200) {
            throw new RuntimeException('TOO_MANY_WEB_SOURCES');
        }
    }
    // WEB.SIF_UUID_FACTURA uses ascii_bin; historical mixed-case UUIDs must
    // remain visible to this inspector, consistently with the integrated writer.
    // This is a DEV/SELECT-only diagnostic; benchmark the LOWER predicate on real data.
    $stmt = $web->prepare('SELECT FACTURA_RELACIONADA, SIF_UUID_FACTURA, SYNC_STATE FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA) = ? LIMIT 501');
    $stmt->execute([$uuid]);
    $webLinks = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($webLinks) > 500) {
        throw new RuntimeException('TOO_MANY_WEB_LINKS');
    }
    $result = (new FactRelationAuditPolicy())->inspect($uuid, $relations, $webSources, $webLinks, true);
    echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    // Never leak credentials, SQL, personal IDs or invoice data in CLI output.
    echo json_encode([
        'status' => 'REVIEW_REQUIRED', 'read_only' => true,
        'ready_for_write' => false,
        'payment_authorized' => false,
        'fiscal_mutation_authorized' => false,
        'individual_invoice_access_authorized' => false,
        'reason_codes' => ['UC044_READ_PREVIEW_UNAVAILABLE'],
        'cross_database_atomic_snapshot' => false,
    ], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(2);
}
