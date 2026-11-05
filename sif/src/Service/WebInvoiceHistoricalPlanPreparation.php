<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Aeat\PrivateRuntimePathPolicy;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;

/** Read-only preparation for the existing exact-cohort documentary writer. */
final class WebInvoiceHistoricalPlanPreparation
{
    public const SOURCE_CASES_SHA256 = '73bd305807dfdaddbc298ec7697f1441d43bec8ca4ac190c3a9680768777c000';

    /** No connection is opened until both private source artifacts are qualified. */
    public static function readSources(string $casePath, string $caseSha256, string $zipPath): array
    {
        $profile = WebSifInvoiceBridgePlanner::historicalCohortForSource($caseSha256);
        $bytes = self::privateBytes($casePath, 8388608);
        if (!hash_equals($caseSha256, hash('sha256', $bytes))) self::stop('HISTORICAL_SOURCE_CASES_HASH_CHANGED');
        $zipBytes = self::privateBytes($zipPath, 16777216);
        if (!hash_equals($profile['handoff_sha256'], hash('sha256', $zipBytes))) {
            self::stop('HISTORICAL_HANDOFF_HASH_CHANGED');
        }
        $source = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        if (!$profile['payload_inputs'] && is_array($source)) {
            // Adapt only the frozen, separately reviewed source format. New
            // target UUIDs are never accepted from this documentary archive.
            $source['handoff_sha256'] = $profile['handoff_sha256'];
            $source['case_set_sha256'] = $source['source_case_set_sha256'] ?? null;
            $source['context_sha256'] = $source['source_context_sha256'] ?? null;
        }
        self::assertSource($source);
        // Parse only a private copy of the bytes already verified above. Phar
        // reopens a pathname, so reopening the original would permit a race.
        $temporaryRoot = sys_get_temp_dir();
        if (realpath($temporaryRoot) !== $temporaryRoot) self::stop('HISTORICAL_PRIVATE_TEMP_BASE_REQUIRED');
        [$runtime,$checkout,$public]=self::runtimeBoundaries();
        if (!PrivateRuntimePathPolicy::allows($temporaryRoot,$runtime)
            || $temporaryRoot===$checkout || str_starts_with($temporaryRoot,$checkout.'/')) {
            self::stop('HISTORICAL_PRIVATE_TEMP_BASE_REQUIRED');
        }
        $copyDirectory = $temporaryRoot . '/web-historical-source-' . bin2hex(random_bytes(16));
        if (!mkdir($copyDirectory, 0700)) self::stop('HISTORICAL_PRIVATE_ARCHIVE_CREATE_FAILED');
        $copy = $copyDirectory . '/reviewed.zip';
        $archive = null;
        try {
        $handle = fopen($copy, 'xb');
        if (!is_resource($handle)) self::stop('HISTORICAL_PRIVATE_ARCHIVE_CREATE_FAILED');
        try {
            if (!chmod($copy, 0600) || fwrite($handle, $zipBytes) !== strlen($zipBytes) || !fflush($handle)
                || (function_exists('fsync') && !fsync($handle))) self::stop('HISTORICAL_PRIVATE_ARCHIVE_WRITE_FAILED');
        } finally { fclose($handle); }
        if (self::privateBytes($copy, 16777216) !== $zipBytes) self::stop('HISTORICAL_PRIVATE_ARCHIVE_COPY_CHANGED');
        // Nothing is extracted or executed; metadata is never unserialized.
        $archive = new \PharData($copy);
        $normalized = json_decode($archive[$profile['archive_entry']]->getContent(), true, 64, JSON_THROW_ON_ERROR);
        if (!$profile['payload_inputs']) $normalized = $normalized['cases'] ?? null;
        if (!is_array($normalized) || !array_is_list($normalized) || count($normalized) !== $profile['count']) {
            self::stop('HISTORICAL_HANDOFF_MATERIAL_REQUIRED');
        }
        $byId = [];
        foreach ($normalized as $row) {
            $id = $row[$profile['payload_inputs'] ? 'legacy_id' : 'legacy_invoice_id'] ?? null;
            if (!is_int($id) || $id < 1 || isset($byId[$id])) self::stop('HISTORICAL_HANDOFF_IDENTITY_INVALID');
            $byId[$id] = $row;
        }
        $inputs = [];
        $verifyInputs = $profile['payload_inputs'] || isset($profile['payload_input_pattern']);
        if ($verifyInputs) foreach (new \RecursiveIteratorIterator($archive) as $entry) {
            if (!$entry->isFile()) continue;
            if ($profile['payload_inputs'] ? !str_contains($entry->getPathname(), '/payload-inputs/')
                : preg_match($profile['payload_input_pattern'], $entry->getPathname()) !== 1) continue;
            $digest = hash('sha256', $entry->getContent());
            if (isset($inputs[$digest])) self::stop('HISTORICAL_HANDOFF_INPUT_DUPLICATE');
            $inputs[$digest] = true;
        }
        if ($verifyInputs && count($inputs) !== $profile['count']) self::stop('HISTORICAL_HANDOFF_INPUT_SET_CHANGED');
        foreach ($source['cases'] as &$case) {
            $row = $byId[$case['legacy_invoice_id']] ?? null;
            if (!is_array($row) || ($row['input_sha256'] ?? null) !== $case['input_sha256']
                || ($row['normalized_material_sha256'] ?? null) !== $case['normalized_material_sha256']
                || ($row['normalized_payload'] ?? null) !== $case['normalized_payload']
                || ($verifyInputs && !isset($inputs[$case['input_sha256']]))) self::stop('HISTORICAL_HANDOFF_SOURCE_CASE_CHANGED');
            if ($profile['full_group_preservation'] ?? false) {
                foreach (['source_group','source_members','cohort','full_WEB_preservation_groups',
                          'preserved_foreign_sif_component','expected_parent_family_edges'] as $field) {
                    if (!array_key_exists($field,$row) || !array_key_exists($field,$case) || $row[$field] !== $case[$field]) {
                        self::stop('HISTORICAL_HANDOFF_SNAPSHOT_PROOF_CHANGED');
                    }
                }
            } elseif ($profile['preserve_parent_web_links']) {
                if (($row['source_group'] ?? null) !== $case['source_group']
                    || ($row['source_members'] ?? null) !== $case['source_members']
                    || ($row['cohort'] ?? null) !== $case['cohort']
                    || !is_array($row['full_WEB_existing_group_links'] ?? null)
                    || count($row['full_WEB_existing_group_links']) !== 1) self::stop('HISTORICAL_HANDOFF_PARENT_WEB_PROOF_REQUIRED');
                $case['expected_parent_web_links'] = $row['full_WEB_existing_group_links'];
            }
        }
        unset($case);
        } finally {
            unset($archive);
            if (is_file($copy)) unlink($copy);
            rmdir($copyDirectory);
        }
        // Recheck the guarded source identities after Phar has finished reading.
        if (self::privateBytes($casePath, 8388608) !== $bytes
            || self::privateBytes($zipPath, 16777216) !== $zipBytes) self::stop('HISTORICAL_SOURCE_CHANGED_DURING_READ');
        return $source;
    }

