<?php
declare(strict_types=1);

// Private CLI adapter to the existing UC011 service. No SQL writer or ledger
// adoption lives here; 65 coexistence documents remain outside this batch.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
umask(0077);
ini_set('display_errors', '0');
const UC011_BATCH_MANIFEST_SHA = '__UC011_BATCH_MANIFEST_SHA256__';
function batchNeed(bool $ok, string $code): void {
    if (!$ok) throw new RuntimeException($code);
}
function batchRead(string $path, string $sha): string {
    batchNeed(is_file($path) && !is_link($path), 'BATCH_FILE_MISSING');
    $bytes = file_get_contents($path);
    batchNeed(is_string($bytes) && hash_equals($sha, hash('sha256', $bytes)), 'BATCH_FILE_CHANGED');
    return $bytes;
}
function batchReceipt(string $path, array $report): void {
    $bytes = "<?php http_response_code(404); exit; ?>\n"
        . json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $temp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $f = fopen($temp, 'x');
    batchNeed(is_resource($f), 'BATCH_RECEIPT_UNAVAILABLE');
    try { batchNeed(fwrite($f, $bytes) === strlen($bytes) && fflush($f), 'BATCH_RECEIPT_WRITE_FAILED'); }
    finally { fclose($f); }
    chmod($temp, 0600);
    batchNeed(!is_link($path) && rename($temp, $path), 'BATCH_RECEIPT_RENAME_FAILED');
}
$report = ['format'=>'PRISMA_UC011_REVIEWED309_RESULT_V1', 'started_at_utc'=>gmdate('c'),
    'status'=>'INIT', 'stage'=>'PACKAGE', 'scope'=>309, 'deferred_coexistence'=>65,
    'new_invoices_committed'=>0, 'existing_invoices_verified'=>0,
    'completed_this_run'=>0, 'current_document_commit_confirmed'=>null,
    'canonical_ledger_written'=>false, 'ddl_executed'=>0,
    'global_migration_complete'=>false, 'documents'=>[]];
