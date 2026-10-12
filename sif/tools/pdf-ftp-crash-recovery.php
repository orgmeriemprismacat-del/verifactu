<?php

declare(strict_types=1);

/**
 * MANUAL FTP DEPLOY ONLY, NOT PART OF public/ RELEASE.
 * Upload temporarily to public/maintenance/pdf-ftp-crash-recovery.php on PAY-TEST.
 * One-time HTTPS diagnostic with an isolated synthetic invoice in sif_test*.
 * Never run on production/preproduction/development; no shell, no TRUNCATE.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

if (PHP_SAPI === 'cli'
    || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'pay-test.prisma.cat'
    || !(isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off'
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
) {
    http_response_code(404);
    exit('Not found');
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'GET') {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="ca"><meta charset="UTF-8"><title>Prova PDF crash PAY-TEST</title>'
        . '<body><h1>Prova temporal PDF — PAY-TEST</h1>'
        . '<p>Només amb una BD de prova aïllada i sense workers automàtics.</p>'
        . '<form method="post" autocomplete="off">'
        . '<label>Token privat: <input type="password" name="token" minlength="32" required></label>'
        . '<select name="action"><option value="preflight">0. Preflight</option>'
        . '<option value="prepare">1. Emissió + job</option>'
        . '<option value="publish_crash">2. Publicació i caiguda (HTTP 503 esperat)</option>'
        . '<option value="recover">3. Recuperació</option>'
        . '<option value="verify">4. Replay i verificació final</option></select>'
        . '<button type="submit">Executar pas</button></form>'
        . '<p>Eliminar aquest PHP i el token per FTP en acabar. No hi ha dades reals.</p>'
        . '</body></html>';
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Method not allowed');
}

header('Content-Type: application/json; charset=UTF-8');
require dirname(__DIR__, 2) . '/config/load-runtime-secrets.php';

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\DocumentJobRepository;
use Prisma\Sif\Repository\DocumentRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\OperationalEventRepository;
use Prisma\Sif\Repository\PaymentRepository;
use Prisma\Sif\Service\FiscalDocumentJobProcessor;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\InvoiceService;
use Prisma\Sif\Service\PaymentPayloadValidator;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\TfpdfPdfEngine;

require dirname(__DIR__, 2) . '/src/autoload.php';

$lockHandle = null;
try {
    $config = require dirname(__DIR__, 2) . '/config/sif.php';
    if (($config['env'] ?? '') !== 'test' || (string) getenv('SIF_ENV') !== 'test') {
        throw new RuntimeException('NOT_TEST_ENV');
    }

    // Fail closed: tests never touch the application's other fiscal schemas.
    $dsn = (string) ($config['db']['dsn'] ?? '');
    $dsnOptions = [];
    if (!str_starts_with($dsn, 'mysql:')) {
        throw new RuntimeException('TEST_MYSQL_REQUIRED');
    }
    foreach (explode(';', substr($dsn, 6)) as $piece) {
        if (str_contains($piece, '=')) {
            [$name, $value] = explode('=', $piece, 2);
            $dsnOptions[strtolower(trim($name))] = trim($value);
        }
    }
    if (!in_array(strtolower((string) ($dsnOptions['host'] ?? '')), ['localhost', '127.0.0.1'], true)
        || !in_array((string) ($dsnOptions['dbname'] ?? ''), ['sif_test', 'sif_test_pdf_ftp'], true)
    ) {
        throw new RuntimeException('UNSAFE_TEST_DSN');
    }

    $applicationRoot = dirname(__DIR__, 2);
    $tokenCandidates = [
        $applicationRoot . '/private/config/pdf-crash-ftp.token',
        dirname($applicationRoot) . '/private/config/pdf-crash-ftp.token',
    ];
    $existing = array_values(array_filter($tokenCandidates, 'is_file'));
    if (count($existing) !== 1 || !is_readable($existing[0])) {
        throw new RuntimeException('PRIVATE_TOKEN_NOT_CONFIGURED');
    }
    $tokenFile = $existing[0];
    $actualToken = trim((string) file_get_contents($tokenFile));
    $supplied = (string) ($_POST['token'] ?? '');
    if (strlen($actualToken) < 32 || strlen($supplied) < 32
        || !hash_equals($actualToken, $supplied)
    ) {
        throw new RuntimeException('INVALID_TOKEN');
    }
    // Separate operator opt-in: a token alone never authorizes fiscal test writes.
    // The scheduler/AEAT worker isolation cannot be verified purely through FTP.
    $approvalFile = dirname($tokenFile) . '/pdf-crash-ftp.approved';
    $approval = is_file($approvalFile) && is_readable($approvalFile)
        ? trim((string) file_get_contents($approvalFile)) : '';
    if (!hash_equals('PAY_TEST_ONLY_NO_WORKERS_AND_SYNTHETIC_INVOICES', $approval)) {
        throw new RuntimeException('TEST_OPERATOR_APPROVAL_REQUIRED');
    }

    $action = (string) ($_POST['action'] ?? '');
    if (!in_array($action, ['preflight', 'prepare', 'publish_crash', 'recover', 'verify'], true)) {
        throw new RuntimeException('UNKNOWN_ACTION');
    }
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $privateDir = realpath(dirname($tokenFile));
    $documentStorage = realpath((string) ($config['documents']['root'] ?? ''));
    if ($documentRoot === false || $privateDir === false || $documentStorage === false
        || str_starts_with($privateDir . '/', rtrim($documentRoot, '/') . '/')
        || str_starts_with($documentStorage . '/', rtrim($documentRoot, '/') . '/')
        || !is_writable($documentStorage)
    ) {
        throw new RuntimeException('PRIVATE_STORAGE_NOT_READY');
    }

    // Serialize the HTTP phases; lock is auto-released by the forced exit.
    $lockHandle = fopen($privateDir . '/pdf-crash-ftp.lock', 'c');
    if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('TEST_ALREADY_RUNNING');
    }
    $runId = substr(hash('sha256', $actualToken), 0, 16);
    $statePath = $privateDir . '/pdf-crash-ftp-' . $runId . '.json';
    $db = ConnectionFactory::make($config);
    if (!in_array((string) $db->query('SELECT DATABASE()')->fetchColumn(),
        ['sif_test', 'sif_test_pdf_ftp'], true)) {
        throw new RuntimeException('TEST_SCHEMA_MISMATCH');
    }
    $jobRepo = new DocumentJobRepository();
    $issuer = pdfCrashTestIssuer($db);
    $payload = pdfCrashTestPayload($actualToken);
    $state = is_file($statePath)
        ? json_decode((string) file_get_contents($statePath), true, 512, JSON_THROW_ON_ERROR)
        : null;
    if ($state !== null && (!is_array($state) || ($state['run_id'] ?? '') !== $runId)) {
        throw new RuntimeException('TEST_STATE_INVALID');
    }

    if ($action === 'preflight') {
        // Never call TestDatabase::fresh, which runs migrations and TRUNCATE.
        foreach (['factura', 'factura_registres', 'fiscal_queue',
            'document_job', 'factura_documents'] as $table) {
            $db->query('SELECT 1 FROM ' . $table . ' LIMIT 1');
        }
        $active = (int) $db->query(
            "SELECT COUNT(*) FROM document_job WHERE STATUS IN ('PENDING','RETRY','PROCESSING')"
        )->fetchColumn();
        pdfCrashTestResult([
            'ok' => true, 'step' => 'preflight', 'php' => PHP_VERSION,
            'mysql_test_only' => true, 'document_storage_private' => true,
            'other_active_document_jobs' => $active,
            'ready_for_prepare' => $active === 0 || $state !== null,
            'no_migrations_or_truncates' => true,
            'note' => 'Operator must disable schedulers/workers in isolated PAY-TEST before running',
        ]);
    }

    if ($action === 'prepare') {
        if ($state !== null) {
            pdfCrashTestResult(['ok' => true, 'step' => 'prepare',
                'existing_phase' => $state['phase'], 'idempotent_prepare' => true]);
        }
        pdfCrashAssertNoOtherJobs($db, null);
        $invoice = $issuer->issueInvoice($payload);
        if (($invoice['ok'] ?? false) !== true || ($invoice['document_status'] ?? '') !== 'PENDING') {
            throw new RuntimeException('INITIAL_DOCUMENT_JOB_NOT_PENDING');
        }
        $uuid = (string) $invoice['uuid_factura'];
        pdfCrashAssertCounts($db, $uuid, [1, 1, 1, 1, 0]);
        $state = [
            'run_id' => $runId, 'phase' => 'PREPARED', 'invoice_uuid' => $uuid,
            'job_id' => (int) $invoice['document_job']['id'],
            'uuid_job' => (string) $invoice['document_job']['uuid_job'],
            'invoice_number' => (string) $invoice['num_visible'],
            'fiscal_order' => (string) $invoice['fiscal_order'],
            'version' => (string) $invoice['document_job']['generator_version'],
        ];
        pdfCrashWriteState($statePath, $state);
        pdfCrashTestResult(['ok' => true, 'step' => 'prepare',
            'phase' => 'PREPARED', 'invoice_uuid' => $uuid,
            'one_invoice_one_job' => true, 'fiscal_queue_count' => 1]);
    }

    if (!is_array($state)) {
        throw new RuntimeException('RUN_PREPARE_FIRST');
    }
    $uuid = (string) $state['invoice_uuid'];
    $jobId = (int) $state['job_id'];
    $key = 'factures/' . strtolower($uuid) . '/pdf/'
        . substr(hash('sha256', (string) $state['version']), 0, 16)
        . '-' . strtolower((string) $state['uuid_job']) . '.pdf';
    $writer = new PrivateDocumentWriter($documentStorage);

    if ($action === 'publish_crash') {
        if ($state['phase'] !== 'PREPARED') {
            throw new RuntimeException('CRASH_STEP_ALREADY_STARTED');
        }
        pdfCrashAssertNoOtherJobs($db, $uuid);
        pdfCrashAssertCounts($db, $uuid, [1, 1, 1, 1, 0]);
        $engine = new TfpdfPdfEngine(
            $applicationRoot . '/vendor/tfpdf/tfpdf.php',
            $applicationRoot . '/vendor/tfpdf/font/unifont'
        );
        $renderer = new class($engine) implements FiscalDocumentRendererInterface {
            public function __construct(private TfpdfPdfEngine $engine) {}
            public function render(array $snapshot, array $job): array {
                $html = '<html><body><h1>PROVA SINTETICA FTP — SENSE VALIDESA FISCAL</h1>'
                    . '<p>Caiguda entre publicacio immutable i commit SQL.</p></body></html>';
                return ['contents' => $this->engine->renderHtml($html), 'extension' => 'pdf'];
            }
        };
        $crashStorage = new class($writer, $statePath, $state) implements DocumentStorageWriterInterface {
            public function __construct(
                private PrivateDocumentWriter $inner,
                private string $statePath,
                private array $state
            ) {}
            public function readVerifiedIfExists(string $key): ?array {
                return $this->inner->readVerifiedIfExists($key);
            }
            public function writeVerified(string $key, string $bytes): array {
                $published = $this->inner->writeVerified($key, $bytes);
                if ($published['reused'] !== false) {
                    throw new RuntimeException('UNEXPECTED_ALREADY_PUBLISHED_DOCUMENT');
                }
                $this->state['phase'] = 'PUBLISHED';
                $this->state['storage_key'] = $key;
                $this->state['original_hash'] = $published['hash'];
                $this->state['original_size'] = $published['size'];
                pdfCrashWriteState($this->statePath, $this->state);
                // Genuine request termination, before registerDocument/SQL commit.
                http_response_code(503);
                echo json_encode(['ok' => false, 'step' => 'publish_crash',
                    'expected_abort' => true,
                    'message' => 'File published; process terminated before SQL document commit'],
                    JSON_THROW_ON_ERROR);
                exit(92);
            }
        };
        (new FiscalDocumentJobProcessor(
            $db, new TransactionRunner($db), $jobRepo, $renderer,
            $crashStorage, new DocumentRepository(), 1, 10, 60, null, null, 'PDF'
        ))->processNext();
        throw new RuntimeException('EXPECTED_CRASH_NOT_REACHED');
    }

    if ($action === 'recover') {
        if ($state['phase'] !== 'PUBLISHED') {
            throw new RuntimeException('RUN_PUBLISH_CRASH_FIRST');
        }
        pdfCrashAssertNoOtherJobs($db, $uuid);
        pdfCrashAssertCounts($db, $uuid, [1, 1, 1, 1, 0]);
        $job = $jobRepo->findById($db, $jobId);
        if ($job === null || $job['STATUS'] !== 'PROCESSING'
            || (int) $job['ATTEMPTS'] !== 1 || (string) $job['UUID_JOB'] !== $state['uuid_job']
        ) {
            throw new RuntimeException('EXPECTED_CRASHED_LEASE_NOT_FOUND');
        }
        $before = $writer->readVerifiedIfExists($key);
        if ($before === null || !hash_equals($state['original_hash'], $before['hash'])
            || (int) $before['size'] !== (int) $state['original_size']
        ) {
            throw new RuntimeException('ORIGINAL_BYTES_INVALID');
        }
        $db->prepare("UPDATE document_job SET LOCKED_AT = '2026-01-01 00:00:00.000000'
                      WHERE ID = ? AND UUID_FACTURA = ? AND STATUS = 'PROCESSING' AND ATTEMPTS = 1")
           ->execute([$jobId, $uuid]);
        $noRerender = new class implements FiscalDocumentRendererInterface {
            public bool $called = false;
            public function render(array $snapshot, array $job): array {
                $this->called = true;
                throw new RuntimeException('RENDERER_MUST_NOT_BE_CALLED');
            }
        };
        $worker = new FiscalDocumentJobProcessor(
            $db, new TransactionRunner($db), $jobRepo, $noRerender, $writer,
            new DocumentRepository(), 1, 10, 60, null, null, 'PDF'
        );
        $result = $worker->processNext();
        $after = $writer->readVerifiedIfExists($key);
        if (($result['ok'] ?? false) !== true || ($result['status'] ?? '') !== 'COMPLETED'
            || (int) ($result['job_id'] ?? 0) !== $jobId
            || ($result['storage_reused'] ?? false) !== true || $noRerender->called
            || $after === null || $before['contents'] !== $after['contents']
            || !hash_equals($before['hash'], $after['hash'])
            || !hash_equals($before['hash'], (string) ($result['output_hash'] ?? ''))
        ) {
            throw new RuntimeException('EXACT_PDF_RECOVERY_FAILED');
        }
        pdfCrashAssertCounts($db, $uuid, [1, 1, 1, 1, 1]);
        $row = $db->prepare("SELECT j.STATUS, j.ATTEMPTS, j.OUTPUT_HASH, f.HASH_FITXER
                             FROM document_job j JOIN factura_documents f
                             ON f.ID = j.FACTURA_DOCUMENT_ID
                             WHERE j.ID = ? AND j.UUID_FACTURA = ?");
        $row->execute([$jobId, $uuid]);
        $stored = $row->fetch(PDO::FETCH_ASSOC);
        if (!is_array($stored) || $stored['STATUS'] !== 'COMPLETED'
            || (int) $stored['ATTEMPTS'] !== 2
            || !hash_equals($before['hash'], $stored['OUTPUT_HASH'])
            || !hash_equals($before['hash'], $stored['HASH_FITXER'])
        ) {
            throw new RuntimeException('DOCUMENT_SQL_FINALIZATION_FAILED');
        }
        $state['phase'] = 'RECOVERED';
        pdfCrashWriteState($statePath, $state);
        pdfCrashTestResult(['ok' => true, 'step' => 'recover',
            'same_original_bytes' => true, 'same_sha256' => true,
            'no_rerender' => true, 'one_completed_job' => true,
            'sha256' => $before['hash']]);
    }

    if ($action === 'verify') {
        if ($state['phase'] !== 'RECOVERED') {
            throw new RuntimeException('RUN_RECOVER_FIRST');
        }
        pdfCrashAssertNoOtherJobs($db, $uuid);
        $again = $issuer->issueInvoice($payload);
        pdfCrashAssertCounts($db, $uuid, [1, 1, 1, 1, 1]);
        $read = $writer->readVerifiedIfExists($key);
        $actualJob = $jobRepo->findById($db, $jobId);
        if (($again['idempotency_reused'] ?? false) !== true
            || (string) $again['uuid_factura'] !== $uuid
            || (string) $again['num_visible'] !== (string) $state['invoice_number']
            || (string) $again['fiscal_order'] !== (string) $state['fiscal_order']
            || (string) $again['document_job']['uuid_job'] !== (string) $state['uuid_job']
            || $again['status']['pdf'] !== 'COMPLETED'
            || ($actualJob['STATUS'] ?? '') !== 'COMPLETED'
            || $read === null || !hash_equals((string) $state['original_hash'], $read['hash'])
        ) {
            throw new RuntimeException('INVOICE_IDEMPOTENCY_REPLAY_FAILED');
        }
        $state['phase'] = 'VERIFIED';
        pdfCrashWriteState($statePath, $state);
        if (!unlink($tokenFile)) {
            throw new RuntimeException('TEST_PASS_BUT_TOKEN_REMOVAL_FAILED');
        }
        pdfCrashTestResult([
            'ok' => true, 'step' => 'verify', 'result' => 'PASS',
            'same_invoice_and_fiscal_order' => true, 'same_uuid_job' => true,
            'same_pdf_bytes_and_sha256' => true, 'one_job_and_one_document' => true,
            'fiscal_graph_unchanged' => true, 'token_consumed' => true,
            'sha256' => $read['hash'],
        ]);
    }
} catch (Throwable $error) {
    error_log('SIF PDF FTP crash test: ' . $error->getMessage());
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'TEST_NOT_PASSED',
        'note' => 'See private server log. Do not deploy to PRE/PROD or claim PASS.'],
        JSON_THROW_ON_ERROR);
} finally {
    if (is_resource($lockHandle)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}

function pdfCrashTestResult(array $result): never {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function pdfCrashWriteState(string $path, array $state): void {
    $tmp = tempnam(dirname($path), '.pdf-ftp-');
    if ($tmp === false) {
        throw new RuntimeException('CANNOT_CREATE_PRIVATE_TEST_STATE');
    }
    try {
        chmod($tmp, 0600);
        if (file_put_contents($tmp, json_encode($state, JSON_THROW_ON_ERROR), LOCK_EX) === false
            || !rename($tmp, $path)
        ) {
            throw new RuntimeException('CANNOT_SAVE_PRIVATE_TEST_STATE');
        }
        chmod($path, 0600);
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}

function pdfCrashAssertNoOtherJobs(PDO $db, ?string $uuid): void {
    $query = $uuid === null
        ? "SELECT COUNT(*) FROM document_job WHERE STATUS IN ('PENDING','RETRY','PROCESSING')"
        : "SELECT COUNT(*) FROM document_job
           WHERE UUID_FACTURA <> ? AND STATUS IN ('PENDING','RETRY','PROCESSING')";
    $stmt = $db->prepare($query);
    $stmt->execute($uuid === null ? [] : [$uuid]);
    if ((int) $stmt->fetchColumn() !== 0) {
        throw new RuntimeException('OTHER_WORKER_JOBS_PRESENT_USE_ISOLATED_TEST_DB');
    }
}

function pdfCrashAssertCounts(PDO $db, string $uuid, array $expected): void {
    $tables = ['factura', 'factura_registres', 'fiscal_queue', 'document_job', 'factura_documents'];
    foreach ($tables as $index => $table) {
        $stmt = $db->prepare('SELECT COUNT(*) FROM ' . $table . ' WHERE UUID_FACTURA = ?');
        $stmt->execute([$uuid]);
        if ((int) $stmt->fetchColumn() !== $expected[$index]) {
            throw new RuntimeException('UNEXPECTED_TEST_ROW_COUNT_' . $table);
        }
    }
}

function pdfCrashTestIssuer(PDO $db): InvoiceService {
    return new InvoiceService(
        new TransactionRunner($db), new InvoicePayloadValidator(),
        new FiscalSequenceRepository(),
        new InvoiceRepository(new UuidGenerator(), new HashCalculator()),
        new PaymentPayloadValidator(),
        new PaymentRepository(new UuidGenerator(), new PaymentStatusCalculator()),
        null, new InvoiceBeforePaymentCoverageRepository(),
        new OperationalEventRepository(new UuidGenerator())
    );
}

function pdfCrashTestPayload(string $token): array {
    $id = hexdec(substr(hash('sha256', $token), 0, 6)) + 100000;
    $order = sprintf('%012d', $id);
    return [
        'idempotency_key' => 'TEST|FTP-PDF-CRASH|' . substr(hash('sha256', $token), 0, 24),
        'series' => 'A', 'year' => (int) date('Y'), 'type' => 'F1',
        'source_channel' => 'REDSYS', 'created_by' => 'ftp-pdf-test',
        'billing' => [
            'name' => 'Client Sintetic FTP', 'nif' => '12345678Z',
            'address' => 'Carrer Exemple 1', 'cp' => '08001',
            'city' => 'Barcelona', 'province' => 'Barcelona',
            'country' => 'ES', 'email' => 'synthetic@example.test',
        ],
        'totals' => [
            'import_base' => '120.00', 'discount' => '0.00',
            'taxable_base' => '120.00', 'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1', 'iva_pct' => '0.00',
            'iva_import' => '0.00', 'total' => '120.00',
        ],
        'lines' => [[
            'concept' => 'PROVA SINTETICA SENSE VALIDESA FISCAL',
            'detail' => 'Prova de recuperacio PDF', 'quantity' => '1.00',
            'unit_price' => '120.00', 'base' => '120.00',
            'import_base' => '120.00', 'discount_amount' => '0.00',
            'taxable_base' => '120.00', 'iva_regim' => 'EXEMPT',
            'exemption_reason' => 'E1', 'iva_pct' => '0.00',
            'iva_import' => '0.00', 'total' => '120.00',
            'source_type' => 'INSCRIPCIO', 'source_id' => $id,
        ]],
        'relations' => [[
            'source_type' => 'INSCRIPCIO', 'source_id' => $id,
            'factura_relacionada' => $id,
            'idpag' => $id, 'ds_order' => $order, 'visible_alumne' => 1,
        ]],
    ];
}
