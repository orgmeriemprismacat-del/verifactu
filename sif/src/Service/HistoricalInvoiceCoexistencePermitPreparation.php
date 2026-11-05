<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/** Offline source65 packaging. It neither activates a hold nor opens a DB. */
final class HistoricalInvoiceCoexistencePermitPreparation
{
    private const KNOWN_R_POLICY_SHA256 = '07f0bf527ab3e0f6b72596d92f959545471caf4f9fae1cc26485320395ff3d15';
    private array $inputs = [];
    private string $checkout;
    private string $public;

    public function __construct()
    {
        $this->checkout = dirname(__DIR__, 3);
        $this->public = $this->checkout . '/sif/public';
    }

    /** Invoked before the existing process CLI reads configuration or opens PDO. */
    public function prepareFromCli(array $arguments): array
    {
        $this->inputs = [];
        $options = $this->options($arguments);
        $output = $this->outputPath($options['output-dir']);
        $producerHash = hash_file('sha256', __FILE__);
        $ordinaryBytes = $this->read($options['ordinary-report-file'], $options['ordinary-report-sha256']);
        $report = $this->object($ordinaryBytes);
        $profiles = [
            'ORIGINAL_GESTIO_INVOICE_ARCHIVE_V1' => '00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md',
            'ORIGINAL_GESTIO_SIF_ID_GAPS_ARCHIVE_V1' => '00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md',
        ];
        if (($report['format'] ?? null) !== 'PRISMA_UC011_SOURCE_ARCHIVE_CANDIDATES_V1'
            || ($report['ordinary_candidate_rows'] ?? null) !== 64
            || ($report['application_allowed'] ?? null) !== false
            || ($report['ready_for_import'] ?? null) !== false
            || !is_string($report['source_authority_profile'] ?? null)
            || !isset($profiles[$report['source_authority_profile']])
            || ($report['source_authority_decision'] ?? null) !== $profiles[$report['source_authority_profile']]) {
            $this->fail('Ordinary archive source authority or64-case scope differs');
        }
        foreach (['source_sha256', 'material_manifest_sha256', 'missing_case_index_sha256', 'administrative_report_sha256'] as $field) {
            $this->digest($report[$field] ?? null);
        }
        $ordinaryFiles = $this->boundFiles($report['files'] ?? null, dirname($options['ordinary-report-file']), true);
        $selected = [];
        $wrappers = [];
        $reviewSources = [];
        foreach ($ordinaryFiles as $name => $entry) {
            if ($entry['kind'] === 'SOURCE_DERIVED_CANONICAL_BUILDER_INPUT_FILE') {
                if (preg_match('~^payload-inputs/case-[0-9]{5}\.json$~D', $name) !== 1 || $entry['records'] !== 1) {
                    $this->fail('Ordinary flat input descriptor differs');
                }
                $selected[$name] = $entry;
            } elseif ($entry['kind'] === 'SOURCE_DERIVED_CANONICAL_BUILDER_INPUT') {
                foreach ($this->jsonLines($entry['raw'], $entry['records']) as $wrapper) {
                    $file = $wrapper['candidate_input_file'] ?? null;
                    if (!is_string($file) || isset($wrappers[$file])) $this->fail('Ordinary wrapper identity is repeated');
                    $wrappers[$file] = $wrapper;
                }
            } elseif ($entry['kind'] === 'ORIGINAL_REVIEW_ONLY_NO_DEFAULT_RECTIFICATION') {
                foreach ($this->jsonLines($entry['raw'], $entry['records']) as $wrapper) {
                    $id = $wrapper['source']['legacy_id'] ?? null;
                    if (!is_int($id) || isset($reviewSources[$id])) $this->fail('Review source identity is invalid or repeated');
                    $reviewSources[$id] = $wrapper['source'];
                }
            } elseif ($entry['kind'] !== 'APPROVED_SIF_EXCLUSION_KEEP_GESTIO') {
                $this->fail('Archive artifact kind is unsupported');
            }
        }
        ksort($selected);
        if (count($selected) !== 64 || count($wrappers) !== 64 || array_diff_key($wrappers, $selected) !== []) {
            $this->fail('Exactly64 bound ordinary inputs and wrappers are required');
        }
        $rectificationBytes = $this->read($options['rectification-manifest-file'], $options['rectification-manifest-sha256']);
        $rManifest = $this->object($rectificationBytes);
        if (($rManifest['format'] ?? null) !== 'PRISMA_C41_PRIVATE_KNOWN_R_REVIEW_AND_PURE_QUALIFICATION_V1'
            || ($rManifest['revision'] ?? null) !== 'r2'
            || ($rManifest['status'] ?? null) !== 'PREPARED_AND_PURE_QUALIFIED_NOT_IMPORTED'
            || ($rManifest['reviewed_known_cases'] ?? null) !== 1
            || ($rManifest['policy_sha256'] ?? null) !== self::KNOWN_R_POLICY_SHA256
            || ($rManifest['application_allowed'] ?? null) !== false
            || ($rManifest['ready_for_import'] ?? null) !== false
            || ($rManifest['database_connections'] ?? null) !== 0
            || ($rManifest['invoices_imported'] ?? null) !== 0) {
            $this->fail('Reviewed single-R manifest is outside the bounded source profile');
        }
        $rFiles = $this->boundFiles($rManifest['files'] ?? null, dirname($options['rectification-manifest-file']), false);
        foreach (['payload-input.json', 'actual-case-review_PRIVATE.json', 'qualification-receipt.json'] as $name) {
            if (!isset($rFiles[$name])) $this->fail('Reviewed R evidence package is incomplete');
        }
        $facts = $this->object($rFiles['actual-case-review_PRIVATE.json']['raw']);
        $qualification = $this->object($rFiles['qualification-receipt.json']['raw']);
        if (($facts['source_inputs_sha256']['legacy_gestio'] ?? null) !== $report['source_sha256']
            || ($facts['policy_sha256'] ?? null) !== ($rManifest['policy_sha256'] ?? null)
            || !is_array($facts['checks'] ?? null) || $facts['checks'] === []
            || count(array_filter($facts['checks'], static fn ($value): bool => $value !== true)) !== 0
            || ($rManifest['source_checks_passed'] ?? null) !== count($facts['checks'])
            || ($qualification['source_checks_true'] ?? null) !== count($facts['checks'])
            || !is_int($rManifest['native_preservation_checks_passed'] ?? null)
            || $rManifest['native_preservation_checks_passed'] < 1
            || ($qualification['native_preservation_checks_true'] ?? null) !== $rManifest['native_preservation_checks_passed']
            || ($qualification['status'] ?? null) !== 'PASS_EXISTING_OWNER_PURE_R_EVIDENCE_NORMALIZER_AND_BUILDER'
            || ($qualification['cases'] ?? null) !== 1
            || ($qualification['type'] ?? null) !== 'R1'
            || ($qualification['mode'] ?? null) !== 'DIFERENCIES'
            || ($qualification['actor'] ?? null) !== 'PROCESS'
            || ($qualification['database_connections'] ?? null) !== 0
            || ($qualification['invoices_imported'] ?? null) !== 0
            || ($qualification['ready_for_import'] ?? null) !== false) {
            $this->fail('Reviewed R provenance or pure qualification differs');
        }
        $sourceFiles = [
            'evidence/ordinary-report.json' => $ordinaryBytes,
            'evidence/rectification-manifest.json' => $rectificationBytes,
        ];
        $invoices = [];
        $sourceEntries = [];
        foreach ($selected as $name => $entry) {
            $input = $this->object($entry['raw']);
            $wrapper = $wrappers[$name];
            if (($wrapper['candidate_input'] ?? null) !== $input
                || ($wrapper['source_authority_profile'] ?? null) !== $report['source_authority_profile']) {
                $this->fail('Bound ordinary file differs from its original wrapper');
            }
            $invoice = $this->invoice($input, $wrapper['source'] ?? null, 'A');
            $file = 'source-inputs/' . basename($name);
            $sourceFiles[$file] = $entry['raw'];
            $invoices[] = $invoice;
            $sourceEntries[] = ['file' => $file, 'sha256' => $entry['sha256'], 'bytes' => $entry['bytes'],
                'binding' => $invoice, 'original_source' => $wrapper['source']];
        }
        $rInput = $this->object($rFiles['payload-input.json']['raw']);
        $rId = $rInput['legacy_id'] ?? null;
        if (!is_int($rId) || !isset($reviewSources[$rId])
            || ($facts['source_invoice']['id'] ?? null) !== $rId) {
            $this->fail('Reviewed R is not the original archive review case');
        }
        $rSource = $reviewSources[$rId];
        if (!is_array($facts['source_invoice'] ?? null) || count($rSource['invoice']) !== 24
            || count($facts['source_invoice']) !== 24 || array_diff_key($rSource['invoice'], $facts['source_invoice']) !== []) {
            $this->fail('Reviewed R must preserve all24 original source columns');
        }
        foreach ($rSource['invoice'] as $field => $value) {
            if (($rSource['invoice'][$field] ?? null) !== ($facts['source_invoice'][$field] ?? null)) {
                $this->fail('Reviewed R original source fields differ');
            }
        }
        $rBinding = $this->invoice($rInput, $rSource, 'R');
        HistoricalRectificationEvidence::assertPrepared($rInput['rectification'] ?? null, $rId);
        $rLink = $rInput['rectification'];
        if (($rInput['type'] ?? null) !== 'R1' || ($rLink['mode'] ?? null) !== 'DIFERENCIES'
            || ($rLink['original_legacy_id'] ?? null) !== ($facts['original_invoice']['id'] ?? null)
            || ($rLink['original_uuid_factura'] ?? null) !== ($facts['original_SIF_identity']['sif_uuid_factura'] ?? null)
            || ($rLink['original_num_visible'] ?? null) !== ($facts['original_invoice']['num'] ?? null)) {
            $this->fail('Reviewed R original, type or mode differs');
        }
        $sourceFiles['source-inputs/rectification.json'] = $rFiles['payload-input.json']['raw'];
        foreach ($rFiles as $name => $entry) $sourceFiles['evidence/rectification/' . $name] = $entry['raw'];
        $invoices[] = $rBinding;
        $sourceEntries[] = ['file' => 'source-inputs/rectification.json', 'sha256' => $rFiles['payload-input.json']['sha256'],
            'bytes' => $rFiles['payload-input.json']['bytes'], 'binding' => $rBinding, 'original_source' => $rSource];
        $this->uniqueInvoices($invoices);
        usort($invoices, static fn (array $a, array $b): int => $a['legacy_id'] <=> $b['legacy_id']);
        $sourcePackage = [
            'format' => 'PRISMA_UC011_REVIEWED_SOURCE65_PACKAGE_V1',
            'decision_id' => HistoricalInvoiceCoexistencePermit::DECISION_ID,
            'policy_sha256' => HistoricalInvoiceCoexistencePermit::POLICY_SHA256,
            'ordinary_report_sha256' => $options['ordinary-report-sha256'],
            'rectification_manifest_sha256' => $options['rectification-manifest-sha256'],
            'original_source_snapshot_sha256' => $report['source_sha256'],
            'source_authority_profile' => $report['source_authority_profile'],
            'source_authority_decision' => $report['source_authority_decision'],
            'source_inputs' => $sourceEntries,
            'files' => $this->descriptors($sourceFiles),
            'producer_sha256' => $producerHash,
            'source_rows_modified' => false, 'seven_other_R_cases_included' => false,
            'application_allowed' => false, 'ready_for_import' => false,
        ];
        $sourcePackageBytes = $this->json($sourcePackage);
        $permit = [
            'format' => HistoricalInvoiceCoexistencePermit::FORMAT,
            'decision_id' => HistoricalInvoiceCoexistencePermit::DECISION_ID,
            'policy_sha256' => HistoricalInvoiceCoexistencePermit::POLICY_SHA256,
            'source_sha256' => hash('sha256', $sourcePackageBytes),
            'target' => null, 'expires_at' => null,
            'fiscal_sequence_sha256' => null, 'fiscal_chain_sha256' => null,
            'checkpoints' => null, 'invoices' => $invoices,
        ];
        $bound = isset($options['target-profile-file']);
        if ($bound) {
            $target = $this->object($this->read($options['target-profile-file'], $options['target-profile-sha256']));
            $this->keys($target, ['format','server_uuid','target_schema','checkpoints','fiscal_sequence_sha256','fiscal_chain_sha256']);
            if ($target['format'] !== 'PRISMA_UC011_COEXISTENCE_TARGET_PROFILE_V1') $this->fail('Target profile format differs');
            $permit['target'] = ['server_uuid' => $target['server_uuid'], 'target_schema' => $target['target_schema']];
            foreach (['checkpoints','fiscal_sequence_sha256','fiscal_chain_sha256'] as $field) $permit[$field] = $target[$field];
            $permit['expires_at'] = $options['expires-at'];
            $permitBytes = $this->json($permit);
            HistoricalInvoiceCoexistencePermit::fromJson($permitBytes, hash('sha256', $permitBytes));
            $permitFile = 'permit.json';
        } else {
            $permitFile = 'permit-template.json';
            $permitBytes = $this->json(['format' => 'PRISMA_UC011_BOUNDED_COEXISTENCE_PLAN_V1',
                'status' => 'PREPARED_UNBOUND_NOT_ADMITTED', 'permit_template' => $permit,
                'ready_for_import' => false, 'application_allowed' => false]);
        }
        $status = $bound ? 'PREPARED_BOUND_NOT_ADMITTED' : 'PREPARED_UNBOUND_NOT_ADMITTED';
        $files = $sourceFiles + ['source-package.json' => $sourcePackageBytes, $permitFile => $permitBytes];
        $manifest = ['format' => 'PRISMA_UC011_COEXISTENCE_PREPARATION_MANIFEST_V1', 'status' => $status,
            'decision_id' => HistoricalInvoiceCoexistencePermit::DECISION_ID,
            'policy_sha256' => HistoricalInvoiceCoexistencePermit::POLICY_SHA256,
            'source_package_sha256' => hash('sha256', $sourcePackageBytes),
            'permit_file' => $permitFile, 'permit_sha256' => hash('sha256', $permitBytes),
            'bound' => $bound, 'invoices' => 65, 'ordinary' => 64, 'rectifying' => 1,
            'files' => $this->descriptors($files), 'database_connections' => 0,
            'hold_activated' => false, 'invoices_imported' => 0,
            'ready_for_import' => false, 'application_allowed' => false];
        $this->unchanged();
        if ($producerHash !== hash_file('sha256', __FILE__)) $this->fail('Preparation implementation changed');
        $oldUmask = umask(0077);
        try {
            if (!@mkdir($output, 0700)) $this->fail('Fresh private preparation output is required');
            $directory = @stat($output);
            foreach ($files as $name => $bytes) $this->write($output, $directory, $name, $bytes);
            $this->unchanged();
            $manifestBytes = $this->json($manifest);
            $this->write($output, $directory, 'manifest.json', $manifestBytes);
            $this->unchanged();
        } finally {
            umask($oldUmask);
        }
        return ['ok' => true, 'status' => $status, 'invoices' => 65, 'ordinary' => 64, 'rectifying' => 1,
            'bound' => $bound, 'manifest_sha256' => hash('sha256', $manifestBytes),
            'source_package_sha256' => hash('sha256', $sourcePackageBytes),
            'permit_sha256' => hash('sha256', $permitBytes), 'database_connections' => 0,
            'hold_activated' => false, 'invoices_imported' => 0,
            'ready_for_import' => false, 'application_allowed' => false];
    }

