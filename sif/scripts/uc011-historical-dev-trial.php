<?php

declare(strict_types=1);

/**
 * UC-011 controlled migration trial, not fiscal cutover.
 *
 * php sif/scripts/uc011-historical-dev-trial.php --manifest=/private/uc011.json
 * php sif/scripts/uc011-historical-dev-trial.php --manifest=/private/uc011.json \
 *     --execute-dev --confirm=IMPORT_HISTORICAL_ONLY_TO_SIF_DEV
 *
 * Manifest: {"items":[{"legacy_id":123, "evidence":{...reviewed fields...}}]}
 *
 * Source: legacy gestio DB, SELECT-only account.
 * Destination: sif_dev only. Max 10 invoices per invocation.
 * Never updates web.fact_rels or generates any AEAT fiscal records.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\HistoricalInvoiceMigrationRepository;
use Prisma\Sif\Service\HistoricalInvoiceLegacyPayloadAdapter;
use Prisma\Sif\Service\HistoricalInvoiceLegacyCoveragePreflight;
use Prisma\Sif\Service\HistoricalInvoiceMigrationService;
use Prisma\Sif\Service\HistoricalInvoicePayloadBuilder;
use Prisma\Sif\Service\HistoricalInvoiceStrictCount;
use Prisma\Sif\Service\HistoricalInvoicePrivateInputGuard;
use Prisma\Sif\Service\HistoricalInvoiceMigrationPreflight;
use Prisma\Sif\Service\HistoricalInvoiceCoexistencePermit;

const TRIAL_ACK = 'IMPORT_HISTORICAL_ONLY_TO_SIF_DEV';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

try {
    $arguments = array_slice($argv, 1);
    $manifestPath = null;
    $execute = false;
    $ack = null;
    $permitPath = $permitDigest = null;
    foreach ($arguments as $argument) {
        if (str_starts_with($argument, '--manifest=')) {
            if ($manifestPath !== null) {
                throw new RuntimeException('DUPLICATE_MANIFEST');
            }
            $manifestPath = substr($argument, 11);
        } elseif ($argument === '--execute-dev') {
            if ($execute) {
                throw new RuntimeException('DUPLICATE_EXECUTION_FLAG');
            }
            $execute = true;
        } elseif (str_starts_with($argument, '--confirm=')) {
            if ($ack !== null) {
                throw new RuntimeException('DUPLICATE_CONFIRMATION');
            }
            $ack = substr($argument, 10);
        } elseif (str_starts_with($argument, '--coexistence-permit-file=')) {
            if ($permitPath !== null) throw new RuntimeException('DUPLICATE_COEXISTENCE_PERMIT');
            $permitPath = substr($argument, strlen('--coexistence-permit-file='));
        } elseif (str_starts_with($argument, '--coexistence-permit-sha256=')) {
            if ($permitDigest !== null) throw new RuntimeException('DUPLICATE_COEXISTENCE_DIGEST');
            $permitDigest = substr($argument, strlen('--coexistence-permit-sha256='));
        } else {
            throw new RuntimeException('INVALID_ARGUMENTS');
        }
    }
    // One UC-011 private source guard for preview, DEV trial and direct import.
    // It rejects symlinked parents as well as the final file, outside any DB.
    try {
        $bytes = HistoricalInvoicePrivateInputGuard::readBytes(
            (string) $manifestPath, dirname(__DIR__, 2), dirname(__DIR__) . '/public'
        );
    } catch (\InvalidArgumentException) {
        throw new RuntimeException('INVALID_PRIVATE_MANIFEST');
    }
    if ($execute && $ack !== TRIAL_ACK) {
        throw new RuntimeException('EXPLICIT_DEV_CONFIRMATION_REQUIRED');
    }
    if (!$execute && $ack !== null) {
        throw new RuntimeException('CONFIRMATION_ONLY_FOR_EXECUTION');
    }
    $permit = null;
    if ($permitPath !== null || $permitDigest !== null) {
        if (!$execute || $permitPath === null || $permitDigest === null) {
            throw new RuntimeException('COEXISTENCE_REQUIRES_EXECUTION_AND_EXACT_PRIVATE_BINDING');
        }
        $permitBytes = HistoricalInvoicePrivateInputGuard::readBytes(
            $permitPath, dirname(__DIR__, 2), dirname(__DIR__) . '/public', 1024 * 1024
        );
        $permit = HistoricalInvoiceCoexistencePermit::fromJson($permitBytes, $permitDigest);
    }

    $config = require dirname(__DIR__) . '/config/sif.php';
    if (!in_array(strtolower((string) ($config['env'] ?? '')), ['dev', 'development'], true)) {
        throw new RuntimeException('SIF_ENV_MUST_BE_DEV');
    }

    // The selected DSN must explicitly point to sif_dev; do not rely on a
    // default database or only on an environment variable name.
    $targetDsn = (string) ($config['db']['dsn'] ?? '');
    $legacyDsn = (string) ($config['legacy_db']['dsn'] ?? '');
    if (preg_match('/(?:^|;)dbname=sif_dev(?:;|$)/i', $targetDsn) !== 1
        || $legacyDsn === '' || $legacyDsn === $targetDsn) {
        throw new RuntimeException('WRONG_OR_MISSING_DATABASE_DSN');
    }

    $manifest = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
    $items = $manifest['items'] ?? null;
    if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 10) {
        throw new RuntimeException('MANIFEST_REQUIRES_1_TO_10_ITEMS');
    }

    $seen = [];
    foreach ($items as $item) {
        if (!is_array($item)
            || !is_int($item['legacy_id'] ?? null)
            || $item['legacy_id'] <= 0
            || !is_array($item['evidence'] ?? null)) {
            throw new RuntimeException('INVALID_MANIFEST_ITEM');
        }
        if (isset($seen[$item['legacy_id']])) {
            throw new RuntimeException('DUPLICATE_LEGACY_ID');
        }
        $seen[$item['legacy_id']] = true;
    }

    $sif = ConnectionFactory::make($config);
    $legacy = ConnectionFactory::makeLegacy($config);

    if ((string) $sif->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') {
        throw new RuntimeException('DESTINATION_MUST_BE_SIF_DEV');
    }
    $legacySchema = strtolower((string) $legacy->query('SELECT DATABASE()')->fetchColumn());
    if ($legacySchema === '' || in_array($legacySchema, ['sif_dev', 'sif_test', 'sif_pre', 'factures'], true)) {
        throw new RuntimeException('LEGACY_SOURCE_MUST_BE_DIFFERENT_FROM_SIF');
    }

    // The standalone four-DB structure SQL may CREATE the claim table but
    // has no canonical UC011 backfill/ledger entry. A partial table can never
    // be treated as "ready" merely because information_schema sees it.
    $coverage = (new HistoricalInvoiceLegacyCoveragePreflight())->inspect($sif);
    $coverageReady = HistoricalInvoiceLegacyCoveragePreflight::readyForControlledImport($coverage);
    if ($execute && !$coverageReady) {
        throw new RuntimeException('UC011_LEGACY_COVERAGE_NOT_READY');
    }

    // The entire source phase is non-mutating. Grant the legacy DB account
    // only SELECT privilege to enforce this independently of the PHP code.
    $sourceInvoice = $legacy->prepare('SELECT * FROM `factures` WHERE `id` = ?');
    // After the WEB PROD -> GESTIO_DEV data snapshot, read the staging
    // relations table. Strict allow-list prevents configurable SQL injection.
    $relationsTable = (string) (getenv('SIF_UC011_LEGACY_RELATIONS_TABLE') ?: 'facts_rels');
    if (!in_array($relationsTable, ['facts_rels', 'legacy_facts_rels_snapshot'], true)) {
        throw new RuntimeException('UNSUPPORTED_HISTORICAL_RELATIONS_TABLE');
    }
    $sourceRelations = $legacy->prepare(
        'SELECT * FROM `' . $relationsTable
        . '` WHERE `TIPUS` = ? AND `ANY` = ? AND `ORDRE` = ? AND `ENTITAT` = ?'
    );
    $conflictingLegacy = $legacy->prepare(
        'SELECT COUNT(*) FROM `factures` WHERE `id` <> ? AND '
        . '(`num` = ? OR (`tipus` = ? AND `any` = ? AND `ordre` = ?))'
    );

    // Keep any write-capable service out of the preview branch.
    $adapter = new HistoricalInvoiceLegacyPayloadAdapter();
    $service = $execute
        ? new HistoricalInvoiceMigrationService(
            new TransactionRunner($sif),
            new HistoricalInvoicePayloadBuilder(),
            new HistoricalInvoiceMigrationRepository(new UuidGenerator()),
            new HistoricalInvoiceMigrationPreflight($permit)
        )
        : null;

    $summary = [];
    foreach ($items as $item) {
        $id = $item['legacy_id'];
        if (!$sourceInvoice instanceof \PDOStatement || $sourceInvoice->execute([$id]) !== true) {
            throw new RuntimeException('UC011_SOURCE_READ_UNAVAILABLE');
        }
        $invoice = $sourceInvoice->fetch(PDO::FETCH_ASSOC);
        if (!is_array($invoice)) {
            throw new RuntimeException('LEGACY_INVOICE_NOT_FOUND');
        }

        // An approved D-archive alias may have a different visible number.
        // SOURCE_ID + UUID is the identity: never pass a previously imported
        // document through the canonical issuer for a second time.
        $existingByOrigin = $sif->prepare(
            "SELECT f.UUID_FACTURA, f.ESTAT_FACTURA, f.ESTAT_AEAT, f.SOURCE_CHANNEL
             FROM fact_rels r INNER JOIN factura f ON f.UUID_FACTURA = r.UUID_FACTURA
             WHERE r.SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
               AND r.RELATION_TYPE = 'HISTORIC_LINK' AND r.SOURCE_ID = ?"
        );
        if (!$existingByOrigin instanceof \PDOStatement
            || $existingByOrigin->execute([$id]) !== true) {
            throw new RuntimeException('UC011_ORIGIN_READ_UNAVAILABLE');
        }
        $originMatches = $existingByOrigin->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($originMatches)) {
            throw new RuntimeException('UC011_ORIGIN_READ_UNAVAILABLE');
        }
        if (count($originMatches) > 1) {
            throw new RuntimeException('AMBIGUOUS_HISTORICAL_SOURCE_UUID');
        }
        if ($originMatches !== []) {
            $row = $originMatches[0];
            if (($row['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                || ($row['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                || ($row['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
                throw new RuntimeException('EXISTING_ORIGIN_HAS_UNEXPECTED_STATE');
            }
            $summary[] = [
                'legacy_invoice_id' => $id,
                'classification' => 'ALREADY_LINKED_BY_SOURCE_ID_UUID_REVIEW',
                'sif_existing_candidate' => true,
                'requires_review' => true,
                'import_executed' => false,
            ];
            continue;
        }

        if (!$sourceRelations instanceof \PDOStatement || $sourceRelations->execute([
            $invoice['tipus'], $invoice['any'],
            $invoice['ordre'], $invoice['entitat'],
        ]) !== true) {
            throw new RuntimeException('UC011_SOURCE_RELATIONS_UNAVAILABLE');
        }
        $links = $sourceRelations->fetchAll(PDO::FETCH_ASSOC);
        if (!is_array($links)) {
            throw new RuntimeException('UC011_SOURCE_RELATIONS_UNAVAILABLE');
        }

        // A copied invoice that shares a visible number or legacy series
        // with another source record is not safe to import without review.
        // A failed SELECT COUNT(*) is UNKNOWN, never a clean zero.
        if (HistoricalInvoiceStrictCount::query($conflictingLegacy, [
            $id, $invoice['num'], $invoice['tipus'], $invoice['any'], $invoice['ordre'],
        ]) !== 0) {
            throw new RuntimeException('AMBIGUOUS_LEGACY_NUMBER');
        }

        $prepared = $adapter->prepare($invoice, $links, $item['evidence']);
        $payload = $prepared['payload'];
        if (($payload['invoice_status'] ?? null) !== 'HISTORICAL'
            || ($payload['aeat_status'] ?? null) !== 'NO_VERIFACTU'
            || ($payload['source_channel'] ?? null) !== 'MIGRACIO') {
            throw new RuntimeException('UNSAFE_HISTORICAL_CLASSIFICATION');
        }

        // A non-destructive presence check. A match is not proof the same
        // origin is represented: a reused number with other payload must
        // still be caught by the existing UC-011 idempotency/preflight.
        $present = $sif->prepare(
            'SELECT COUNT(*) FROM factura WHERE IDEMPOTENCY_KEY = ? '
            . 'OR NUM_VISIBLE = ? OR (TIPUS_SERIE = ? AND ANY_FACT = ? AND NUM_SEQ = ?)'
        );
        $alreadyPresent = HistoricalInvoiceStrictCount::query($present, [
            $payload['idempotency_key'], $payload['num_visible'],
            $payload['series'], $payload['year'], $payload['num_seq'],
        ]) > 0;

        $status = [
            'legacy_invoice_id' => $id,
            'legacy_relation_count' => count($links),
            'explicit_inscription_count' => $prepared['source']['explicit_inscription_count'],
            'classification' => 'HISTORICAL_NO_VERIFACTU',
            'document_number' => $payload['num_visible'],
            'requires_review' => !$execute,
            'sif_existing_candidate' => $alreadyPresent,
        ];

        if ($execute) {
            $result = $service->importHistoricalInvoice($payload);
            $uuid = (string) ($result['uuid_factura'] ?? '');
            $check = $sif->prepare(
                'SELECT ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL '
                . 'FROM factura WHERE UUID_FACTURA = ?'
            );
            if (!$check instanceof \PDOStatement || $check->execute([$uuid]) !== true) {
                throw new RuntimeException('UC011_POSTFLIGHT_STATUS_UNAVAILABLE');
            }
            $stored = $check->fetch(PDO::FETCH_ASSOC);
            if (!is_array($stored) || ($stored['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
                || ($stored['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                || ($stored['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO') {
                throw new RuntimeException('POSTFLIGHT_BAD_HISTORICAL_STATUS');
            }

            foreach (['factura_registres', 'fiscal_queue'] as $table) {
                $q = $sif->prepare("SELECT COUNT(*) FROM {$table} WHERE UUID_FACTURA = ?");
                if (HistoricalInvoiceStrictCount::query($q, [$uuid]) !== 0) {
                    throw new RuntimeException('POSTFLIGHT_UNEXPECTED_FISCAL_ACTIVITY');
                }
            }
            $status['sif_uuid_factura'] = $uuid;
            $status['idempotency_reused'] = (bool) ($result['idempotency_reused'] ?? false);
            $status['requires_review'] = false;
            $status['postflight'] = 'PASS_NO_AEAT_RECORDS';
        }
        $summary[] = $status;
    }

    echo json_encode([
        'ok' => true,
        'environment' => 'sif_dev',
        'mode' => $execute ? 'EXECUTED_CONTROLLED_DEV_TRIAL' : 'DRY_RUN',
        'source_reads_only' => true,
        'claim_schema_state' => $coverage['schema_state'] ?? 'UNKNOWN',
        'claim_blocking_count' => (int) ($coverage['blocking_count'] ?? -1),
        'claim_import_prerequisites_met' => $coverageReady,
        'production_cutover' => false,
        'web_fact_rels_updated' => false,
        'invoices' => $summary,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
    exit(0);
} catch (Throwable $error) {
    // Never echo original invoice/billing data, file content, SQL or secrets.
    $safe = $error instanceof RuntimeException ? $error->getMessage() : 'VALIDATION_OR_DATABASE_FAILURE';
    // Preserve privacy: only explicitly enumerated UC-011 technical codes may
    // include digits. Unknown exception text never leaves the server.
    $uc011Safe = [
        'UC011_SQL_COUNT_UNAVAILABLE',
        'UC011_SOURCE_READ_UNAVAILABLE',
        'UC011_ORIGIN_READ_UNAVAILABLE',
        'UC011_SOURCE_RELATIONS_UNAVAILABLE',
        'UC011_POSTFLIGHT_STATUS_UNAVAILABLE',
    ];
    if (preg_match('/^[A-Z_]+$/D', $safe) !== 1 && !in_array($safe, $uc011Safe, true)) {
        $safe = 'VALIDATION_OR_DATABASE_FAILURE';
    }
    echo json_encode([
        'ok' => false,
        'mode' => 'STOPPED',
        'error_code' => $safe,
        'note' => 'Review protected server logs; no automatic retries',
    ], JSON_PRETTY_PRINT), PHP_EOL;
    exit(1);
}
