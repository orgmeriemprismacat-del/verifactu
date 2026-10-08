<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceCandidatePreflightService;
use Prisma\Sif\Service\HistoricalInvoiceInventoryService;
use Prisma\Sif\Service\HistoricalInvoiceMaterialEvidenceVerifier;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilderFactory;
use Prisma\Sif\Service\PrivateDocumentStore;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This script can only run from CLI.\n");
    exit(1);
}

$config = require dirname(__DIR__) . '/config/sif.php';
$environment = strtolower(trim((string) ($config['env'] ?? 'local')));
if (in_array($environment, ['prod', 'production'], true)) {
    fwrite(STDERR, "Historical invoice preflight refuses SIF_ENV=production.\n");
    exit(1);
}

$legacyId = null;
$payloadFiles = [];
$evidenceFile = null;
$materialEvidenceFile = null;
foreach (array_slice($argv, 1) as $arg) {
    $arg = (string) $arg;

    if (str_starts_with($arg, '--legacy-id=')) {
        $value = substr($arg, strlen('--legacy-id='));
        if (!ctype_digit($value) || (int) $value <= 0) {
            fwrite(STDERR, "Invalid --legacy-id.\n");
            exit(1);
        }
        $legacyId = (int) $value;
        continue;
    }

    if (str_starts_with($arg, '--material-evidence-file=')) {
        $path = trim(substr($arg, strlen('--material-evidence-file=')));
        if ($path === '') {
            fwrite(STDERR, "Invalid --material-evidence-file.\n");
            exit(1);
        }
        $materialEvidenceFile = $path;
        continue;
    }

    if (str_starts_with($arg, '--evidence-file=')) {
        $path = trim(substr($arg, strlen('--evidence-file=')));
        if ($path === '') {
            fwrite(STDERR, "Invalid --evidence-file.\n");
            exit(1);
        }
        $evidenceFile = $path;
        continue;
    }

    if (str_starts_with($arg, '--payload-file=')) {
        $path = trim(substr($arg, strlen('--payload-file=')));
        if ($path === '') {
            fwrite(STDERR, "Invalid --payload-file.\n");
            exit(1);
        }
        $payloadFiles[] = $path;
    }
}