    private function options(array $arguments): array
    {
        if (!array_is_list($arguments) || count($arguments) > 32) $this->fail('Preparation requires a bounded CLI argument list');
        $allowed = ['ordinary-report-file','ordinary-report-sha256','rectification-manifest-file',
            'rectification-manifest-sha256','output-dir','target-profile-file','target-profile-sha256','expires-at'];
        $result = []; $mode = false;
        for ($i = 0; $i < count($arguments); $i++) {
            $token = $arguments[$i];
            if (!is_string($token)) $this->fail('Preparation arguments must be strings');
            if ($token === '--prepare-coexistence-plan') {
                if ($mode) $this->fail('Preparation mode is repeated');
                $mode = true; continue;
            }
            if (!str_starts_with($token, '--')) $this->fail('Unexpected preparation argument');
            $pair = explode('=', substr($token, 2), 2); $name = $pair[0];
            if (!in_array($name, $allowed, true) || isset($result[$name])) $this->fail('Unknown or repeated preparation option');
            $value = $pair[1] ?? ($arguments[++$i] ?? null);
            if (!is_string($value) || $value === '' || str_starts_with($value, '--')) $this->fail('Preparation option value is missing');
            $result[$name] = $value;
        }
        foreach (array_slice($allowed, 0, 5) as $required) if (!isset($result[$required])) $this->fail('Preparation input binding is incomplete');
        $targetCount = count(array_intersect(array_keys($result), ['target-profile-file','target-profile-sha256','expires-at']));
        if (!$mode || ($targetCount !== 0 && $targetCount !== 3)) $this->fail('Explicit preparation mode and complete optional target binding are required');
        foreach (['ordinary-report-sha256','rectification-manifest-sha256','target-profile-sha256'] as $key) if (isset($result[$key])) $this->digest($result[$key]);
        return $result;
    }

