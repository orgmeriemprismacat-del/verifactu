<?php
declare(strict_types=1);
/**
 * Opt-in admission and replay proof for the finite C49 source-backed residual ordinary UC011 cohort.
 * Private source bytes, fixture evidence and an owned target profile are required.
 * This test creates no fixture, patches no guard and invokes no owner CLI.
 *
 * --target-profile=FILE --target-profile-sha256=SHA256
 * --source-root=DIRECTORY --source-json=FILE --source-json-sha256=SHA256
 * --source-zip=FILE --source-zip-sha256=SHA256
 * --fixture-proof=FILE --fixture-proof-sha256=SHA256
 * --previous-owner-proof=FILE --previous-owner-proof-sha256=SHA256
 * --output-private=DIRECTORY
 *
 * Missing arguments fail before autoload, PDO or service construction.
 */
define('ROOT', dirname(__DIR__, 2));
const SOURCE_SHA = '17c834878afa83967ff74feec8bfa8781e3f3d42c0e7256aa0c45d2486446bae';
const ZIP_SHA = '21402a3558fcf1cbd9ab71b1dcc4a58fa125ea31903bd52774b8e47b0bfa2ac5';
const MANIFEST_SHA = '291223f06112b8ff3f6ef25343bb8d6ace48b36e736dd0feea65dbbba25af472';
const PURE_SHA = '5928df1e87f1f0c9090ed267f8243f3e383489af63f73af1564660e592d26dca';
const PREVIOUS_SHA = '62ab75adeea51bb710d6a81dcff684efedef3a6ed337ffab4cdf02bc993953df';
const GOV49_FILE = '00-control/01-governanca/EXEC-MIGRACIO-RETORNS-RESIDUALS-ACREDITATS-2026-11-05-49.md';
const GOV49_SHA = '2ae59b7b085a68339f7b648213ce2bcf78f6fe36890e230e7184c862d35b37ae';
const ARCHIVE_SHA = 'ec248848223617dfe8589af833f9c7c9ce3629b0c19732810beef24356a97ecb';
const FIXTURE_INPUTS_SHA = '4a944ce0353eace4cbcad0ca64238624db40150ceae66175a57fc8d51da9305b';
$connections = 0; $serviceCalls = 0; $stage = 'ARGUMENTS';
function need(bool $ok, string $code): void { if (!$ok) throw new RuntimeException($code); }
function digest(string $path): string { $h = hash_file('sha256', $path); need(is_string($h), 'HASH_FAILED'); return $h; }
function privateDirectory(string $path): void {
    need(realpath($path) === $path && is_dir($path) && !is_link($path)
        && (fileperms($path) & 0777) === 0700, 'PRIVATE_DIRECTORY_REQUIRED');
    for ($p = $path; ; $p = dirname($p)) {
        need(!is_link($p) && !is_file($p . '/.git') && !is_dir($p . '/.git'), 'PRIVATE_DIRECTORY_INSIDE_GIT_OR_LINK');
        if ($p === '/') break;
    }
}
function privateBytes(string $path): string {
    need($path !== ROOT && !str_starts_with($path, ROOT . '/'), 'PRIVATE_INPUT_INSIDE_CHECKOUT');
    need(realpath($path) === $path && is_file($path) && !is_link($path), 'PRIVATE_INPUT_PATH_INVALID');
    for ($p = $path; $p !== '/'; $p = dirname($p)) {
        need(!is_link($p), 'PRIVATE_INPUT_SYMLINK');
        if ($p !== $path) need(!is_file($p . '/.git') && !is_dir($p . '/.git'), 'PRIVATE_INPUT_INSIDE_GIT');
    }
    $s = lstat($path);
    need(is_array($s) && ($s['mode'] & 0777) === 0600 && $s['nlink'] === 1 && $s['size'] <= 16777216, 'PRIVATE_INPUT_MODE_INVALID');
    $b = file_get_contents($path);
    need(is_string($b) && lstat($path) === $s, 'PRIVATE_INPUT_CHANGED');
    return $b;
}
function document(string $path, string $sha): array {
    need(preg_match('/^[a-f0-9]{64}$/D', $sha) === 1, 'EXTERNAL_SHA_REQUIRED');
    $bytes = privateBytes($path);
    need(hash_equals($sha, hash('sha256', $bytes)), 'PRIVATE_INPUT_SHA_CHANGED');
    $v = json_decode($bytes, true, 256, JSON_THROW_ON_ERROR);
    need(is_array($v), 'PRIVATE_OBJECT_REQUIRED'); return $v;
}
function memberPath(string $root, mixed $relative): string {
    need(is_string($relative) && $relative !== '' && !str_starts_with($relative, '/')
        && !str_contains($relative, chr(0)), 'RELATIVE_MEMBER_REQUIRED');
    foreach (explode('/', $relative) as $segment) need($segment !== '' && $segment !== '.' && $segment !== '..', 'MEMBER_TRAVERSAL');
    $path = $root . '/' . $relative;
    need(realpath($path) === $path && str_starts_with($path, $root . '/'), 'MEMBER_ESCAPES_ROOT'); return $path;
}
function save(string $name, array $data): string {
    global $proofDirectory;
    need(preg_match('/^[a-z0-9_-]+(?:_PRIVATE)?\.json$/iD', $name) === 1, 'PRIVATE_OUTPUT_NAME_INVALID');
    $path = $proofDirectory . '/' . $name; need(!file_exists($path) && !is_link($path), 'PRIVATE_OUTPUT_EXISTS');
    $bytes = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
    $old = umask(0077); try { $f = fopen($path, 'xb'); } finally { umask($old); }
    need(is_resource($f), 'PRIVATE_OUTPUT_CREATE_FAILED');
    try { need(fwrite($f, $bytes) === strlen($bytes) && fflush($f) && fsync($f), 'PRIVATE_OUTPUT_DURABILITY_FAILED'); }
    finally { fclose($f); } return hash('sha256', $bytes);
}
function rows(PDO $db, string $sql, array $args = []): array {
    $s = $db->prepare($sql); need($s instanceof PDOStatement && $s->execute($args) === true && $s->errorCode() === '00000', 'READ_FAILED');
    $r = $s->fetchAll(PDO::FETCH_ASSOC); need(is_array($r) && $s->errorCode() === '00000', 'FETCH_FAILED'); return $r;
}
function canonical(mixed $v): mixed {
    if (!is_array($v)) return $v; if (!array_is_list($v)) ksort($v, SORT_STRING);
    foreach ($v as $k => $x) $v[$k] = canonical($x); return $v;
}
function rowString(array $row): string {
    ksort($row, SORT_STRING); foreach ($row as &$v) if ($v !== null) $v = (string) $v; unset($v);
    return json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}