try {
    if ($evidenceFile !== null && $environment !== 'preproduction') {
        throw SifException::conflict(
            'Historical promotion evidence can only be written in preproduction'
        );
    }

    $sifDb = ConnectionFactory::make($config);
    $legacyDb = ConnectionFactory::makeLegacy($config);

    $documentRoot = trim((string) ($config['documents']['root'] ?? ''));
    $documentStore = null;
    $documentStorageReady = false;
    if ($documentRoot !== '') {
        try {
            $documentStore = new PrivateDocumentStore(
                $documentRoot,
                (int) ($config['documents']['max_bytes'] ?? 20971520)
            );
            $documentStorageReady = true;
        } catch (\Throwable) {
            $documentStore = null;
        }
    }

    $materialEvidence = $materialEvidenceFile === null
        ? null
        : (new HistoricalInvoiceMaterialEvidenceVerifier())->load(
            $materialEvidenceFile,
            'preproduction'
        );

    $inventory = (new HistoricalInvoiceInventoryService())->inventory(
        $sifDb,
        $legacyDb,
        $legacyId,
        $documentStore,
        $materialEvidence
    );

    $summary = (array) ($inventory['summary'] ?? []);
    $requiredCandidateItems = [];
    foreach ((array) ($inventory['items'] ?? []) as $item) {
        if (($item['status'] ?? '') !== 'NOT_IMPORTED') {
            continue;
        }
        $candidateLegacyId = (int) ($item['legacy_id'] ?? 0);
        if ($candidateLegacyId > 0) {
            $requiredCandidateItems[$candidateLegacyId] = $item;
        }
    }
    $requiredCandidateIds = array_map(
        'intval',
        array_keys($requiredCandidateItems)
    );
    sort($requiredCandidateIds);

    $candidateService = new HistoricalInvoiceCandidatePreflightService(
        HistoricalInvoicePayloadBuilderFactory::fromConfig($config)
    );
    $candidateResults = [];
    $providedCandidateIds = [];
    $candidatePayloadsValid = true;
    $candidatePayloadsMatchLegacySource = true;

    foreach ($payloadFiles as $index => $payloadFile) {
        try {
            [$rawCandidatePayload, $payload] = readCandidatePayloadFile($payloadFile);
            $candidate = $candidateService->check($sifDb, $payload);
            $candidate['payload_hash'] = hash('sha256', $rawCandidatePayload);
            $candidateLegacyId = (int) ($candidate['legacy_id'] ?? 0);

            $legacyItem = $requiredCandidateItems[$candidateLegacyId] ?? null;
            if (is_array($legacyItem)) {
                $candidate['legacy_material_hash'] = strtolower(trim((string) (
                    $legacyItem['legacy_material_hash'] ?? ''
                )));
                $candidate['source_match'] = candidateMatchesLegacySource(
                    is_array($candidate['source_comparison'] ?? null)
                        ? $candidate['source_comparison']
                        : [],
                    $legacyItem
                );
                if ($candidate['source_match'] !== true) {
                    $candidatePayloadsMatchLegacySource = false;
                    throw SifException::conflict(
                        'Historical candidate payload does not match its legacy web.factures source'
                    );
                }
            } else {
                $candidate['source_match'] = null;
            }

            unset($candidate['source_comparison']);

            if (isset($providedCandidateIds[$candidateLegacyId])) {
                throw SifException::validation(
                    'Duplicate historical candidate payload for the same legacy invoice ID'
                );
            }

            $providedCandidateIds[$candidateLegacyId] = true;
            $candidate['candidate_index'] = $index + 1;
            $candidateResults[] = $candidate;
        } catch (\Throwable $exception) {
            $candidatePayloadsValid = false;
            $candidateResults[] = [
                'ok' => false,
                'read_only' => true,
                'candidate_index' => $index + 1,
                'error' => $exception->getMessage(),
                'code' => $exception->getCode(),
            ];
        }
    }

    $providedCandidateIds = array_map('intval', array_keys($providedCandidateIds));
    sort($providedCandidateIds);
    $missingCandidateIds = array_values(array_diff(
        $requiredCandidateIds,
        $providedCandidateIds
    ));
    $unexpectedCandidateIds = array_values(array_diff(
        $providedCandidateIds,
        $requiredCandidateIds
    ));
    sort($missingCandidateIds);
    sort($unexpectedCandidateIds);

    $candidatePayloadsComplete = $missingCandidateIds === [];
    $candidatePayloadsScopeExact = $unexpectedCandidateIds === [];

    $guardEnabled = filter_var(
        getenv('SIF_BLOCK_LEGACY_INVOICE_MUTATIONS') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    );
    $queryEnabled = filter_var(
        getenv('SIF_UC007_QUERY_ENABLED') ?: '0',
        FILTER_VALIDATE_BOOLEAN
    );

    $checks = [
        'sif_connection' => true,
        'legacy_connection' => true,
        'source_rows_valid' => (int) ($summary['invalid_legacy'] ?? 0) === 0,
        'single_issuer_mode' => strtolower((string) ($config['historical_invoice_migration']['issuer_mode'] ?? '')) === 'single',
        'single_issuer_configured' => trim((string) ($config['historical_invoice_migration']['issuer_nif'] ?? '')) !== '',
        'existing_imports_unambiguous' => (int) ($summary['ambiguous'] ?? 0) === 0,
        'existing_imports_consistent' => (int) ($summary['mismatch'] ?? 0) === 0,
        'candidate_payloads_complete' => $candidatePayloadsComplete,
        'candidate_payloads_scope_exact' => $candidatePayloadsScopeExact,
        'candidate_payloads_match_legacy_source' =>
            $candidatePayloadsMatchLegacySource,
        'candidate_payloads_valid' => $candidatePayloadsValid,
        'document_storage_configured' => $documentStorageReady,
        'legacy_mutation_guard_enabled' => $guardEnabled,
        'uc007_query_enabled' => $queryEnabled,
        'production_authorized' => false,
    ];

    $readyForMigration = $checks['source_rows_valid']
        && $checks['single_issuer_mode']
        && $checks['single_issuer_configured']
        && $checks['existing_imports_unambiguous']
        && $checks['existing_imports_consistent']
        && $checks['candidate_payloads_complete']
        && $checks['candidate_payloads_scope_exact']
        && $checks['candidate_payloads_match_legacy_source']
        && $checks['candidate_payloads_valid']
        && $checks['document_storage_configured']
        && $checks['legacy_mutation_guard_enabled']
        && $checks['uc007_query_enabled'];

    $result = [
        'ok' => true,
        'read_only' => true,
        'production_authorized' => false,
        'scope' => 'historical_invoice_preflight',
        'environment' => (string) ($config['env'] ?? 'local'),
        'legacy_id' => $legacyId,
        'checks' => $checks,
        'ready_for_controlled_migration' => $readyForMigration,
        'ready_to_close_reconciliation' => (bool) ($inventory['fully_reconciled'] ?? false),
        'candidates' => [
            'required_count' => count($requiredCandidateIds),
            'provided_count' => count($providedCandidateIds),
            'missing_legacy_ids' => $missingCandidateIds,
            'unexpected_legacy_ids' => $unexpectedCandidateIds,
            'results' => $candidateResults,
        ],
        'inventory' => [
            'summary' => $summary,
            'groups' => $inventory['groups'] ?? [],
            'operationally_reconciled' => $inventory['operationally_reconciled'] ?? false,
            'materially_reconciled' => $inventory['materially_reconciled'] ?? false,
            'fully_reconciled' => $inventory['fully_reconciled'] ?? false,
            'document_verification_enabled' => $inventory['document_verification_enabled'] ?? false,
            'material_evidence_enabled' => $inventory['material_evidence_enabled'] ?? false,
            'material_evidence_hash' => $inventory['material_evidence_hash'] ?? null,
        ],
    ];

    $json = json_encode(
        $result,
        JSON_PRETTY_PRINT
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR
    ) . PHP_EOL;

    if ($evidenceFile !== null) {
        writePrivateEvidenceFile($evidenceFile, $json);
    }

    echo $json;
    exit($readyForMigration ? 0 : 2);
} catch (\Throwable $exception) {
    echo json_encode([
        'ok' => false,
        'read_only' => true,
        'production_authorized' => false,
        'scope' => 'historical_invoice_preflight',
        'error' => $exception->getMessage(),
        'code' => $exception->getCode(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit(1);
}

function candidateMatchesLegacySource(
    array $candidate,
    array $legacy
): bool {
    $pairs = [
        [
            strtoupper(trim((string) ($candidate['num_visible'] ?? ''))),
            strtoupper(trim((string) ($legacy['num_visible'] ?? ''))),
        ],
        [
            substr((string) ($candidate['issue_date'] ?? ''), 0, 10),
            substr((string) ($legacy['issue_date'] ?? ''), 0, 10),
        ],
        [
            trim((string) ($candidate['billing_nif_fingerprint'] ?? '')),
            trim((string) ($legacy['billing_nif_fingerprint'] ?? '')),
        ],
        [
            number_format((float) ($candidate['total'] ?? 0), 2, '.', ''),
            number_format((float) ($legacy['total'] ?? 0), 2, '.', ''),
        ],
        [
            $candidate['payment_date'] ?? null,
            $legacy['payment_date'] ?? null,
        ],
        [
            $candidate['factura_relacionada'] ?? null,
            $legacy['factura_relacionada'] ?? null,
        ],
    ];

    foreach ($pairs as [$actual, $expected]) {
        if ($actual !== $expected) {
            return false;
        }
    }

    foreach ([
        'billing_name_fingerprint',
        'billing_address_fingerprint',
        'billing_cp_fingerprint',
        'billing_city_fingerprint',
    ] as $field) {
        $expected = $legacy[$field] ?? null;
        if ($expected !== null && ($candidate[$field] ?? null) !== $expected) {
            return false;
        }
    }

    $legacyEFact = $legacy['legacy_e_fact'] ?? null;
    if ($legacyEFact !== null
        && (int) ($candidate['legacy_e_fact'] ?? -1) !== (int) $legacyEFact
    ) {
        return false;
    }

    return preg_match(
        '/^[0-9a-f]{64}$/D',
        strtolower(trim((string) ($legacy['legacy_material_hash'] ?? '')))
    ) === 1;
}

function readCandidatePayloadFile(string $payloadFile): array
{
    $json = file_get_contents($payloadFile);
    if ($json === false) {
        throw SifException::validation(
            'Could not read historical candidate payload file'
        );
    }

    $payload = json_decode($json, true);
    if (!is_array($payload)) {
        throw SifException::validation(
            'Invalid historical candidate payload JSON'
        );
    }

    return [$json, $payload];
}


function writePrivateEvidenceFile(string $path, string $contents): void
{
    $path = trim($path);
    if ($path === '') {
        throw SifException::validation('Invalid historical preflight evidence path');
    }

    $directory = realpath(dirname($path));
    if ($directory === false || !is_dir($directory)) {
        throw SifException::validation(
            'Historical preflight evidence directory does not exist'
        );
    }

    $sifRoot = realpath(dirname(__DIR__));
    if ($sifRoot !== false
        && ($directory === $sifRoot
            || str_starts_with($directory, $sifRoot . DIRECTORY_SEPARATOR))
    ) {
        throw SifException::validation(
            'Historical preflight evidence must be stored outside the SIF release tree'
        );
    }

    $target = $directory . DIRECTORY_SEPARATOR . basename($path);
    if (is_link($target)) {
        throw SifException::validation(
            'Historical preflight evidence target must not be a symlink'
        );
    }
    if (file_exists($target)) {
        throw SifException::conflict(
            'Historical preflight evidence target already exists'
        );
    }

    $temporary = $target . '.tmp.' . bin2hex(random_bytes(6));
    try {
        if (file_put_contents($temporary, $contents, LOCK_EX) === false) {
            throw SifException::unavailable(
                'Could not write historical preflight evidence'
            );
        }
        @chmod($temporary, 0600);
        if (!rename($temporary, $target)) {
            throw SifException::unavailable(
                'Could not publish historical preflight evidence'
            );
        }
        @chmod($target, 0600);
    } finally {
        @unlink($temporary);
    }
}
