<?php

declare(strict_types=1);

/**
 * TEMPORARY PAY-TEST ONLY. Three HTTP requests exercise the crash window
 * without shell, proc_open, TRUNCATE, migrations, AEAT HTTP or real invoices.
 * REMOVE THIS FILE, ITS TOKEN AND DB CONFIG VIA FTP AFTER THE TEST.
 */
use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\MigrationRunner;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\TfpdfPdfEngine;
use Prisma\Sif\Tests\Integration\IssueInvoiceTest;
use Prisma\Sif\Tests\Support\Fixtures;

@ini_set('display_errors', '0');
@ini_set('log_errors', '1');
header('Cache-Control: no-store, private, max-age=0');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function httpTestFail(string $message, int $status = 422): never
{
    http_response_code($status);
    echo '<h1>NO-GO / ERROR</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
    exit;
}

function httpTestAssert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('Verification failed: ' . $message);
    }
}

function httpTestCount(PDO $db, string $table): int
{
    if (!in_array($table, ['factura', 'factura_registres', 'fiscal_queue', 'document_job', 'factura_documents'], true)) {
        throw new LogicException('Unsupported count table');
    }
    return (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
}

function httpTestResult(array $details): void
{
    echo '<h1>PDF crash test — PAY TEST</h1><pre>'
        . htmlspecialchars(json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8')
        . '</pre><p>Desa aquesta evidència. Per continuar, torna a obrir aquesta pàgina i utilitza el pas següent.</p>';
}

function httpTestStateWrite(string $file, array $data): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $temporary = $file . '.new';
    if (file_put_contents($temporary, $json, LOCK_EX) === false || !chmod($temporary, 0600) || !rename($temporary, $file)) {
        throw new RuntimeException('Could not persist private test state');
    }
}

function httpTestJob(PDO $db, int $id): array
{
    $stmt = $db->prepare('SELECT * FROM document_job WHERE ID = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!is_array($row)) {
        throw new RuntimeException('Test document job not found');
    }
    return $row;
}

function httpTestKey(array $job): string
{
    return 'factures/' . strtolower((string) $job['UUID_FACTURA'])
        . '/pdf/' . substr(hash('sha256', (string) $job['GENERATOR_VERSION']), 0, 16)
        . '-' . strtolower((string) $job['UUID_JOB']) . '.pdf';
}

function httpTestProcessor(PDO $db, FiscalDocumentRendererInterface $renderer, DocumentStorageWriterInterface $storage): FiscalDocumentJobProcessor
{
    return new FiscalDocumentJobProcessor(
        $db, new TransactionRunner($db), new DocumentJobRepository(),
        $renderer, $storage, new DocumentRepository(),
        1, 10, 60, null, null, 'PDF'
    );
}

// A DNS/Host header alone is not authentication. Both runtime mode and an
// external one-time secret must agree, and the DB is separately allowlisted.
if (strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'pay-test.prisma.cat') {
    // Host gate precedes loading secrets; SIF_ENV is validated below.
    httpTestFail('Not found', 404);
}
if (empty($_SERVER['HTTPS']) || strtolower((string) $_SERVER['HTTPS']) === 'off') {
    httpTestFail('HTTPS required', 404);
}
if (!in_array(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')), ['GET', 'POST'], true)) {
    httpTestFail('Method not allowed', 405);
}

$sifRoot = dirname(__DIR__, 2);
require $sifRoot . '/config/load-runtime-secrets.php';
if (strtolower((string) (getenv('SIF_ENV') ?: '')) !== 'test'
    || strtolower((string) (getenv('SIF_AEAT_MODE') ?: '')) !== 'disabled'
    || getenv('SIF_AEAT_PRODUCTION_ENABLED') === '1') {
    httpTestFail('PAY-TEST with SIF_ENV=test and SIF_AEAT_MODE=disabled required', 404);
}

$privateCandidates = [
    $sifRoot . '/private',
    dirname($sifRoot) . '/private',
];
$privateCandidates = array_values(array_filter($privateCandidates, static fn ($p) => is_file($p . '/config/pdf-crash-http.token')));
if (count($privateCandidates) !== 1) {
    httpTestFail('Private one-time token missing or ambiguous', 404);
}
$private = realpath($privateCandidates[0]);
$webroot = realpath(dirname(__DIR__));
if ($private === false || $webroot === false
    || $private === $webroot
    || str_starts_with($private . DIRECTORY_SEPARATOR, $webroot . DIRECTORY_SEPARATOR)) {
    httpTestFail('Private root is not outside DocumentRoot', 404);
}
$tokenFile = $private . '/config/pdf-crash-http.token';
$token = trim((string) file_get_contents($tokenFile));
if (strlen($token) < 32) {
    httpTestFail('One-time token must contain at least 32 characters', 404);
}

if (strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'GET') {
    echo '<!doctype html><html lang="ca"><meta charset="UTF-8"><title>PDF crash E2E</title>';
    echo '<style>body{font:16px system-ui;max-width:780px;margin:3em auto;padding:1em}input,button{padding:.6em;margin:.4em}pre{white-space:pre-wrap}</style>';
    echo '<h1>Verificació PDF per FTP + HTTPS (només PAY-TEST)</h1>';
    echo '<p>Sense SSH, CLI ni execució de migracions. Cal una BD exclusiva sif_test_pdf_crash ja migrada i buida.</p>';
    echo '<p>Passos: 1) emetre i encuar; 2) tallar la petició després de publicar el PDF; 3) recuperar, verificar i fer replay. El pas 2 pot deixar la pantalla en blanc: és esperat.</p>';
    echo '<form method="post" autocomplete="off"><label>Token privat <input type="password" name="token" required minlength="32"></label>';
    foreach (['preflight' => '0. Comprovar requisits (només lectura)', 'start' => '1. Emetre i encuar', 'crash' => '2. Simular caiguda HTTP', 'recover' => '3. Recuperar i verificar'] as $action => $label) {
        echo '<button name="action" type="submit" value="' . $action . '">' . $label . '</button>';
    }
    echo '</form><p>Eliminar aquest PHP, el token i el fitxer de credencials privades quan acabi la prova.</p>';
    exit;
}

$provided = (string) ($_POST['token'] ?? '');
if ($provided === '' || !hash_equals($token, $provided)) {
    httpTestFail('Forbidden', 403);
}
$action = (string) ($_POST['action'] ?? '');
if (!in_array($action, ['preflight', 'start', 'crash', 'recover'], true)) {
    httpTestFail('Unknown phase');
}
@chmod($tokenFile, 0600);

try {
    if (!extension_loaded('pdo_mysql') || !extension_loaded('mbstring') || !class_exists('DOMDocument')) {
        throw new RuntimeException('PHP pdo_mysql, mbstring and DOM are required');
    }
    require $sifRoot . '/tests/bootstrap.php';

    // This isolated secret must NOT be runtime-secrets.ini. It grants access
    // solely to a separate disposable database, never sif_test/dev/pre/prod.
    $dbFile = $private . '/config/pdf-crash-db.ini';
    if (!is_file($dbFile) || !is_readable($dbFile)) {
        throw new RuntimeException('Private pdf-crash-db.ini is missing');
    }
    $dbIni = parse_ini_file($dbFile, false, INI_SCANNER_RAW);
    if (!is_array($dbIni)) {
        throw new RuntimeException('Invalid private DB configuration');
    }
    $dsn = (string) ($dbIni['dsn'] ?? '');
    if (preg_match('/^mysql:host=[a-zA-Z0-9.-]+;dbname=sif_test_pdf_crash;charset=utf8mb4$/D', $dsn) !== 1
        || trim((string) ($dbIni['user'] ?? '')) === ''
        || trim((string) ($dbIni['password'] ?? '')) === '') {
        throw new RuntimeException('Only separate sif_test_pdf_crash credentials are allowed');
    }
    $db = ConnectionFactory::make(['db' => [
        'dsn' => $dsn, 'user' => (string) $dbIni['user'], 'password' => (string) $dbIni['password'],
    ]]);
    httpTestAssert($db->query('SELECT DATABASE()')->fetchColumn() === 'sif_test_pdf_crash', 'actual DB identity');

    $migration = new MigrationRunner($sifRoot . '/database');
    $inspection = $migration->inspect($db); // READ ONLY; no migrate(), no fresh().
    httpTestAssert($inspection !== [] && !in_array(false, $inspection, true), 'schema already migrated and verified');
    $engine = new TfpdfPdfEngine(
        $sifRoot . '/vendor/tfpdf/tfpdf.php',
        $sifRoot . '/vendor/tfpdf/font/unifont'
    );

    if ($action === 'preflight') {
        httpTestAssert(is_writable($private), 'private folder must be writable');
        $counts = [];
        foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job', 'factura_documents'] as $table) {
            $counts[$table] = httpTestCount($db, $table);
            httpTestAssert($counts[$table] === 0, 'dedicated test DB contains rows: ' . $table);
        }
        httpTestResult([
            'ok' => true, 'phase' => 'READ_ONLY_PREFLIGHT',
            'database' => 'sif_test_pdf_crash',
            'schema_verified' => true, 'tfpdf_available' => true,
            'db_counts' => $counts, 'sql_writes' => false,
            'next' => 'After checking the separate database and FTP paths, choose phase 1.',
        ]);
        exit;
    }

    $testRoot = $private . '/pdf-crash-e2e';
    if (!is_dir($testRoot) && !mkdir($testRoot, 0700, true)) {
        throw new RuntimeException('Private evidence folder cannot be created');
    }
    httpTestAssert(!is_link($testRoot), 'private test directory must not be a symlink');
    @chmod($testRoot, 0700);
    $lock = fopen($testRoot . '/run.lock', 'c+');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Another HTTP test phase is running');
    }
    @chmod($testRoot . '/run.lock', 0600);
    $stateFile = $testRoot . '/state.json';
    $state = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true, 512, JSON_THROW_ON_ERROR) : null;
    httpTestAssert($state === null || is_array($state), 'valid private state file');

    $renderer = new class($engine) implements FiscalDocumentRendererInterface {
        public function __construct(private TfpdfPdfEngine $engine) {}
        public function render(array $snapshot, array $job): array
        {
            $label = htmlspecialchars((string) ($snapshot['invoice']['num_visible'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            return [
                'contents' => $this->engine->renderHtml('<!doctype html><html><body><h1>PDF sintetic ' . $label . '</h1><p>Prova sense validesa fiscal - caiguda abans del commit.</p></body></html>'),
                'extension' => 'pdf',
            ];
        }
    };
    $documentsRoot = $testRoot . '/documents';
    if (!is_dir($documentsRoot) && !mkdir($documentsRoot, 0700, true)) {
        throw new RuntimeException('Private PDF test storage cannot be created');
    }
    httpTestAssert(!is_link($documentsRoot), 'PDF test storage must not be a symlink');
    @chmod($documentsRoot, 0700);
    $storage = new PrivateDocumentWriter($documentsRoot);

    if ($action === 'start') {
        httpTestAssert($state === null, 'run already exists; do not erase it automatically');
        foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job', 'factura_documents'] as $table) {
            httpTestAssert(httpTestCount($db, $table) === 0, 'dedicated DB must have no existing ' . $table . ' rows');
        }
        $runId = bin2hex(random_bytes(12));
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'TEST|PDF-HTTP-CRASH|' . $runId,
            'source_channel' => 'INTRANET',
        ]);
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
        httpTestAssert(($issued['ok'] ?? false) === true && ($issued['document_status'] ?? '') === 'PENDING', 'atomic fiscal issuance + PDF PENDING');
        httpTestAssert(($issued['document_job']['type'] ?? '') === 'PDF', 'single PDF job');
        foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job'] as $table) {
            httpTestAssert(httpTestCount($db, $table) === 1, 'one ' . $table);
        }
        httpTestAssert(httpTestCount($db, 'factura_documents') === 0, 'no document before PDF worker');
        httpTestStateWrite($stateFile, [
            'phase' => 'issued', 'run_id' => $runId,
            'uuid_factura' => $issued['uuid_factura'],
            'num_visible' => $issued['num_visible'],
            'fiscal_order' => $issued['fiscal_order'],
            'uuid_job' => $issued['document_job']['uuid_job'],
            'job_id' => $issued['document_job']['id'],
        ]);
        httpTestResult(['ok' => true, 'phase' => 'ISSUED_AND_QUEUED', 'invoice_count' => 1, 'document_job_count' => 1, 'documents_ready' => 0]);
    } elseif ($action === 'crash') {
        httpTestAssert(($state['phase'] ?? '') === 'issued', 'must complete phase 1 first');
        $job = httpTestJob($db, (int) $state['job_id']);
        httpTestAssert((string) $job['UUID_JOB'] === (string) $state['uuid_job']
            && $job['STATUS'] === 'PENDING' && httpTestCount($db, 'document_job') === 1, 'exact pending test job');
        httpTestStateWrite($stateFile, array_merge($state, ['phase' => 'crash_requested']));
        $crashingStorage = new class($storage) implements DocumentStorageWriterInterface {
            public function __construct(private PrivateDocumentWriter $inner) {}
            public function readVerifiedIfExists(string $key): ?array { return $this->inner->readVerifiedIfExists($key); }
            public function writeVerified(string $key, string $contents): array
            {
                $result = $this->inner->writeVerified($key, $contents);
                // HTTP request termination after the immutable hard-link
                // publication. The SQL registration transaction is not entered.
                exit(92);
            }
        };
        httpTestProcessor($db, $renderer, $crashingStorage)->processNext();
        throw new RuntimeException('No crash occurred at the expected publication boundary');
    } else {
        httpTestAssert(($state['phase'] ?? '') === 'crash_requested', 'HTTP crash phase was not requested');
        $job = httpTestJob($db, (int) $state['job_id']);
        httpTestAssert($job['STATUS'] === 'PROCESSING'
            && (int) $job['ATTEMPTS'] === 1
            && $job['UUID_JOB'] === $state['uuid_job'], 'job still PROCESSING after HTTP termination');
        httpTestAssert(httpTestCount($db, 'factura_documents') === 0, 'no document SQL commit before recovery');
        foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job'] as $table) {
            httpTestAssert(httpTestCount($db, $table) === 1, 'fiscal graph preserved after crash: ' . $table);
        }
        $key = httpTestKey($job);
        $original = $storage->readVerifiedIfExists($key);
        httpTestAssert(is_array($original), 'published physical PDF exists');
        $bytes = $original['contents'];
        $hash = hash('sha256', $bytes);
        httpTestAssert(str_starts_with($bytes, '%PDF-') && str_contains($bytes, '%%EOF')
            && str_contains($bytes, '/CreationDate'), 'real tFPDF structure');
        httpTestAssert(hash_equals($hash, (string) $original['hash']), 'original SHA-256');
        $stale = $db->prepare("UPDATE document_job SET LOCKED_AT = '2026-01-01 00:00:00.000000' WHERE ID = ? AND STATUS = 'PROCESSING' AND ATTEMPTS = 1");
        $stale->execute([(int) $state['job_id']]);
        httpTestAssert($stale->rowCount() === 1, 'only synthetic test job lease updated');

        $neverRenderer = new class implements FiscalDocumentRendererInterface {
            public bool $called = false;
            public function render(array $snapshot, array $job): array
            {
                $this->called = true;
                throw new RuntimeException('Recover must NOT invoke renderer again');
            }
        };
        $processor = httpTestProcessor($db, $neverRenderer, $storage);
        $recovered = $processor->processNext();
        httpTestAssert(is_array($recovered) && ($recovered['ok'] ?? false) === true
            && ($recovered['status'] ?? '') === 'COMPLETED'
            && ($recovered['storage_reused'] ?? false) === true
            && $neverRenderer->called === false
            && ($recovered['uuid_job'] ?? '') === $state['uuid_job']
            && hash_equals($hash, (string) ($recovered['output_hash'] ?? '')), 'recover original immutable bytes only');

        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'TEST|PDF-HTTP-CRASH|' . $state['run_id'],
            'source_channel' => 'INTRANET',
        ]);
        $replay = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);
        httpTestAssert(($replay['idempotency_reused'] ?? false) === true
            && ($replay['uuid_factura'] ?? '') === $state['uuid_factura']
            && ($replay['num_visible'] ?? '') === $state['num_visible']
            && ($replay['fiscal_order'] ?? null) === $state['fiscal_order']
            && ($replay['document_job']['uuid_job'] ?? '') === $state['uuid_job']
            && ($replay['status']['pdf'] ?? '') === 'COMPLETED', 'idempotent fiscal replay');

        $finalJob = httpTestJob($db, (int) $state['job_id']);
        $doc = $db->query('SELECT PATH_FITXER, HASH_FITXER, ESTAT FROM factura_documents LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        httpTestAssert($finalJob['STATUS'] === 'COMPLETED' && (int) $finalJob['ATTEMPTS'] === 2
            && is_array($doc) && $doc['ESTAT'] === 'READY'
            && $doc['PATH_FITXER'] === $key
            && hash_equals((string) $doc['HASH_FITXER'], $hash)
            && hash_equals((string) $finalJob['OUTPUT_HASH'], $hash), 'one COMPLETED job + one READY document with original hash');
        $again = $storage->readVerifiedIfExists($key);
        httpTestAssert(is_array($again) && hash_equals($bytes, $again['contents']), 'original PDF bytes unchanged');
        httpTestAssert($processor->processNext() === null, 'no additional document job');
        foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job', 'factura_documents'] as $table) {
            httpTestAssert(httpTestCount($db, $table) === 1, 'no duplicates in ' . $table);
        }
        httpTestStateWrite($stateFile, array_merge($state, [
            'phase' => 'passed',
            'sha256' => $hash,
            'size' => strlen($bytes),
        ]));
        httpTestAssert(unlink($tokenFile), 'one-time token consumed');
        httpTestResult([
            'ok' => true, 'phase' => 'PASS_HTTP_REQUEST_TERMINATION',
            'same_original_sha256' => $hash, 'size' => strlen($bytes),
            'renderer_called_on_recovery' => false,
            'invoice_count' => 1, 'fiscal_record_count' => 1,
            'fiscal_queue_count' => 1, 'document_job_count' => 1,
            'ready_pdf_count' => 1, 'replay_reused_invoice' => true,
            'token_consumed' => true,
            'limit' => 'HTTP exit simulates a failed request; does not prove OS power-loss or PDF QR optical readback.',
        ]);
    }
} catch (Throwable $error) {
    error_log('SIF PAY-TEST PDF crash verification: ' . $error->getMessage());
    httpTestFail('Fail closed. Review private server error log and synthetic test state; no fiscal database was reset.');
}