function hashRows(array $rows): string {
    $serialized = array_map('rowString', $rows); sort($serialized, SORT_STRING);
    return hash('sha256', json_encode($serialized, JSON_THROW_ON_ERROR));
}
function tableRows(PDO $db, string $table): array {
    need(preg_match('/^[a-z_][a-z0-9_]*$/D', $table) === 1, 'TABLE_NAME_INVALID'); return rows($db, 'SELECT * FROM `' . $table . '`');
}
function tableNames(PDO $db): array {
    $names = array_map(static fn(array $r): string => (string) array_values($r)[0], rows($db, 'SHOW TABLES'));
    sort($names, SORT_STRING); return $names;
}
function snapshot(PDO $db, array $tables): array {
    $snap = []; foreach ($tables as $t) { $r = tableRows($db, $t); $snap[$t] = ['rows' => count($r), 'sha256' => hashRows($r), 'data_PRIVATE' => $r]; }
    return $snap;
}
function summaries(array $snap): array { foreach ($snap as &$v) unset($v['data_PRIVATE']); unset($v); return $snap; }
function validateSnapshot(array $snap): void {
    foreach ($snap as $t => $v) need(is_string($t) && preg_match('/^[a-z_][a-z0-9_]*$/D', $t) === 1 && is_array($v)
        && is_array($v['data_PRIVATE'] ?? null) && ($v['rows'] ?? null) === count($v['data_PRIVATE'])
        && ($v['sha256'] ?? null) === hashRows($v['data_PRIVATE']), 'FIXTURE_SNAPSHOT_NOT_SELF_CONSISTENT');
}
function subtractRows(array $actual, array $protected): array {
    $counts = []; foreach ($protected as $r) { $s = rowString($r); $counts[$s] = ($counts[$s] ?? 0) + 1; }
    $new = []; foreach ($actual as $r) { $s = rowString($r); if (($counts[$s] ?? 0) > 0) $counts[$s]--; else $new[] = $r; }
    need(array_sum($counts) === 0, 'PROTECTED_EXISTING_ROW_CHANGED'); return $new;
}
function processGuard(): void {
    global $targetProfilePath, $targetProfileSha, $target;
    $fresh = Prisma\Sif\Service\WebInvoiceHistoricalPlanPreparation::readTargetProfile($targetProfilePath, $targetProfileSha);
    need(($fresh['mode'] ?? null) === 'isolated-lab' && $fresh === $target, 'OWNED_ISOLATED_TARGET_CHANGED');
}
function checkPins(array $private, array $code): void {
    foreach ($private as $path => $sha) need(hash('sha256', privateBytes($path)) === $sha, 'PRIVATE_SOURCE_CHANGED');
    foreach ($code as $path => $sha) need(digest($path) === $sha, 'OWNER_CODE_OR_POLICY_CHANGED');
}
function exactFamily(PDO $db, array $case, array $excludedActualChildren): void {
    $endpoints = [$case['normalized_payload']['rectification']['original_uuid_factura']];
    foreach ($case['preserved_foreign_sif_component']['factura'] as $h) $endpoints[] = $h['UUID_FACTURA'];
    $endpoints = array_values(array_unique($endpoints)); $marks = implode(',', array_fill(0, count($endpoints), '?'));
    $sql = 'SELECT * FROM factura_rectificacio WHERE (UUID_FACTURA_RECTIFICATIVA IN (' . $marks . ') OR UUID_FACTURA_RECTIFICADA IN (' . $marks . '))';
    $args = [...$endpoints, ...$endpoints];
    if ($excludedActualChildren !== []) { $sql .= ' AND UUID_FACTURA_RECTIFICATIVA NOT IN (' . implode(',', array_fill(0, count($excludedActualChildren), '?')) . ')'; $args = [...$args, ...$excludedActualChildren]; }
    $actual = rows($db, $sql . ' LIMIT 1001', $args);
    need(hashRows($actual) === hashRows($case['expected_parent_family_edges']), 'COMPLETE_PARENT_FAMILY_CHANGED');
    $component = $case['preserved_foreign_sif_component']; $uuids = array_column($component['factura'], 'UUID_FACTURA'); if ($uuids === []) return;
    $marks = implode(',', array_fill(0, count($uuids), '?'));
    foreach (array_keys($component) as $table) {
        if ($table === 'factura_rectificacio') {
            $sql = 'SELECT * FROM factura_rectificacio WHERE (UUID_FACTURA_RECTIFICATIVA IN (' . $marks . ') OR UUID_FACTURA_RECTIFICADA IN (' . $marks . '))'; $args = [...$uuids, ...$uuids];
            if ($excludedActualChildren !== []) { $sql .= ' AND UUID_FACTURA_RECTIFICATIVA NOT IN (' . implode(',', array_fill(0, count($excludedActualChildren), '?')) . ')'; $args = [...$args, ...$excludedActualChildren]; }
        } else { need(in_array($table, ['factura','factura_linia','fact_rels','historical_invoice_legacy_coverage'], true), 'FOREIGN_TABLE_INVALID'); $sql = 'SELECT * FROM `' . $table . '` WHERE UUID_FACTURA IN (' . $marks . ')'; $args = $uuids; }
        need(hashRows(rows($db, $sql . ' LIMIT 1001', $args)) === hashRows($component[$table]), 'FOREIGN_COMPONENT_FULL_ROWS_CHANGED');
    }
}
function assertSqlScalars(array $actual, array $expected, string $code): void {
    foreach ($expected as $key => $value) {
        need(array_key_exists($key, $actual), $code);
        need($value === null ? $actual[$key] === null : ($actual[$key] !== null && (string) $actual[$key] === (string) $value), $code);
    }
}
function resolveChildren(PDO $db, array $inputs, array $results): array {
    $children = [];
    foreach ($inputs as $n => $i) {
        $p = $i['payload']; $claims = rows($db, "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?", [$p['legacy_id']]);
        need(count($claims) === 1, 'ACTUAL_CHILD_CLAIM_NOT_UNIQUE'); $u = $claims[0]['UUID_FACTURA'];
        need(is_string($u) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $u) === 1 && $u === $results[$n]['uuid_factura'] && !isset($children[$u]), 'ACTUAL_CHILD_IDENTITY_CHANGED');
        $h = rows($db, 'SELECT * FROM factura WHERE UUID_FACTURA=?', [$u]);
        need(count($h) === 1 && $h[0]['NUM_VISIBLE'] === $p['num_visible'] && $h[0]['IDEMPOTENCY_KEY'] === $p['idempotency_key'] && $h[0]['IDEMPOTENCY_PAYLOAD_HASH'] === $i['material_sha256']
            && $h[0]['TIPUS_SERIE'] === 'R' && $h[0]['TIPUS_FACTURA'] === 'R1' && $h[0]['ESTAT_FACTURA'] === 'HISTORICAL' && $h[0]['ESTAT_AEAT'] === 'NO_VERIFACTU' && $h[0]['ESTAT_COBRAMENT'] === 'UNKNOWN'
            && $claims[0]['IDEMPOTENCY_KEY'] === $p['idempotency_key'], 'ACTUAL_IMPORTED_CHILD_HEADER_CHANGED');
        $billing = $p['billing']; $totals = $p['totals'];
        assertSqlScalars($h[0], [
            'ANY_FACT'=>$p['year'], 'NUM_SEQ'=>$p['num_seq'], 'DATA_EMISSIO'=>$p['issue_date'],
            'DATA_OPERACIO'=>$p['operation_date'] ?? null, 'DATA_PAGAMENT'=>$p['payment_date'] ?? null,
            'EMESA_ABANS_COBRAMENT'=>$p['emesa_abans_cobrament'], 'E_FACT'=>$p['legacy_e_fact'],
            'EMISSOR_NIF'=>$p['issuer']['nif'] ?? null, 'EMISSOR_NOM'=>$p['issuer']['name'] ?? null,
            'BILLING_NOM_RAO'=>$billing['name'], 'BILLING_NIF_CIF'=>$billing['nif'],
            'BILLING_ADRECA'=>$billing['address'] ?? null, 'BILLING_CP'=>$billing['cp'] ?? null,
            'BILLING_POBLACIO'=>$billing['city'] ?? null, 'BILLING_PROVINCIA'=>$billing['province'] ?? null,
            'BILLING_PAIS'=>$billing['country'] ?? 'ES', 'BILLING_EMAIL'=>$billing['email'] ?? null,
            'DESCRIPCIO_OPERACIO'=>$p['operation_description'] ?? null,
            'IMPORT_BASE'=>$totals['import_base'], 'DESC_IMPORT'=>$totals['discount'] ?? '0.00',
            'BASE_IMPOSABLE'=>$totals['taxable_base'], 'IVA_REGIM'=>$totals['iva_regim'] ?? 'EXEMPT',
            'IVA_PCT'=>$totals['iva_pct'] ?? '0.00', 'IVA_IMPORT'=>$totals['iva_import'] ?? '0.00',
            'INVERSIO_SUBJECTE_PASSIU'=>$totals['inversion_subjecte_passiu'] ?? 0,
            'CAUSA_EXEMPCIO_NO_SUBJECTA'=>$totals['exemption_reason'] ?? null,
            'RECARREC_EQUIVALENCIA_PCT'=>$totals['rec_equivalence_pct'] ?? null,
            'RECARREC_EQUIVALENCIA_IMPORT'=>$totals['rec_equivalence_import'] ?? null,
            'TOTAL'=>$totals['total'], 'SOURCE_CHANNEL'=>$p['source_channel'], 'CREATED_BY'=>$p['created_by'],
        ], 'ACTUAL_CHILD_HEADER_BODY_DIFFERS_FROM_CANONICAL_PAYLOAD');
        $rels = rows($db, 'SELECT * FROM fact_rels WHERE UUID_FACTURA=?', [$u]);
        need(count($rels) === 1 && $rels[0]['SOURCE_TYPE'] === 'HISTORIC_WEB_FACTURES' && (string) $rels[0]['SOURCE_ID'] === (string) $p['legacy_id'] && $rels[0]['RELATION_TYPE'] === 'HISTORIC_LINK', 'ACTUAL_CHILD_RELATION_CHANGED');
        $edges = rows($db, 'SELECT * FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=?', [$u]);
        need(count($edges) === 1 && $edges[0]['UUID_FACTURA_RECTIFICADA'] === $p['rectification']['original_uuid_factura'] && $edges[0]['MODE_RECTIFICACIO'] === $p['rectification']['mode'], 'ACTUAL_NEW_CHILD_EDGE_CHANGED');
        $lines = rows($db, 'SELECT * FROM factura_linia WHERE UUID_FACTURA=?', [$u]);
        need(count($lines) === 1 && count($p['lines']) === 1, 'ACTUAL_NEW_CHILD_LINE_CHANGED'); $line = $p['lines'][0];
        assertSqlScalars($lines[0], [
            'ORDRE'=>1, 'CONCEPTE'=>$line['concept'], 'DETALL'=>$line['detail'] ?? null,
            'QUANTITAT'=>$line['quantity'], 'PREU_UNITARI'=>$line['unit_price'],
            'IMPORT_BASE'=>$line['import_base'] ?? $line['base'],
            'DESC_ORIGEN'=>$line['discount_origin'] ?? null, 'DESC_MODE'=>$line['discount_mode'] ?? null,
            'DESC_ID'=>$line['discount_id'] ?? null, 'DESC_CODI_PROMO'=>$line['discount_code'] ?? null,
            'DESC_PCT'=>$line['discount_pct'] ?? null, 'DESC_IMPORT'=>$line['discount_amount'] ?? '0.00',
            'DESC_TEXT_VISIBLE'=>$line['discount_text'] ?? null, 'DESC_MOTIU_INTERN'=>$line['discount_internal_reason'] ?? null,
            'BASE_IMPOSABLE'=>$line['taxable_base'] ?? $line['base'], 'IVA_REGIM'=>$line['iva_regim'] ?? 'EXEMPT',
            'IVA_PCT'=>$line['iva_pct'] ?? '0.00', 'IVA_IMPORT'=>$line['iva_import'] ?? '0.00',
            'INVERSIO_SUBJECTE_PASSIU'=>$line['inversion_subjecte_passiu'] ?? 0,
            'CAUSA_EXEMPCIO_NO_SUBJECTA'=>$line['exemption_reason'] ?? null,
            'RECARREC_EQUIVALENCIA_PCT'=>$line['rec_equivalence_pct'] ?? null,
            'RECARREC_EQUIVALENCIA_IMPORT'=>$line['rec_equivalence_import'] ?? null,
            'TOTAL'=>$line['total'], 'SOURCE_TYPE'=>$line['source_type'] ?? null, 'SOURCE_ID'=>$line['source_id'] ?? null,
        ], 'ACTUAL_CHILD_LINE_BODY_DIFFERS_FROM_CANONICAL_PAYLOAD');
        $children[$u] = true;
    }
    need(count($children) === 8, 'EXACT_ACTUAL_CHILD_SCOPE_REQUIRED'); return array_keys($children);
}
try {
    need(PHP_SAPI === 'cli', 'CLI_ONLY'); $o = [];
    foreach (array_slice($argv, 1) as $a) {
        need(preg_match('/^--(target-profile|target-profile-sha256|source-root|source-json|source-json-sha256|source-zip|source-zip-sha256|fixture-proof|fixture-proof-sha256|previous-owner-proof|previous-owner-proof-sha256|output-private)=(.+)$/D', $a, $m) === 1 && !isset($o[$m[1]]), 'EXACT_EXPLICIT_ARGUMENTS_REQUIRED'); $o[$m[1]] = $m[2];
    }
    need(count($o) === 12, 'TWELVE_EXPLICIT_ARGUMENTS_REQUIRED');
    $proofDirectory = $o['output-private']; privateDirectory($proofDirectory); $sourceRoot = $o['source-root']; privateDirectory($sourceRoot);
    need($proofDirectory !== ROOT && !str_starts_with($proofDirectory, ROOT . '/'), 'PRIVATE_OUTPUT_INSIDE_CHECKOUT');
    need($proofDirectory !== $sourceRoot && !str_starts_with($proofDirectory, $sourceRoot . '/'), 'OUTPUT_INSIDE_SOURCE_ROOT');
    need(scandir($proofDirectory) === ['.', '..'], 'EMPTY_PRIVATE_PROOF_DIRECTORY_REQUIRED');
    need(!file_exists($proofDirectory . '/before_PRIVATE.json') && !file_exists($proofDirectory . '/final-proof_PRIVATE.json'), 'PRIVATE_OUTPUT_ALREADY_USED');
    need($o['source-json-sha256'] === SOURCE_SHA && $o['source-zip-sha256'] === ZIP_SHA && $o['previous-owner-proof-sha256'] === PREVIOUS_SHA, 'FINITE_SOURCE_PINS_REQUIRED');
    $stage = 'PRIVATE_SOURCE_GUARDS';
    $source = document($o['source-json'], SOURCE_SHA); $previous = document($o['previous-owner-proof'], PREVIOUS_SHA); $fixture = document($o['fixture-proof'], $o['fixture-proof-sha256']);
    need(hash('sha256', privateBytes($o['source-zip'])) === ZIP_SHA, 'SEALED_SOURCE_ZIP_CHANGED');
    $manifestPath = $sourceRoot . '/packet-manifest_PRIVATE.json'; $manifest = document($manifestPath, MANIFEST_SHA);
    $privatePins = [$o['source-json'] => SOURCE_SHA, $o['source-zip'] => ZIP_SHA, $o['previous-owner-proof'] => PREVIOUS_SHA, $o['fixture-proof'] => $o['fixture-proof-sha256'], $manifestPath => MANIFEST_SHA, $o['target-profile'] => $o['target-profile-sha256']];
    need(($manifest['fixed_handoff_entry'] ?? null) === 'documentary-source-backed8-handoff_PRIVATE.json' && ($manifest['source_cases_sha256'] ?? null) === SOURCE_SHA
        && ($manifest['pure_qualification_receipt_sha256'] ?? null) === PURE_SHA && ($manifest['current_normalizer_builder_repository_pure_PASS'] ?? null) === 8 && ($manifest['canonical_REVIEW'] ?? null) === 0, 'EXACT_SEALED_PACKET_REQUIRED');
    $declared = []; foreach ($manifest['files'] as $d) {
        need(is_array($d) && is_string($d['file'] ?? null) && !isset($declared[$d['file']]), 'DUPLICATE_PACKET_MEMBER');
        $path = $d['file'] === $manifest['fixed_handoff_entry'] ? $o['source-json'] : memberPath($sourceRoot, $d['file']);
        $b = privateBytes($path); need(strlen($b) === $d['bytes'] && hash('sha256', $b) === $d['sha256'], 'PACKET_MEMBER_CHANGED');
        $declared[$d['file']] = $d['sha256']; $privatePins[$path] = $d['sha256'];
    }
    $pure = document(memberPath($sourceRoot, $manifest['pure_qualification_receipt_file']), PURE_SHA);
    need(($pure['canonical_pure_PASS'] ?? null) === 8 && ($pure['canonical_REVIEW'] ?? null) === 0 && ($pure['preservation_checks_true'] ?? null) === 448 && ($pure['database_connections'] ?? null) === 0 && ($pure['writer_invoked'] ?? null) === false, 'PURE_QUALIFICATION_REQUIRED');
    $jobsPath = memberPath($sourceRoot, 'qualification-jobs_PRIVATE.json'); need(isset($declared['qualification-jobs_PRIVATE.json']), 'BOUND_JOBS_REQUIRED'); $jobs = document($jobsPath, $declared['qualification-jobs_PRIVATE.json']);
    need(($previous['status'] ?? null) === 'PASS' && ($previous['ordinary_default_imports'] ?? null) === 2 && ($previous['idempotent_replays'] ?? null) === 2 && ($previous['DEV_or_production_connected'] ?? null) === false && ($previous['coexistence65_permit_used'] ?? null) === false, 'PREVIOUS_ORDINARY_OWNER_PROOF_REQUIRED');
    need(($fixture['format'] ?? null) === 'PRISMA_C49_VERBATIM_SOURCE_FIXTURE_ADDON_V1' && ($fixture['status'] ?? null) === 'PASS' && ($fixture['target_profile_sha256'] ?? null) === $o['target-profile-sha256']
        && ($fixture['source_zip_sha256'] ?? null) === ZIP_SHA && ($fixture['source_json_sha256'] ?? null) === SOURCE_SHA && ($fixture['source_manifest_sha256'] ?? null) === MANIFEST_SHA
        && ($fixture['previous_owner_proof_sha256'] ?? null) === PREVIOUS_SHA && ($fixture['fixture_inputs_manifest_sha256'] ?? null) === FIXTURE_INPUTS_SHA
        && ($fixture['old594_and_WEB569_preserved'] ?? null) === true && ($fixture['no_ledger_counter_chain_or_existing_source_update'] ?? null) === true
        && ($fixture['Gov49_sha256'] ?? null) === GOV49_SHA && ($fixture['all_source_rows_verbatim'] ?? null) === true
        && ($fixture['no_guard_or_FK_disabled'] ?? null) === true && ($fixture['MigrationRunner_executed'] ?? null) === false
        && ($fixture['real_DEV_or_PROD_connected'] ?? null) === false && ($fixture['source_new_child_UUID_assigned'] ?? null) === false
        && ($fixture['owner_service_calls'] ?? null) === 0, 'VERBATIM_FIXTURE_PROOF_REQUIRED');
    if (isset($fixture['source_archive_sha256'])) need($fixture['source_archive_sha256'] === ARCHIVE_SHA, 'FIXTURE_ARCHIVE_SOURCE_CHANGED');
    $protected = $fixture['protected_before_addon_snapshots_PRIVATE'] ?? null; $expectedAfter = $fixture['after_addon_snapshots_PRIVATE'] ?? null;
    need(is_array($protected) && is_array($expectedAfter) && isset($protected['sif'], $protected['web'], $expectedAfter['sif'], $expectedAfter['web']), 'BOTH_CHANNEL_FIXTURE_SNAPSHOTS_REQUIRED');
    foreach (['sif','web'] as $channel) { validateSnapshot($protected[$channel]); validateSnapshot($expectedAfter[$channel]); need(array_keys($protected[$channel]) === array_keys($expectedAfter[$channel]), 'FIXTURE_TABLE_SET_CHANGED'); foreach ($protected[$channel] as $t => $v) subtractRows($expectedAfter[$channel][$t]['data_PRIVATE'], $v['data_PRIVATE']); }
    foreach ($previous['after_replay']['sif'] as $t => $v) {
        if (in_array($t, ['web_invoice_relation_outbox','web_invoice_relation_projection_event'], true)) continue;
        need(isset($protected['sif'][$t]) && $protected['sif'][$t]['rows'] === $v['rows'] && $protected['sif'][$t]['sha256'] === $v['sha256'], 'PREVIOUS_OWNER_BASELINE_CHANGED');
    }
    need($protected['sif']['factura']['rows'] === 594 && $protected['web']['inscripcions']['rows'] === 377 && $protected['web']['fact_rels']['rows'] === 569, 'ORIGINAL_OWNED_BASELINE_REQUIRED');
    $addonCounts = ['sif' => ['factura'=>9,'factura_linia'=>9,'historical_invoice_legacy_coverage'=>9,'fact_rels'=>11,'invoice_before_payment_coverage'=>2], 'web' => ['inscripcions'=>10,'fact_rels'=>9]];
    foreach (['sif','web'] as $channel) foreach ($protected[$channel] as $t => $v) { $delta = $addonCounts[$channel][$t] ?? 0; need($expectedAfter[$channel][$t]['rows'] === $v['rows'] + $delta, 'EXACT_VERBATIM_ADDON_COUNTS_REQUIRED'); if ($delta === 0) need($expectedAfter[$channel][$t]['sha256'] === $v['sha256'], 'OLD_SENTINEL_OR_AUDIT_CHANGED_IN_FIXTURE'); }
    $codePins = [ROOT . '/' . GOV49_FILE => GOV49_SHA]; need(digest(ROOT . '/' . GOV49_FILE) === GOV49_SHA, 'GOV49_CHANGED');
    $ownerPins=json_decode('{"sif/src/autoload.php":"12d02df5522a96ab19dfb8ac4a0b30aa06e5fc2092a73122c242cd5f950ba110","sif/src/Database/TransactionRunner.php":"abb4e67062b9d1d41df6646f820ef78a10ad438f6a138a17470a8b211c113b7f","sif/src/Database/MigrationReadOnlyPdo.php":"b72f7fb412f0937ceadcae937a89c2d3a946941ba074b3417c4f947da487a946","sif/src/Service/HistoricalInvoiceMigrationService.php":"9cc669fb12d226447e130eec0f945746dc8198a7e69a10d3f066f69ef236aa9a","sif/src/Service/HistoricalInvoiceMigrationPreflight.php":"d769c861b537f10780514d0a3400718e561f295330b11de0fa10ffd8403355b5","sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php":"ffc499780de1d6b983eca5544eb958bcc18be6e9620f09dad80617bba083f49a","sif/src/Service/HistoricalInvoicePayloadBuilder.php":"cbbf54a2511f100f4c777eaa165485b5c748d6078ed5409e169e5ae715a1203d","sif/src/Service/HistoricalInvoiceDecimal.php":"1482e0362487d234c2293bc0225480eae17ac3a2ad4811be17e4d0f8a888445d","sif/src/Service/HistoricalRectificationEvidence.php":"6f0ad4b11953fc4610e3196a5e083b60724b781d98469ea7f77a9175805ea58e","sif/src/Service/PayloadIdempotencyValidator.php":"7f839638af5f12079d7c16e1c28e0b85a01b9c8d7a3d81eb1fb0f3c17032de0b","sif/src/Repository/HistoricalInvoiceMigrationRepository.php":"c25958c71a14e3e828ca9a5cba64f04983506ace893e6b618d0037afc28d7578","sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php":"faa25c7582547a1253cde1b7fe096d454c5552615640ec43edbc804de4bb8552","sif/src/Repository/HistoricalInvoiceRectificationLinkRepository.php":"301fbe5cd0b4e1b438a4f6dc3684f7ec2fe67b14bf600363b62371f7aee243f3","sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php":"e370daf28e1e2488e39c0fd11b208557474b6768c01a6df1fea9d625ee53419b","sif/src/Repository/OperationalEventRepository.php":"3fb5100908618b4ee4bca167eb00a1d595cb8ca5fdb2359dfe1f49ab0c76fdef","sif/src/Repository/SifAuditEventRepository.php":"08316e4a3357daa452d87fd4ae2c2f45ad0c3dcffcfead0d8065d14c6731f711","sif/src/Repository/CommercialOperationRepository.php":"32e7a38ab1ceb30fa912bbfd94f70ce36495538443dad5c3402382fd49885866","sif/src/Contract/PayloadIdempotencyValidatorInterface.php":"bdc507ed170c8fdcfab56e683276d1b2d2daae76ebd2ed1521831ffddbd0e20b","sif/src/Domain/UuidGenerator.php":"8e797b0a4c0a2be7c7548503533c1c61762c92920c1da52128772afaaaea47d7","sif/src/Exception/SifException.php":"463f4805a48f6540c8311b25f9fff23306a6859b367be4be6c601495863f656d","sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql":"04459db5d2da8145ea59eb5419155c7c0f81c57db7eb682314188580f93233b7"}',true,64,JSON_THROW_ON_ERROR);
    foreach ($ownerPins as $p => $h) { need(digest(ROOT . '/' . $p) === $h, 'DEFAULT_OWNER_CLOSURE_CHANGED'); $codePins[ROOT . '/' . $p] = $h; }
    foreach ($jobs['owner_pure_core_files_sha256'] as $p => $h) { need(digest(ROOT . '/' . $p) === $h, 'PURE_OWNER_CORE_CHANGED'); $codePins[ROOT . '/' . $p] = $h; }
    foreach (['adapter_contract_separately_checked','existing_PROCESS_archive_producer'] as $key) { $d = $jobs[$key]; need(digest(ROOT . '/' . $d['file']) === $d['sha256'], 'ARCHIVE_PRODUCER_OR_ADAPTER_CHANGED'); $codePins[ROOT . '/' . $d['file']] = $d['sha256']; }
    $codePins[ROOT . '/' . $jobs['policy_path']] = $jobs['policy_sha256']; need(digest(ROOT . '/' . $jobs['policy_path']) === $jobs['policy_sha256'], 'EXISTING_C41_POLICY_CHANGED');
    $guardPath = ROOT . '/sif/src/Service/WebInvoiceHistoricalPlanPreparation.php'; $codePins[$guardPath] = digest($guardPath);
    $plannerPath = ROOT . '/sif/src/Service/WebSifInvoiceBridgePlanner.php'; $codePins[$plannerPath] = digest($plannerPath);
    $codePins[__FILE__] = digest(__FILE__);
    require ROOT . '/sif/src/autoload.php';
    $targetProfilePath = $o['target-profile']; $targetProfileSha = $o['target-profile-sha256'];
    $target = Prisma\Sif\Service\WebInvoiceHistoricalPlanPreparation::readTargetProfile($targetProfilePath, $targetProfileSha); need(($target['mode'] ?? null) === 'isolated-lab', 'OWNED_ISOLATED_MODE_REQUIRED'); processGuard();
    need(($source['format'] ?? null) === 'PRISMA_C49_SOURCE_BACKED_LEGACY_RETURNS_V1' && count($source['cases'] ?? []) === 8 && ($source['new_child_target_UUIDs_included'] ?? null) === false && ($source['owner_import_admission_tested'] ?? null) === false, 'EXACT_SOURCE_COHORT_REQUIRED');
    $builder = new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder(); $repository = new Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository(new Prisma\Sif\Domain\UuidGenerator()); $hasher = new Prisma\Sif\Service\PayloadIdempotencyValidator();
    $pureResults = []; foreach ($pure['results_PRIVATE'] as $r) { need(!isset($pureResults[$r['legacy_invoice_id']]), 'DUPLICATE_PURE_CASE'); $pureResults[$r['legacy_invoice_id']] = $r; }
    $inputs = []; $parents = []; $ids = []; $groups = []; $electronic = 0; $families = 0; $foreignCases = 0;
    foreach ($source['cases'] as $case) {
        $id = $case['legacy_invoice_id']; need(is_int($id) && $id > 0 && !isset($ids[$id]) && !isset($case['uuid_factura']) && !isset($case['normalized_payload']['uuid_factura']), 'PROSPECTIVE_CHILD_OR_DUPLICATE_SOURCE');
        $ids[$id] = true; $groups[$case['source_group']] = true; $r = $pureResults[$id] ?? null; need(is_array($r) && $r['status'] === 'PASS_CURRENT_OWNER_PURE_SOURCE_QUALIFICATION' && $r['input_sha256'] === $case['input_sha256'] && $r['normalized_material_sha256'] === $case['normalized_material_sha256'], 'PURE_CASE_BINDING_CHANGED');
        $path = memberPath($sourceRoot, $r['input_file']); need(($declared[$r['input_file']] ?? null) === $case['input_sha256'], 'FLAT_INPUT_NOT_IN_PACKET'); $flat = document($path, $case['input_sha256']);
        $payload = $builder->build($flat); $h = $hasher->calculateHash($repository->historicalMaterial($payload));
        need(canonical($payload) === canonical($case['normalized_payload']) && $h === $case['normalized_material_sha256'] && $payload['legacy_id'] === $id
            && $payload['series'] === 'R' && $payload['type'] === 'R1' && $payload['actor_type'] === 'PROCESS' && $payload['payment_status'] === 'UNKNOWN' && $payload['emesa_abans_cobrament'] === 0
            && in_array($payload['legacy_e_fact'], [0,1], true), 'ORDINARY_CANONICAL_SOURCE_MATERIAL_CHANGED');
        $electronic += $payload['legacy_e_fact']; $parent = $payload['rectification']; $u = $parent['original_uuid_factura'];
        need(!isset($parents[$u]) && str_starts_with($parent['original_num_visible'], 'A') && count($payload['relations']) === 1 && $payload['relations'][0]['source_type'] === 'HISTORIC_WEB_FACTURES' && $payload['relations'][0]['source_id'] === $id && $payload['relations'][0]['relation_type'] === 'HISTORIC_LINK', 'DISTINCT_ORDINARY_PARENT_OR_RELATION_REQUIRED'); $parents[$u] = $parent;
        $f = $case['preserved_foreign_sif_component']; need(array_keys(canonical($f)) === ['fact_rels','factura','factura_linia','factura_rectificacio','historical_invoice_legacy_coverage'], 'FOREIGN_COMPONENT_TABLE_SET_CHANGED');
        $n = array_sum(array_map('count', $f)); if ($n !== 0) { $foreignCases++; need($n === 8 && count($f['factura']) === 2 && count($f['factura_linia']) === 2 && count($f['historical_invoice_legacy_coverage']) === 2 && count($f['fact_rels']) === 2 && count($f['factura_rectificacio']) === 0, 'COMPLETE_OLD_FOREIGN_COMPONENT_REQUIRED'); }
        $families += count($case['expected_parent_family_edges']); need($case['expected_parent_family_edges'] === [], 'EXACT_EMPTY_OLD_FAMILY_REQUIRED');
        if ($n !== 0) { foreach ($f['factura'] as $oldHeader) need($oldHeader['TIPUS_SERIE'] === 'A', 'OLD_COMPONENT_MUST_CONTAIN_ONLY_ORIGINAL_AND_REPLACEMENT_A'); }
        $inputs[] = ['case' => $case, 'flat' => $flat, 'payload' => $payload, 'material_sha256' => $h];
    }
    need(count($inputs) === 8 && count($parents) === 8 && count($groups) === 8 && $electronic === 1 && $foreignCases === 1 && $families === 0, 'FINITE_8_SOURCE_SHAPE_CHANGED');
    $tuples = array_map(static fn(array $c): array => [$c['legacy_invoice_id'],$c['cohort'],$c['input_sha256'],$c['normalized_material_sha256']], $source['cases']);
    usort($tuples, static fn(array $a, array $b): int => $a[0] <=> $b[0]);
    $sourceDigests = ['source_case_set_sha256'=>hash('sha256',json_encode($tuples,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)), 'source_context_sha256'=>Prisma\Sif\Service\WebSifInvoiceBridgePlanner::historicalContextDigest($source['cases']), 'source_web_preservation_sha256'=>Prisma\Sif\Service\WebSifInvoiceBridgePlanner::historicalWebPreservationDigest($source['cases']), 'source_foreign_sif_component_sha256'=>Prisma\Sif\Service\WebSifInvoiceBridgePlanner::historicalForeignSifDigest($source['cases']), 'source_parent_family_edges_sha256'=>Prisma\Sif\Service\WebSifInvoiceBridgePlanner::historicalParentFamilyDigest($source['cases'])];
    foreach ($sourceDigests as $key => $value) need(($source[$key] ?? null) === $value, 'REVIEWED_SOURCE_PROOF_DIGEST_CHANGED');
    checkPins($privatePins, $codePins); processGuard();
    // Every private-file, code, source, policy and owned-target guard precedes PDO.
    $stage = 'NATIVE_READINESS'; need(in_array('mysql', PDO::getAvailableDrivers(), true), 'PDO_MYSQL_REQUIRED'); $dbs = []; $before = []; $tables = [];
    foreach (['sif','web'] as $channel) {
        $e = $target['targets'][$channel]; need(preg_match('/^migration_lab_[A-Za-z0-9_]+$/D', $e['database']) === 1, 'ONLY_OWNED_LAB_DATABASE'); processGuard();
        $dbs[$channel] = new PDO($e['dsn'], $e['user'], $e['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]); $connections++;
        $identity = rows($dbs[$channel], 'SELECT DATABASE() AS db,@@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS no_network');
        need(count($identity) === 1 && $identity[0]['db'] === $e['database'] && $identity[0]['uuid'] === $e['server_uuid'] && str_starts_with($identity[0]['version'], '8.0.40') && (string) $identity[0]['no_network'] === '1', 'ACTUAL_OWNED_SERVER_CHANGED');
        $tables[$channel] = tableNames($dbs[$channel]); $keys = array_keys($expectedAfter[$channel]); sort($keys, SORT_STRING); need($tables[$channel] === $keys, 'ACTUAL_FIXTURE_TABLE_SET_CHANGED');
        $before[$channel] = snapshot($dbs[$channel], $tables[$channel]); need(summaries($before[$channel]) === summaries($expectedAfter[$channel]), 'ACTUAL_WHOLE_FIXTURE_NOT_EXACT_VERBATIM_ADDON');
    }
    $db = $dbs['sif']; $business = ['factura','factura_linia','fact_rels','historical_invoice_legacy_coverage','factura_rectificacio']; $audit = ['operational_event','sif_audit_event'];
    foreach (['fiscal_sequence'=>2,'fiscal_chain_state'=>1,'sif_schema_migration'=>149,'operational_event'=>510,'sif_audit_event'=>510,'invoice_before_payment_coverage'=>9] as $t => $n) need(($before['sif'][$t]['rows'] ?? null) === $n, 'EXACT_NATIVE_BASELINE_COUNT_CHANGED');
    foreach ($inputs as $i) {
        $p = $i['payload']; $parent = $p['rectification']; $h = rows($db, 'SELECT * FROM factura WHERE UUID_FACTURA=?', [$parent['original_uuid_factura']]);
        need(count($h) === 1 && $h[0]['NUM_VISIBLE'] === $parent['original_num_visible'] && $h[0]['TIPUS_SERIE'] === 'A' && $h[0]['ESTAT_FACTURA'] === 'HISTORICAL' && $h[0]['ESTAT_AEAT'] === 'NO_VERIFACTU' && $h[0]['SOURCE_CHANNEL'] === 'MIGRACIO', 'ACTUAL_PARENT_NOT_READY');
        $c = rows($db, "SELECT * FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?", [$parent['original_legacy_id']]); need(count($c) === 1 && $c[0]['UUID_FACTURA'] === $parent['original_uuid_factura'], 'ACTUAL_PARENT_CLAIM_CHANGED'); exactFamily($db, $i['case'], []);
    }
    $coverage = new Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight(); $readiness = $coverage->inspect($db); need(Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($readiness), 'DEFAULT_COVERAGE_NOT_READY');
    $preflight = new Prisma\Sif\Service\HistoricalInvoiceMigrationPreflight(); $db->beginTransaction(); try {
        foreach ($inputs as $i) { $p = $i['payload']; need(rows($db, 'SELECT ID FROM factura WHERE IDEMPOTENCY_KEY=? OR NUM_VISIBLE=? OR (TIPUS_SERIE=? AND ANY_FACT=? AND NUM_SEQ=?)', [$p['idempotency_key'],$p['num_visible'],$p['series'],$p['year'],$p['num_seq']]) === [], 'NEW_TARGET_ALREADY_PRESENT_OR_COLLIDING'); need(rows($db, "SELECT ID FROM historical_invoice_legacy_coverage WHERE SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?", [$p['legacy_id']]) === [], 'NEW_SOURCE_ALREADY_CLAIMED'); $preflight->assertSafe($db, $p); }
    } finally { $db->rollBack(); }
    checkPins($privatePins, $codePins); processGuard(); save('before_PRIVATE.json', ['source_and_fixture_pins'=>$privatePins,'owner_code_and_policy_pins'=>$codePins,'default_readiness'=>$readiness,'snapshots_PRIVATE'=>$before,'fixture_ledger_copy_not_MigrationRunner_execution'=>true]);
    // Exact ordinary constructor: no fourth argument, custom guard or staging.
    $service = new Prisma\Sif\Service\HistoricalInvoiceMigrationService(new Prisma\Sif\Database\TransactionRunner($db), new Prisma\Sif\Service\HistoricalInvoicePayloadBuilder(), new Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository(new Prisma\Sif\Domain\UuidGenerator()));
    $stage = 'ORDINARY_8_IMPORTS'; $results = [];
    foreach ($inputs as $n => $i) { $r = $service->importHistoricalInvoice($i['flat']); $serviceCalls++; need(($r['ok'] ?? null) === true && ($r['idempotency_reused'] ?? null) === false, 'ORDINARY_OWNER_IMPORT_NOT_FRESH'); $results[$n] = $r; save(sprintf('case-%03d-import_PRIVATE.json', $n + 1), ['legacy_source_id'=>$i['payload']['legacy_id'],'result'=>$r,'expected_material_sha256'=>$i['material_sha256']]); }
    $actualChildren = resolveChildren($db, $inputs, $results); foreach ($inputs as $i) exactFamily($db, $i['case'], $actualChildren);
    $afterImports = []; foreach (['sif','web'] as $channel) $afterImports[$channel] = snapshot($dbs[$channel], $tables[$channel]);
    foreach ($before['sif'] as $t => $v) subtractRows($afterImports['sif'][$t]['data_PRIVATE'], $v['data_PRIVATE']);
    foreach ($business as $t) need($afterImports['sif'][$t]['rows'] === $before['sif'][$t]['rows'] + 8, 'EXACT_8_BUSINESS_INSERTS_REQUIRED');
    foreach ($audit as $t) need($afterImports['sif'][$t]['rows'] === $before['sif'][$t]['rows'] + 8, 'EXACT_8_IMPORT_AUDITS_REQUIRED');
    $stage = 'ORDINARY_8_REPLAYS'; processGuard(); checkPins($privatePins, $codePins);
    foreach ($inputs as $n => $i) { $r = $service->importHistoricalInvoice($i['flat']); $serviceCalls++; need(($r['ok'] ?? null) === true && ($r['idempotency_reused'] ?? null) === true && $r['uuid_factura'] === $results[$n]['uuid_factura'], 'ORDINARY_OWNER_REPLAY_CHANGED'); save(sprintf('case-%03d-replay_PRIVATE.json', $n + 1), ['legacy_source_id'=>$i['payload']['legacy_id'],'result'=>$r]); }
    need(resolveChildren($db, $inputs, $results) === $actualChildren, 'ACTUAL_CLAIMED_CHILD_SCOPE_CHANGED'); foreach ($inputs as $i) exactFamily($db, $i['case'], $actualChildren);
    $final = []; foreach (['sif','web'] as $channel) $final[$channel] = snapshot($dbs[$channel], $tables[$channel]);
    foreach ($before['sif'] as $t => $v) {
        subtractRows($final['sif'][$t]['data_PRIVATE'], $v['data_PRIVATE']);
        if (in_array($t, $business, true)) { need($final['sif'][$t]['sha256'] === $afterImports['sif'][$t]['sha256'], 'BUSINESS_GRAPH_CHANGED_ON_REPLAY');
            $retained = array_values(array_filter($final['sif'][$t]['data_PRIVATE'], static fn(array $r): bool => !in_array($r[$t === 'factura_rectificacio' ? 'UUID_FACTURA_RECTIFICATIVA' : 'UUID_FACTURA'], $actualChildren, true)));
            need(hashRows($retained) === $v['sha256'], 'OLD_BUSINESS_GRAPH_NOT_EXACT_AFTER_ACTUAL_CHILD_EXCLUSION');
        } elseif (in_array($t, $audit, true)) need($final['sif'][$t]['rows'] === $v['rows'] + 16, 'EXACT_16_TECHNICAL_AUDITS_REQUIRED');
        else need($final['sif'][$t]['sha256'] === $v['sha256'] && $afterImports['sif'][$t]['sha256'] === $v['sha256'], 'COUNTER_LEDGER_PAYMENT_COVERAGE_DOCUMENT_OR_OTHER_TABLE_CHANGED');
    }
    need(summaries($final['web']) === summaries($before['web']) && summaries($afterImports['web']) === summaries($before['web']), 'WEB_SOURCE_OR_EXISTING_LINKS_CHANGED_BY_OWNER');
    $eventKinds = []; foreach (subtractRows($final['sif']['operational_event']['data_PRIVATE'], $before['sif']['operational_event']['data_PRIVATE']) as $e) {
        need($e['OPERATION_TYPE'] === 'HISTORICAL_INVOICE_IMPORT' && $e['UUID_PAYMENT'] === null && in_array($e['UUID_FACTURA'], $actualChildren, true) && $e['FISCAL_IMPACT'] === 'HISTORICAL_NO_VERIFACTU' && $e['ECONOMIC_IMPACT'] === 'NONE' && $e['STATUS'] === 'COMPLETED' && in_array($e['REASON_CODE'], ['HISTORICAL_INVOICE_IMPORTED','HISTORICAL_INVOICE_REUSED'], true), 'UNEXPECTED_FINANCIAL_OR_FISCAL_EVENT'); $eventKinds[$e['REASON_CODE']] = ($eventKinds[$e['REASON_CODE']] ?? 0) + 1;
    }
    need(($eventKinds['HISTORICAL_INVOICE_IMPORTED'] ?? 0) === 8 && ($eventKinds['HISTORICAL_INVOICE_REUSED'] ?? 0) === 8, 'AUDIT_IMPORT_REPLAY_SPLIT_CHANGED');
    foreach (subtractRows($final['sif']['sif_audit_event']['data_PRIVATE'], $before['sif']['sif_audit_event']['data_PRIVATE']) as $e) need($e['ACTION'] === 'IMPORT_HISTORICAL_INVOICE' && $e['RESOURCE_TYPE'] === 'FACTURA' && in_array($e['RESOURCE_ID'], $actualChildren, true) && in_array($e['RESULT'], ['SUCCEEDED','REUSED'], true), 'UNEXPECTED_AUDIT_ACTION');
    need(Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($coverage->inspect($db)), 'FINAL_DEFAULT_COVERAGE_NOT_READY'); checkPins($privatePins, $codePins); processGuard(); need($serviceCalls === 16, 'EXACT_ORDINARY_CALL_COUNT_REQUIRED');
    $stage = 'PASS'; $proof = ['format'=>'C49_PRIVATE_NATIVE_DEFAULT_OWNER_R8_ADMISSION_AND_REPLAY_V1','status'=>'PASS','ordinary_default_imports'=>8,'idempotent_replays'=>8,'actual_default_service_calls'=>$serviceCalls,'source_zip_sha256'=>ZIP_SHA,'source_json_sha256'=>SOURCE_SHA,'source_manifest_sha256'=>MANIFEST_SHA,'source_pure_qualification_sha256'=>PURE_SHA,'fixture_proof_sha256'=>$o['fixture-proof-sha256'],'previous_owner_proof_sha256'=>PREVIOUS_SHA,'target_profile_sha256'=>$targetProfileSha,'before'=>['sif'=>summaries($before['sif']),'web'=>summaries($before['web'])],'after_imports'=>['sif'=>summaries($afterImports['sif']),'web'=>summaries($afterImports['web'])],'after_replay'=>['sif'=>summaries($final['sif']),'web'=>summaries($final['web'])],'actual_new_claimed_child_UUIDs_PRIVATE'=>$actualChildren,'owner_call_results_PRIVATE'=>$results,'default_preflight_and_coverage_readiness_used'=>true,'full_new_header_and_line_body_readback_matches_canonical_payload'=>true,'protected_old594_and_all_addon_rows_unchanged'=>true,'complete_old_parent_families_and_foreign_component_unchanged'=>true,'all_WEB_rows_and_existing_links_unchanged'=>true,'ledger149_sequence_chain_coverage_and_all_other_tables_unchanged'=>true,'ledger_restoration_not_MigrationRunner_execution'=>true,'capacity_allocation_invented'=>false,'coexistence65_permit_used'=>false,'staging_or_fake_guards_used'=>false,'owner_CLI_invoked_or_patched'=>false,'DEV_or_production_connected'=>false,'connections'=>$connections,'SQL_executed_only_in_owned_disposable_native_lab'=>true,'real_application_authorized'=>false,'all_data_migrated'=>false,'source_and_fixture_pins'=>$privatePins,'owner_code_and_policy_pins'=>$codePins];
    $sha = save('final-proof_PRIVATE.json', $proof);
    echo json_encode(['status'=>'PASS','ordinary_default_imports'=>8,'idempotent_replays'=>8,'actual_default_service_calls'=>$serviceCalls,'protected_old_graphs_and_WEB_unchanged'=>true,'fiscal_or_financial_effects'=>0,'private_proof_sha256'=>$sha,'DEV_or_production_connected'=>false], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $e) {
    $code = preg_match('/^[A-Z0-9_]{2,110}$/D', $e->getMessage()) === 1 ? $e->getMessage() : 'PRIVATE_R8_OWNER_PROOF_FAILED';
    fwrite(STDERR, json_encode(['status'=>'FAIL','stage'=>$stage,'code'=>$code,'exception'=>get_class($e),'database_connections'=>$connections,'owner_service_calls'=>$serviceCalls], JSON_THROW_ON_ERROR) . PHP_EOL); exit(2);
}