    public static function readTargetProfile(string $path, string $sha256): array
    {
        if (preg_match('/^[a-f0-9]{64}$/D', $sha256) !== 1) self::stop('HISTORICAL_PROFILE_SHA256_REQUIRED');
        $bytes = self::privateBytes($path, 65536);
        if (!hash_equals($sha256, hash('sha256', $bytes))) self::stop('HISTORICAL_PROFILE_HASH_CHANGED');
        $profile = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($profile) || !in_array($profile['format'] ?? null,
            ['PRISMA_WEB_HISTORICAL_LAB_TARGETS_V1', 'PRISMA_WEB_HISTORICAL_TARGETS_V1'], true)) {
            self::stop('HISTORICAL_TARGET_PROFILE_REQUIRED');
        }
        $mode = $profile['mode'] ?? ($profile['format'] === 'PRISMA_WEB_HISTORICAL_LAB_TARGETS_V1' ? 'isolated-lab' : null);
        if (!is_string($mode)) self::stop('HISTORICAL_PROFILE_MODE_REQUIRED');
        self::assertTargets($profile['targets'] ?? [], $mode);
        foreach (['sif', 'web'] as $channel) {
            $entry = $profile['targets'][$channel];
            $dsn = $entry['dsn'] ?? null;
            if (!is_string($dsn) || !is_string($entry['user'] ?? null) || $entry['user'] === ''
                || strlen($entry['user']) > 128 || str_contains($entry['user'], "\0")
                || !is_string($entry['password'] ?? null) || str_contains($entry['password'], "\0")
                || ($mode === 'controlled-dev' && $entry['password'] === '')) {
                self::stop('HISTORICAL_TARGET_CREDENTIALS_REQUIRED');
            }
            $unix = preg_match('~^mysql:unix_socket=(/[^;\x00-\x20]+);dbname=([A-Za-z0-9_]+);charset=utf8mb4$~D', $dsn, $match) === 1;
            if ($mode === 'isolated-lab') {
                if (!$unix || $match[2] !== $entry['database']) self::stop('HISTORICAL_LOCAL_LAB_DSN_REQUIRED');
                $socket = $match[1];
                if (realpath(dirname($socket)) !== dirname($socket) || is_link($socket)
                    || @filetype($socket) !== 'socket') self::stop('HISTORICAL_LOCAL_LAB_SOCKET_REQUIRED');
                self::assertOwnedLabInstance($profile['instance'] ?? [], $socket, $entry['server_uuid']);
            } else {
                $tcp = preg_match('~^mysql:host=([A-Za-z0-9][A-Za-z0-9.-]*);port=([1-9][0-9]{0,4});dbname=([A-Za-z0-9_]+);charset=utf8mb4$~D', $dsn, $tcpMatch) === 1;
                if (($unix && $match[2] !== $entry['database'])
                    || (!$unix && (!$tcp || (int) $tcpMatch[2] > 65535 || $tcpMatch[3] !== $entry['database']))) {
                    self::stop('HISTORICAL_CONTROLLED_DEV_DSN_REQUIRED');
                }
            }
        }
        $profile['mode'] = $mode;
        return $profile;
    }

    /** Shared pair policy, with an explicit preparation scope before PDO. */
    public static function assertTargets(array $targets, string $mode = 'isolated-lab'): void
    {
        try { WebSifInvoiceBridgePlanner::assertHistoricalTargetPair($targets); }
        catch (\Throwable) { self::stop('HISTORICAL_LAB_TARGETS_REQUIRED'); }
        $lab = str_starts_with($targets['sif']['database'], 'migration_lab_');
        if (($mode === 'isolated-lab' && !$lab) || ($mode === 'controlled-dev' && $lab)
            || !in_array($mode, ['isolated-lab', 'controlled-dev'], true)) self::stop('HISTORICAL_LAB_TARGETS_REQUIRED');
        if ($mode === 'controlled-dev'
            && (!in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['dev', 'development'], true)
                || getenv('SIF_WEB_HISTORICAL_DOCUMENTARY_ENABLED') !== '1')) {
            self::stop('HISTORICAL_CONTROLLED_DEV_PREPARATION_NOT_ENABLED');
        }
    }

    /** All queries are bounded SELECTs. Returned state is not write authority. */
    public function prepare(PDO $sif, PDO $web, array $source, array $targets, string $mode = 'isolated-lab'): array
    {
        self::assertSource($source);
        $profile = self::sourceCohort($source);
        self::assertTargets($targets, $mode);
        $boundTargets = [];
        foreach (['sif' => $sif, 'web' => $web] as $channel => $db) {
            if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || $db->inTransaction()) {
                self::stop('HISTORICAL_STRICT_AUTOCOMMIT_REQUIRED');
            }
            $actual = self::one($db, 'SELECT DATABASE() AS database_name, @@server_uuid AS server_uuid, @@skip_networking AS skip_networking', []);
            if (($actual['database_name'] ?? null) !== $targets[$channel]['database']
                || ($actual['server_uuid'] ?? null) !== $targets[$channel]['server_uuid']
                || ($mode === 'isolated-lab' && (string) ($actual['skip_networking'] ?? '') !== '1')) self::stop('HISTORICAL_LAB_TARGET_IDENTITY_CHANGED');
            $boundTargets[$channel] = ['database' => $actual['database_name'], 'server_uuid' => $actual['server_uuid']];
        }
        $cases = [];
        foreach ($source['cases'] as $sourceCase) {
            $case = $sourceCase;
            $claim = self::one($sif, "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? LIMIT 2", [$case['legacy_invoice_id']]);
            $uuid = $claim['UUID_FACTURA'] ?? null;
            if (!self::uuid($uuid)) self::stop('HISTORICAL_ACTUAL_CLAIM_UUID_REQUIRED');
            $case['uuid_factura'] = $uuid;
            $case['expected_claim'] = $claim;
            $case['expected_invoice'] = self::one($sif, 'SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2', [$uuid]);
            $case['document_type'] = ($case['normalized_payload']['series'] ?? null) === 'R' ? 'RECTIFICATIVA' : 'INVOICE';
            $case['expected_lines'] = self::rows($sif, 'SELECT * FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ORDRE,ID LIMIT 1001', [$uuid], 1000);
            $case['expected_relations'] = self::rows($sif, 'SELECT * FROM fact_rels WHERE UUID_FACTURA=? ORDER BY ID LIMIT 1001', [$uuid], 1000);
            $case['expected_rectifications'] = self::rows($sif, 'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=? ORDER BY UUID_FACTURA_RECTIFICADA LIMIT 21', [$uuid], 20);
            $case['expected_parent_claims'] = $case['expected_parent_invoices'] = $case['expected_parent_relations'] = [];
            $rectification = $case['normalized_payload']['rectification'] ?? null;
            $parents = $case['document_type'] === 'RECTIFICATIVA' ? ($rectification['originals'] ?? [$rectification]) : [];
            foreach ($parents as $parent) {
                $id = $parent['original_legacy_id'] ?? null;
                if (!is_int($id) || $id < 1) self::stop('HISTORICAL_TYPED_PARENT_ID_REQUIRED');
                $parentClaim = self::one($sif, "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=? LIMIT 2", [$id]);
                $parentUuid = $parentClaim['UUID_FACTURA'] ?? null;
                if (!self::uuid($parentUuid)) self::stop('HISTORICAL_ACTUAL_PARENT_UUID_REQUIRED');
                $case['expected_parent_claims'][] = $parentClaim;
                $case['expected_parent_invoices'][] = self::one($sif, 'SELECT * FROM factura WHERE UUID_FACTURA=? LIMIT 2', [$parentUuid]);
                array_push($case['expected_parent_relations'], ...self::rows($sif, "SELECT * FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='HISTORIC_WEB_FACTURES' LIMIT 2", [$parentUuid], 1));
            }
            $links = self::rows($web, 'SELECT * FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA)=? ORDER BY ID LIMIT 2', [$uuid], 1);
            $case['expected_web_link'] = $links[0] ?? null;
            $cases[] = $case;
        }
        $plan = ['format' => 'PRISMA_WEB_HISTORICAL_DOCUMENTARY_PLAN_V1',
            'policy' => $profile['policy'],
            'authority_sha256' => $profile['authority_sha256'],
            'source' => ['handoff_sha256' => $source['handoff_sha256'], 'case_set_sha256' => $source['case_set_sha256'],
                'context_sha256' => $source['context_sha256'], 'source_cases_sha256' => $profile['source_cases_sha256']],
            'targets' => $boundTargets, 'cases' => $cases,
            'cross_database_atomic_snapshot' => false, 'ready_for_write' => false,
            'payment_authorized' => false, 'invoice_download_authorized' => false];
        WebSifInvoiceBridgePlanner::assertHistoricalPlan($plan);
        $qualified = (new WebSifInvoiceBridgeReadService())->previewHistorical($sif, $web, $plan);
        if (($qualified['status'] ?? null) !== 'QUALIFIED' || ($qualified['case_count'] ?? null) !== $profile['count']) {
            self::stop('HISTORICAL_ACTUAL_GRAPH_REQUIRES_REVIEW');
        }
        return $plan;
    }

    public static function writePrivatePlan(string $output, array $plan): string
    {
        WebSifInvoiceBridgePlanner::assertHistoricalPlan($plan);
        if ($output === '' || $output[0] !== '/' || str_contains($output, "\0")
            || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)~', $output) === 1 || str_contains($output, '//')) {
            self::stop('HISTORICAL_PRIVATE_OUTPUT_REQUIRED');
        }
        $parent = dirname($output);
        $checkout = realpath(dirname(__DIR__, 3));
        $public = realpath(dirname(__DIR__, 2) . '/public');
        if (realpath($parent) !== $parent || !is_dir($parent) || (fileperms($parent) & 0077) !== 0
            || file_exists($output) || is_link($output)) self::stop('HISTORICAL_PRIVATE_OUTPUT_REQUIRED');
        foreach ([$checkout, $public] as $boundary) {
            if (is_string($boundary) && ($parent === $boundary || str_starts_with($parent, $boundary . '/'))) {
                self::stop('HISTORICAL_PRIVATE_OUTPUT_REQUIRED');
            }
        }
        $bytes = json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        $temporary = $parent . '/.historical-plan-' . bin2hex(random_bytes(16));
        $handle = fopen($temporary, 'xb');
        if (!is_resource($handle)) self::stop('HISTORICAL_OUTPUT_CREATE_FAILED');
        try {
            if (!chmod($temporary, 0600) || fwrite($handle, $bytes) !== strlen($bytes) || !fflush($handle)
                || (function_exists('fsync') && !fsync($handle))) self::stop('HISTORICAL_OUTPUT_WRITE_FAILED');
            fclose($handle); $handle = null;
            // link is an atomic no-overwrite publication, unlike rename.
            if (!link($temporary, $output)) self::stop('HISTORICAL_OUTPUT_ALREADY_EXISTS');
            if (self::privateBytes($output, 16777216) !== $bytes) self::stop('HISTORICAL_OUTPUT_VERIFICATION_FAILED');
        } finally {
            if (is_resource($handle)) fclose($handle);
            if (is_file($temporary)) unlink($temporary);
        }
        return hash('sha256', $bytes);
    }

    private static function assertSource(mixed $source): void
    {
        $profile = self::sourceCohort($source);
        if (($source['handoff_sha256'] ?? null) !== $profile['handoff_sha256']
            || ($source['case_set_sha256'] ?? null) !== $profile['case_set_sha256']
            || ($source['context_sha256'] ?? null) !== $profile['context_sha256']
            || !is_array($source['cases'] ?? null) || !array_is_list($source['cases']) || count($source['cases']) !== $profile['count']) {
            self::stop('HISTORICAL_REVIEWED_SOURCE_REQUIRED');
        }
        $tuples = []; $seen = [];
        $repository = new HistoricalInvoiceMigrationRepository(new UuidGenerator());
        $hasher = new PayloadIdempotencyValidator();
        foreach ($source['cases'] as $case) {
            $id = $case['legacy_invoice_id'] ?? null;
            if (!is_int($id) || $id < 1 || isset($seen[$id])
                || !array_key_exists($case['cohort'] ?? '', $profile['cohorts'])
                || !is_int($case['source_group'] ?? null) || $case['source_group'] < 1
                || !is_array($case['normalized_payload'] ?? null)) self::stop('HISTORICAL_SOURCE_CASE_INVALID');
            $seen[$id] = true;
            foreach (['input_sha256', 'normalized_material_sha256'] as $key) {
                if (!is_string($case[$key] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $case[$key]) !== 1) self::stop('HISTORICAL_SOURCE_HASH_REQUIRED');
            }
            if (!hash_equals($case['normalized_material_sha256'], $hasher->calculateHash($repository->historicalMaterial($case['normalized_payload'])))) {
                self::stop('HISTORICAL_NORMALIZED_SOURCE_MATERIAL_CHANGED');
            }
            $tuples[] = [$id, $case['cohort'], $case['input_sha256'], $case['normalized_material_sha256']];
        }
        usort($tuples, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
        if (!hash_equals($profile['case_set_sha256'], hash('sha256', json_encode($tuples, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)))
            || !hash_equals($profile['context_sha256'], WebSifInvoiceBridgePlanner::historicalContextDigest($source['cases']))) {
            self::stop('HISTORICAL_SOURCE_SET_OR_CONTEXT_CHANGED');
        }
        if ($profile['full_group_preservation'] ?? false) {
            foreach (['web_preservation_sha256' => WebSifInvoiceBridgePlanner::historicalWebPreservationDigest($source['cases']),
                      'foreign_sif_sha256' => WebSifInvoiceBridgePlanner::historicalForeignSifDigest($source['cases']),
                      'parent_family_sha256' => WebSifInvoiceBridgePlanner::historicalParentFamilyDigest($source['cases'])] as $field => $digest) {
                if (!hash_equals($profile[$field], $digest)) self::stop('HISTORICAL_REVIEWED_SNAPSHOT_SOURCE_CHANGED');
            }
        }
    }

    private static function sourceCohort(mixed $source): array
    {
        foreach (WebSifInvoiceBridgePlanner::historicalPolicies() as $policy) {
            $profile = WebSifInvoiceBridgePlanner::historicalCohort($policy);
            if (is_array($source) && ($source['format'] ?? null) === $profile['source_format']) return $profile;
        }
        self::stop('HISTORICAL_REVIEWED_SOURCE_REQUIRED');
    }

    private static function privateBytes(string $path, int $maximum, ?string $runtimeRoot = null): string
    {
        [$runtime,$checkout,$public]=self::runtimeBoundaries($runtimeRoot);
        $resolved=HistoricalInvoicePrivateInputGuard::resolvedFile($path,$checkout,$public,$maximum);
        if (!PrivateRuntimePathPolicy::allows($resolved,$runtime)) self::stop('HISTORICAL_PRIVATE_INPUT_REQUIRED');
        $bytes = HistoricalInvoicePrivateInputGuard::readBytes($path,$checkout,$public,$maximum);
        if ((fileperms($path) & 0077) !== 0) self::stop('HISTORICAL_PRIVATE_INPUT_MODE_REQUIRED');
        return $bytes;
    }

    /** Protect an actual checkout; a Gitless flat release may use htdocs/private. */
    private static function runtimeBoundaries(?string $runtimeRoot = null): array
    {
        $runtime=realpath($runtimeRoot ?? dirname(__DIR__,2));
        if ($runtime===false) self::stop('HISTORICAL_RUNTIME_ROOT_REQUIRED');
        $checkout=$runtime.'/src';$cursor=$runtime;
        while ($cursor!==dirname($cursor)) {
            if (file_exists($cursor.'/.git')) {$checkout=$cursor;break;}
            $cursor=dirname($cursor);
        }
        return [$runtime,$checkout,$runtime.'/public'];
    }

    /** Prove this is the owned isolated daemon before a socket connection. */
    private static function assertOwnedLabInstance(array $instance, string $socket, string $uuid): void
    {
        $pid = $instance['pid'] ?? null;
        $start = $instance['startticks'] ?? null;
        if (!is_int($pid) || $pid < 1 || !is_string($start) || !ctype_digit($start)
            || ($instance['socket'] ?? null) !== $socket || ($instance['server_uuid'] ?? null) !== $uuid
            || preg_match('~^/(?:tmp|dev/shm)/c4[56]-native-projection-lab-[A-Za-z0-9_-]+/s\.sock$~D', $socket) !== 1) {
            self::stop('HISTORICAL_OWNED_LAB_INSTANCE_REQUIRED');
        }
        $process = '/proc/' . $pid;
        $stat = @file_get_contents($process . '/stat');
        $command = @file_get_contents($process . '/cmdline');
        $parts = is_string($stat) ? explode(' ', explode(') ', $stat, 2)[1] ?? '') : [];
        $arguments = is_string($command) ? explode("\0", $command) : [];
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
        if (($parts[19] ?? null) !== $start || @fileowner($process) !== $uid || @fileowner($socket) !== $uid
            || !in_array('--no-defaults', $arguments, true) || !in_array('--skip-networking', $arguments, true)
            || !in_array('--mysqlx=OFF', $arguments, true) || !in_array('--socket=' . $socket, $arguments, true)
            || !in_array('--datadir=' . dirname($socket) . '/data', $arguments, true)) {
            self::stop('HISTORICAL_OWNED_LAB_INSTANCE_CHANGED');
        }
    }

    private static function one(PDO $db, string $sql, array $parameters): array
    {
        $rows = self::rows($db, $sql, $parameters, 2);
        if (count($rows) !== 1) self::stop('HISTORICAL_ACTUAL_ROW_NOT_UNIQUE');
        return $rows[0];
    }

    private static function rows(PDO $db, string $sql, array $parameters, int $maximum): array
    {
        $statement = $db->prepare($sql);
        if (!$statement instanceof \PDOStatement || $statement->execute($parameters) !== true || $statement->errorCode() !== '00000') self::stop('HISTORICAL_PREPARATION_READ_FAILED');
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) > $maximum || $statement->errorCode() !== '00000') self::stop('HISTORICAL_PREPARATION_READ_FAILED');
        return $rows;
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $value) === 1;
    }

    private static function stop(string $code): never { throw new \DomainException($code); }
}
