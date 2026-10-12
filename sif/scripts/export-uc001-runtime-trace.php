<?php

declare(strict_types=1);

// CLI-only, read-only, bounded and redacted trace discovery. No invoice issuance.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;

$result = ['uc' => 'UC-001', 'observed_at_utc' => gmdate('c'), 'source' => 'CONFIGURED_RUNTIME_DATABASE_READ_ONLY',
    'status' => 'PENDENT', 'production_evidence' => false, 'runtime_release_commit' => null,
    'scope' => 'Last 50 issuance audit events; no payload, actor, recipient, token, secret or connection details',
    'limits' => 'Trace metadata alone does not verify UI, fiscal eligibility, complete release, AEAT acceptance or deployment approval'];
$db = null;
try {
    $config = require dirname(__DIR__) . '/config/sif.php';
    $environment = (string) ($config['env'] ?? '');
    $expected = ['development' => 'sif_dev', 'preproduction' => 'sif_pre', 'production' => 'factures'];
    if (!isset($expected[$environment]) && $environment !== 'test') throw new RuntimeException('Unsupported audit environment');
    if ($environment === 'test') {
        $dsn = (string) ($config['db']['dsn'] ?? '');
        $options = [];
        if (!str_starts_with($dsn, 'mysql:')) throw new RuntimeException('Unsafe test driver');
        foreach (explode(';', substr($dsn, 6)) as $option) {
            if ($option === '') continue;
            if (!str_contains($option, '=')) throw new RuntimeException('Unsafe test option');
            [$key, $value] = array_map('trim', explode('=', $option, 2));
            if (!in_array($key, ['host', 'port', 'dbname', 'charset'], true) || isset($options[$key])) {
                throw new RuntimeException('Ambiguous test option');
            }
            $options[$key] = $value;
        }
        if (!in_array($options['host'] ?? '', ['127.0.0.1', 'localhost'], true)
            || preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $options['dbname'] ?? '') !== 1) {
            throw new RuntimeException('Unsafe test connection');
        }
    }
    $db = ConnectionFactory::make($config);
    $database = (string) $db->query('SELECT DATABASE()')->fetchColumn();
    if (($environment === 'test' && preg_match('/^sif_test(?:_[a-z0-9_]+)?$/D', $database) !== 1)
        || ($environment !== 'test' && $database !== $expected[$environment])) {
        throw new RuntimeException('Audit environment/database mismatch');
    }
    $result['environment'] = $environment;
    $release = getenv('SIF_RELEASE_COMMIT');
    $result['runtime_release_commit'] = is_string($release) && preg_match('/^[a-f0-9]{40}$/D', $release) === 1 ? $release : null;
    $result['runtime_code_sha256'] = [];
    foreach (['src/Service/InvoiceService.php', 'src/Repository/InvoiceRepository.php',
        'public/api/factures/issue.php', 'scripts/export-uc001-runtime-trace.php'] as $relative) {
        $result['runtime_code_sha256'][$relative] = hash_file('sha256', dirname(__DIR__) . '/' . $relative);
    }
    $db->exec('START TRANSACTION READ ONLY');
    $statement = $db->query(
        "SELECT ACTION, RESULT, SOURCE_ENVIRONMENT, SOURCE_CHANNEL, OCCURRED_AT,
                RESOURCE_ID, REQUEST_ID, CORRELATION_ID
         FROM sif_audit_event
         WHERE ACTION = 'ISSUE_INVOICE' AND RESOURCE_TYPE = 'FACTURA'
         ORDER BY OCCURRED_AT DESC, ID DESC LIMIT 50"
    );
    $events = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $uuid = (string) $row['RESOURCE_ID'];
        $counts = $db->prepare(
            "SELECT (SELECT COUNT(*) FROM factura WHERE UUID_FACTURA = ?) AS invoice_count,
                    (SELECT COUNT(*) FROM factura_registres WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA') AS alta_count,
                    (SELECT COUNT(*) FROM fiscal_queue WHERE UUID_FACTURA = ?) AS queue_count,
                    (SELECT COUNT(*) FROM document_job WHERE UUID_FACTURA = ? AND DOCUMENT_TYPE = 'PDF') AS pdf_job_count,
                    (SELECT COUNT(*) FROM operational_event WHERE UUID_FACTURA = ? AND OPERATION_TYPE IN ('ISSUE_INVOICE', 'ISSUE_INVOICE_BEFORE_PAYMENT')) AS operational_event_count"
        );
        $counts->execute(array_fill(0, 5, $uuid));
        $metadata = $counts->fetch(PDO::FETCH_ASSOC);
        $events[] = ['action' => (string) $row['ACTION'], 'result' => (string) $row['RESULT'],
            'source_environment' => (string) $row['SOURCE_ENVIRONMENT'], 'source_channel' => (string) $row['SOURCE_CHANNEL'],
            'occurred_at_database_raw' => (string) $row['OCCURRED_AT'],
            'event_timezone' => 'UNVERIFIED',
            'resource_ref_sha256' => hash('sha256', $uuid),
            'request_ref_sha256' => hash('sha256', (string) $row['REQUEST_ID']),
            'correlation_ref_sha256' => hash('sha256', (string) $row['CORRELATION_ID']),
            'persisted_counts' => array_map('intval', $metadata ?: [])];
    }
    $db->rollBack();
    $result['events'] = $events;
    $result['event_count'] = count($events);
    $result['production_evidence'] = $environment === 'production'
        && count(array_filter($events, static fn ($event) => in_array($event['source_environment'], ['PRODUCTION', 'PROD'], true))) > 0;
    $result['status'] = $events === [] ? 'TRACE_NOT_FOUND_PENDING' : 'TRACE_METADATA_OBSERVED';
} catch (Throwable $exception) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    $result['status'] = 'TRACE_UNAVAILABLE_PENDING';
    $result['error_code'] = 'UC001_RUNTIME_TRACE_UNAVAILABLE';
    // Intentionally never export raw driver exceptions, DSNs or payloads.
}
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
exit($result['status'] === 'TRACE_METADATA_OBSERVED' ? 0 : 2);