    private function boundFiles(mixed $entries, string $root, bool $ordinary): array
    {
        if (!is_array($entries) || !array_is_list($entries) || count($entries) < 1 || count($entries) > 100) $this->fail('Bound artifact list is invalid');
        $files = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) $this->fail('Bound artifact descriptor is invalid');
            $this->keys($entry, $ordinary ? ['file','bytes','sha256','kind','records'] : ['file','bytes','sha256']);
            $name = $entry['file'];
            if (!is_string($name) || preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*(?:\.[A-Za-z0-9_-]+)?$~D', $name) !== 1
                || isset($files[$name]) || !is_int($entry['bytes']) || $entry['bytes'] < 1 || $entry['bytes'] > 8388608
                || ($ordinary && (!is_string($entry['kind']) || !is_int($entry['records']) || $entry['records'] < 0))) $this->fail('Bound artifact path, size or count is invalid');
            $raw = $this->read($root . '/' . $name, $entry['sha256']);
            if (strlen($raw) !== $entry['bytes']) $this->fail('Bound artifact size differs');
            $files[$name] = $entry + ['raw' => $raw];
        }
        return $files;
    }

    private function invoice(array $input, mixed $source, string $series): array
    {
        if (!is_array($source) || !is_array($source['invoice'] ?? null) || ($source['links'] ?? null) !== []) $this->fail('Original source invoice or verified empty links are missing');
        $row = $source['invoice']; $id = $row['id'] ?? null;
        if (!is_int($id) || $id <= 0 || $id > 2147483647 || ($source['legacy_id'] ?? null) !== $id
            || ($input['legacy_id'] ?? null) !== $id || ($row['tipus'] ?? null) !== $series
            || ($row['entitat'] ?? null) !== 'Asso' || ($row['any'] ?? null) !== 2026) $this->fail('Original source65 identity or issuer scope differs');
        foreach (['source_id','id_factura_web'] as $alias) {
            if (array_key_exists($alias, $input) && $input[$alias] !== $id) $this->fail('Historical source identity aliases differ');
        }
        $payload = (new HistoricalInvoicePayloadBuilder())->build($input);
        if (($payload['series'] ?? null) !== $series || ($payload['year'] ?? null) !== 2026
            || ($payload['num_seq'] ?? null) !== ($row['ordre'] ?? null) || ($payload['num_visible'] ?? null) !== ($row['num'] ?? null)
            || ($payload['issue_date'] ?? null) !== ($row['data'] ?? null)
            || ($payload['payment_date'] ?? null) !== ($row['data_pagament'] ?? null)
            || ($payload['idempotency_key'] ?? null) !== 'HISTORIC|LEGACY:ASSO:' . $id
            || ($payload['issuer']['nif'] ?? null) !== 'G17881988'
            || ($payload['actor_type'] ?? null) !== 'PROCESS' || ($payload['payment_status'] ?? null) !== 'UNKNOWN'
            || ($payload['invoice_status'] ?? null) !== 'HISTORICAL' || ($payload['aeat_status'] ?? null) !== 'NO_VERIFACTU'
            || ($payload['type'] ?? null) !== ($series === 'A' ? 'F1' : 'R1')
            || ($payload['legacy_e_fact'] ?? null) !== ($row['E_FACT'] ?? null)
            || ($payload['emesa_abans_cobrament'] ?? null) !== 0
            || HistoricalInvoiceDecimal::canonical($payload['totals']['total'] ?? null) !== HistoricalInvoiceDecimal::canonical($row['import'] ?? null)) $this->fail('Built payload differs from the reviewed historical source65');
        foreach (['name'=>'rao','nif'=>'cif','address'=>'adreca','cp'=>'cp','city'=>'poblacio'] as $field => $original) {
            if (($payload['billing'][$field] ?? null) !== ($row[$original] ?? null)) $this->fail('Historical billing differs from the original source65');
        }
        $relations = $payload['relations'] ?? null;
        if (!is_array($relations) || count($relations) !== 1
            || ($relations[0]['source_type'] ?? null) !== 'HISTORIC_WEB_FACTURES'
            || ($relations[0]['source_id'] ?? null) !== $id
            || ($relations[0]['relation_type'] ?? null) !== 'HISTORIC_LINK') $this->fail('Exactly one faithful historical source alias is required');
        return ['legacy_id' => $id, 'series' => $payload['series'], 'year' => $payload['year'],
            'num_seq' => $payload['num_seq'], 'num_visible' => $payload['num_visible'],
            'idempotency_key' => $payload['idempotency_key'], 'payload_sha256' => HistoricalInvoiceCoexistencePermit::payloadDigest($payload)];
    }

    private function uniqueInvoices(array $invoices): void
    {
        $sets = [[],[],[],[]]; $types = ['A' => 0, 'R' => 0];
        foreach ($invoices as $invoice) {
            $keys = [$invoice['legacy_id'], $invoice['num_visible'], $invoice['series'] . ':' . $invoice['year'] . ':' . $invoice['num_seq'], $invoice['idempotency_key']];
            foreach ($keys as $i => $key) { if (isset($sets[$i][$key])) $this->fail('Source65 identities or numbers are repeated'); $sets[$i][$key] = true; }
            $types[$invoice['series']]++;
        }
        if (count($invoices) !== 65 || $types !== ['A' => 64, 'R' => 1]) $this->fail('Exactly the reviewed64A and1R are required');
    }

    private function read(string $path, mixed $expected): string
    {
        $this->digest($expected);
        $resolved = HistoricalInvoicePrivateInputGuard::resolvedFile($path, $this->checkout, $this->public);
        clearstatcache(true, $resolved); $before = @stat($resolved);
        if (!is_array($before) || $before['nlink'] !== 1 || !in_array($before['mode'] & 0777, [0400, 0600], true)) $this->fail('Private input must be a single-link private file');
        $bytes = HistoricalInvoicePrivateInputGuard::readBytes($path, $this->checkout, $this->public);
        clearstatcache(true, $resolved); $after = @stat($resolved);
        if ($this->identity($before) !== $this->identity($after) || !hash_equals($expected, hash('sha256', $bytes))) $this->fail('Private input changed or differs from its external binding');
        $binding = ['sha256' => $expected, 'identity' => $this->identity($after)];
        if (isset($this->inputs[$path]) && $this->inputs[$path] !== $binding) $this->fail('Repeated private input binding changed');
        $this->inputs[$path] = $binding;
        return $bytes;
    }

    private function unchanged(): void
    {
        foreach ($this->inputs as $path => $binding) $this->read($path, $binding['sha256']);
    }

    private function identity(mixed $s): array
    {
        if (!is_array($s)) $this->fail('Private file disappeared');
        return array_intersect_key($s, array_flip(['dev','ino','mode','nlink','size','mtime','ctime']));
    }

    private function outputPath(string $path): string
    {
        if ($path === '' || $path[0] !== '/' || str_contains($path, "\0") || file_exists($path) || is_link($path)) $this->fail('Fresh absolute private output is required');
        $cursor = '';
        foreach (explode('/', substr($path, 1)) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') $this->fail('Private output path is not canonical');
            $cursor .= '/' . $segment;
            if (is_link($cursor)) $this->fail('Private output symlinks are forbidden');
        }
        $parent = realpath(dirname($path));
        if ($parent === false || $parent !== dirname($path) || !is_dir($parent)
            || $path === $this->checkout || str_starts_with($path, $this->checkout . '/')
            || $path === $this->public || str_starts_with($path, $this->public . '/')) $this->fail('Private output must be outside the checkout and public root');
        return $path;
    }

    private function write(string $root, array $identity, string $name, string $bytes): void
    {
        clearstatcache(true, $root); $now = @stat($root);
        if (!is_array($now) || $now['dev'] !== $identity['dev'] || $now['ino'] !== $identity['ino'] || is_link($root) || ($now['mode'] & 0777) !== 0700 || realpath($root) !== $root) $this->fail('Private output directory changed');
        $parent = $root;
        foreach (explode('/', dirname($name)) as $segment) {
            if ($segment === '.') continue;
            $parent .= '/' . $segment;
            if (!is_dir($parent) && !@mkdir($parent, 0700)) $this->fail('Private output subdirectory creation failed');
            if (is_link($parent) || realpath($parent) !== $parent || (fileperms($parent) & 0777) !== 0700) $this->fail('Private output subdirectory changed');
        }
        $file = $root . '/' . $name; $handle = @fopen($file, 'xb');
        if (!is_resource($handle)) $this->fail('Private outputs are immutable and cannot be overwritten');
        try {
            $offset = 0;
            while ($offset < strlen($bytes)) {
                $written = fwrite($handle, substr($bytes, $offset));
                if (!is_int($written) || $written < 1) $this->fail('Private output write failed');
                $offset += $written;
            }
            if (!fflush($handle)) $this->fail('Private output flush failed');
            $s = fstat($handle);
            if (!is_array($s) || $s['nlink'] !== 1 || ($s['mode'] & 0777) !== 0600) $this->fail('Private output permissions or links differ');
        } finally { fclose($handle); }
        if (!hash_equals(hash('sha256', $bytes), hash_file('sha256', $file))) $this->fail('Private output bytes changed');
    }

    private function descriptors(array $files): array
    {
        $result = [];
        foreach ($files as $name => $bytes) $result[] = ['file' => $name, 'bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
        return $result;
    }

    private function object(string $bytes): array
    {
        try { $value = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { $this->fail('Private JSON input is invalid'); }
        if (!is_array($value) || array_is_list($value)) $this->fail('Private JSON object is required');
        return $value;
    }

    private function jsonLines(string $bytes, int $expected): array
    {
        if (!str_ends_with($bytes, "\n")) $this->fail('Bound source wrapper must retain its complete record terminator');
        $lines = explode("\n", substr($bytes, 0, -1));
        if (count($lines) !== $expected || $expected < 1) $this->fail('Bound source wrapper record count differs');
        return array_map(fn (string $line): array => $this->object($line), $lines);
    }

    private function keys(array $value, array $expected): void
    {
        $actual = array_keys($value); sort($actual); sort($expected);
        if ($actual !== $expected) $this->fail('Private descriptor fields are incomplete or unsupported');
    }

    private function digest(mixed $value): void
    {
        if (!is_string($value) || preg_match('/^[a-f0-9]{64}$/D', $value) !== 1) $this->fail('External SHA256 binding is required');
    }

    private function json(array $value): string
    {
        try { return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n"; }
        catch (\JsonException) { $this->fail('Private preparation JSON cannot be encoded'); }
    }

    private function fail(string $message): never
    {
        throw SifException::validation($message);
    }
}