$db = null; $fileLock = null; $schemaLock = null; $receipt = null;
$activeId = null; $importInvoked = false; $code = 2;
try {
    batchNeed(PHP_VERSION_ID >= 80400, 'BATCH_PHP84_REQUIRED');
    batchNeed(!str_contains(str_replace('\\', '/', __DIR__), '/public/') && is_writable(__DIR__),
        'BATCH_PRIVATE_WRITABLE_DIRECTORY_REQUIRED');
    batchNeed(!is_link(__DIR__.'/batch.lock'), 'BATCH_LOCK_PATH_INVALID');
    $fileLock = fopen(__DIR__.'/batch.lock', 'c');
    batchNeed(is_resource($fileLock) && flock($fileLock, LOCK_EX | LOCK_NB), 'BATCH_ALREADY_RUNNING');
    $receipt = __DIR__.'/resultat-factures-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.php';
    batchReceipt($receipt, $report); // Establish a writable receipt before any connection.
    $manifest = json_decode(batchRead(__DIR__.'/manifest.json', UC011_BATCH_MANIFEST_SHA), true, 64, JSON_THROW_ON_ERROR);
    batchNeed(($manifest['format'] ?? null) === 'PRISMA_UC011_REVIEWED309_PACKAGE_V1'
        && is_array($manifest['files'] ?? null), 'BATCH_MANIFEST_INVALID');
    foreach ($manifest['files'] as $path=>$sha) {
        batchNeed(is_string($path) && preg_match('~^[A-Za-z0-9_./-]+$~D', $path) === 1
            && !str_contains($path, '..') && !str_starts_with($path, '/'), 'BATCH_PATH_INVALID');
        batchRead(__DIR__.'/'.$path, $sha);
    }
    require __DIR__.'/runtime/src/autoload.php';
    $profile = json_decode(file_get_contents(__DIR__.'/profile.json'), true, 64, JSON_THROW_ON_ERROR);
    batchNeed($profile['schema'] === 'sif_dev' && count($profile['cases']) === 374
        && count($profile['deferred_coexistence_ids']) === 65, 'BATCH_REVIEWED_SCOPE_REQUIRED');
    $deferred = array_fill_keys($profile['deferred_coexistence_ids'], true);
    $finiteBytes = file_get_contents(__DIR__.'/finite8.json');
    $finite = \Prisma\Sif\Service\HistoricalInvoiceFiniteArchivePermit::fromJson($finiteBytes,
        \Prisma\Sif\Service\HistoricalInvoiceFiniteArchivePermit::ARTIFACT_SHA256);
    $finiteDoc = json_decode($finiteBytes, true, 64, JSON_THROW_ON_ERROR);
    $finiteIds = array_fill_keys(array_column($finiteDoc['invoices'], 'legacy_id'), true);
    $builder = new \Prisma\Sif\Service\HistoricalInvoicePayloadBuilder();
    $repository = new \Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository(new \Prisma\Sif\Domain\UuidGenerator());
    $digest = new \Prisma\Sif\Service\PayloadIdempotencyValidator();
    $selected = []; $ids = []; $numbers = []; $keys = []; $rectifying = 0; $finiteCount = 0;
    foreach ($profile['cases'] as $case) {
        $id = $case['legacy_id'];
        batchNeed(is_int($id) && $id > 0 && !isset($ids[$id]), 'BATCH_DUPLICATE_SOURCE');
        $ids[$id] = true;
        $input = json_decode(file_get_contents(__DIR__.'/data/'.$id.'-input.json'), true, 64, JSON_THROW_ON_ERROR);
        $expected = json_decode(file_get_contents(__DIR__.'/data/'.$id.'-payload.json'), true, 64, JSON_THROW_ON_ERROR);
        $payload = $builder->build($input);
        batchNeed($payload['legacy_id'] === $id && !isset($numbers[$payload['num_visible']])
            && !isset($keys[$payload['idempotency_key']]), 'BATCH_IDENTITY_CHANGED');
        $numbers[$payload['num_visible']] = true; $keys[$payload['idempotency_key']] = true;
        batchNeed(hash_equals($digest->calculateHash($expected), $digest->calculateHash($payload))
            && hash_equals($case['material_sha256'], $digest->calculateHash($repository->historicalMaterial($payload))),
            'BATCH_REVIEWED_MATERIAL_CHANGED');
        if ($payload['series'] === 'R') {
            \Prisma\Sif\Service\HistoricalRectificationEvidence::assertPrepared($payload['rectification'] ?? null, $id);
            $rectifying++;
        }
        if (isset($finiteIds[$id])) { $finite->assertAllows($payload, $repository->historicalMaterial($payload)); $finiteCount++; }
        if (!isset($deferred[$id])) $selected[] = ['id'=>$id, 'input'=>$input, 'payload'=>$payload];
    }
    batchNeed(count($selected) === 309 && $rectifying === 293 && $finiteCount === 8
        && array_diff_key($deferred, $ids) === [], 'BATCH_SCOPE_COUNTS_CHANGED');
    // Originals precede rectifications. Existing parent UUIDs remain literal.
    usort($selected, static fn(array $a,array $b): int =>
        [$a['payload']['series'] === 'R', $a['id']] <=> [$b['payload']['series'] === 'R', $b['id']]);
    $report['pure_materials_verified'] = 374;
    $report['rectifications_verified'] = 293;
    $report['finite_archive_verified'] = 8;
    if (($argv[1] ?? null) === '--self-test') {
        batchNeed(count($argv) === 2, 'BATCH_ARGUMENTS_INVALID');
        $report['status'] = 'SELF_TEST_ONLY_NO_SQL'; $code = 0;
    } else {
        batchNeed(count($argv) === 1, 'BATCH_ARGUMENTS_INVALID');
        $report['stage'] = 'CONNECTION';
        $configFile = dirname(__DIR__, 2).'/config/sif.php';
        batchNeed(is_file($configFile) && !is_link($configFile), 'BATCH_PRIVATE_CONFIG_REQUIRED');
        $cfg = require $configFile;
        batchNeed(is_array($cfg) && in_array($cfg['env'] ?? null, ['development','dev'], true), 'BATCH_DEV_ENV_REQUIRED');
        $dsn = $cfg['db']['dsn'] ?? null;
        $user = $cfg['db']['user'] ?? $cfg['db']['username'] ?? null;
        $password = $cfg['db']['password'] ?? null;
        batchNeed(is_string($dsn) && str_starts_with($dsn, 'mysql:')
            && preg_match('/(?:^|;)\s*dbname\s*=\s*sif_dev(?:;|$)/i', $dsn) === 1
            && is_string($user) && $user !== '' && is_string($password), 'BATCH_DEV_DSN_REQUIRED');
        $db = new PDO($dsn, $user, $password,
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES=>false]);
        $target = $db->query('SELECT DATABASE() AS DB,@@server_uuid AS UUID,VERSION() AS VER,@@foreign_key_checks AS FK,@@unique_checks AS UQ')->fetch();
        batchNeed(is_array($target) && $target['DB'] === 'sif_dev'
            && strtolower($target['UUID']) === $profile['server_uuid'] && $target['VER'] === '8.0.40'
            && (int)$target['FK'] === 1 && (int)$target['UQ'] === 1, 'BATCH_PHYSICAL_TARGET_MISMATCH');
        $db->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
        $db->exec("SET SESSION time_zone='+00:00'");
        $db->exec('SET SESSION innodb_lock_wait_timeout=15');
        $db->exec('SET SESSION max_execution_time=30000');
        $db->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $lockName = 'sif:schema-migrate:'.substr(hash('sha256', 'sif_dev'), 0, 32);
        $lockStatement = $db->prepare('SELECT GET_LOCK(?,0)'); $lockStatement->execute([$lockName]);
        batchNeed((int)$lockStatement->fetchColumn() === 1, 'BATCH_SCHEMA_MIGRATION_RUNNING');
        $schemaLock = $lockName;
        $report['stage'] = 'CANONICAL_READINESS';
        $inspection = (new \Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        $report['identity_schema_state'] = $inspection['schema_state'];
        $report['identity_blocking_count'] = $inspection['blocking_count'];
        if (!\Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($inspection)) {
            $report['required_migration'] = '2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql';
            throw new RuntimeException('BATCH_CANONICAL_IDENTITY_REGISTRATION_OR_READINESS_PENDING');
        }
        (new \Prisma\Sif\Database\HistoricalInvoiceIdentityMigrationRecoveryGuard())->assertAfter($db,
            __DIR__.'/runtime/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql');
        $report['stage'] = 'IMPORT';
        foreach ($selected as $item) {
            $activeId = $item['id']; $importInvoked = false;
            $report['current_source_id'] = $activeId;
            $report['current_document_commit_confirmed'] = null;
            $report['status'] = 'RUNNING';
            batchReceipt($receipt, $report); batchReceipt(__DIR__.'/resultat-factures.php', $report);
            $service = new \Prisma\Sif\Service\HistoricalInvoiceMigrationService(
                new \Prisma\Sif\Database\TransactionRunner($db), $builder, $repository,
                new \Prisma\Sif\Service\HistoricalInvoiceMigrationPreflight(),
                finiteArchivePermit: isset($finiteIds[$activeId]) ? $finite : null);
            $importInvoked = true;
            $result = $service->importHistoricalInvoice($item['input']);
            batchNeed(($result['ok'] ?? null) === true && is_bool($result['idempotency_reused'] ?? null)
                && ($result['num_visible'] ?? null) === $item['payload']['num_visible']
                && is_string($result['uuid_factura'] ?? null), 'BATCH_IMPORT_RECEIPT_INVALID');
            $report['current_document_commit_confirmed'] = true;
            $report['documents'][] = ['legacy_id'=>$activeId, 'uuid_factura'=>$result['uuid_factura'],
                'idempotency_reused'=>$result['idempotency_reused'], 'commit_confirmed'=>true];
            $report[$result['idempotency_reused'] ? 'existing_invoices_verified' : 'new_invoices_committed']++;
            $report['completed_this_run']++;
            $activeId = null; $importInvoked = false;
            batchReceipt($receipt, $report); batchReceipt(__DIR__.'/resultat-factures.php', $report);
        }
        $after = (new \Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight())->inspect($db);
        batchNeed(\Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($after),
            'BATCH_FINAL_COVERAGE_REVIEW_REQUIRED');
        $report['status'] = 'BATCH309_COMPLETE'; $report['stage'] = 'COMPLETE';
        $report['current_source_id'] = null; $report['final_coverage_ready'] = true; $code = 0;
    }
} catch (Throwable $e) {
    $report['status'] = $report['completed_this_run'] > 0 ? 'PARTIAL_STOPPED_REVIEW_REQUIRED' : 'BLOCKED_OR_FAILED';
    $report['uncertain_current_source_id'] = $importInvoked ? $activeId : null;
    $message = $e->getMessage();
    $report['error'] = ['code'=>preg_match('/^[A-Z0-9_]{3,120}$/D', $message) === 1 ? $message : 'CANONICAL_IMPORT_REJECTED',
        'exception'=>get_class($e), 'fingerprint'=>substr(hash('sha256', $message), 0, 16)];
    if ($e instanceof PDOException && is_array($e->errorInfo)) {
        $report['error']['sqlstate'] = $e->errorInfo[0] ?? null;
        $report['error']['mysql_errno'] = $e->errorInfo[1] ?? null;
    }
} finally {
    $report['updated_at_utc'] = gmdate('c');
    try { if ($receipt !== null) { batchReceipt($receipt, $report); batchReceipt(__DIR__.'/resultat-factures.php', $report); } }
    catch (Throwable) { $code = 3; fwrite(STDERR, "BATCH_RECEIPT_FAILURE_RECONCILE_CANONICAL_IDEMPOTENCY\n"); }
    if ($schemaLock !== null && $db instanceof PDO) {
        try { $release=$db->prepare('SELECT RELEASE_LOCK(?)'); $release->execute([$schemaLock]); } catch (Throwable) {}
    }
    $db = null;
    if (is_resource($fileLock)) { flock($fileLock, LOCK_UN); fclose($fileLock); }
}
exit($code);
