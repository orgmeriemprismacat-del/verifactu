<?php

declare(strict_types=1);

namespace Prisma\Sif\Repository;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalRectificationEvidence;

/** UC-011 historical linkage only. Never creates AEAT records or modifies original invoices. */
final class HistoricalInvoiceRectificationLinkRepository
{
    public function reconcile(\PDO $db, array $payload, array $result): void
    {
        $isRectification = ($payload['series'] ?? null) === 'R';
        $link = $payload['rectification'] ?? null;
        if (!$isRectification) {
            if ($link !== null) {
                throw SifException::validation('Ordinary historical invoice cannot include rectification metadata');
            }
            return;
        }
        if (!is_array($link) || !in_array($payload['type'] ?? null, ['R1','R2','R3','R4','R5'], true)) {
            throw SifException::validation('Historical R requires a verified original and subtype');
        }
        HistoricalRectificationEvidence::assertPrepared($link, (int) ($payload['legacy_id'] ?? 0));

        $uuidRectification = (string) ($result['uuid_factura'] ?? '');
        $issuer = strtoupper(trim((string) ($payload['issuer']['nif'] ?? '')));
        if ($uuidRectification === '' || $issuer === '') {
            throw SifException::validation('Historical R lacks the new invoice UUID or issuer');
        }
        $parents = isset($link['originals']) ? $link['originals'] : [$link];
        $expected = [];
        foreach ($parents as $originalLink) {
            $uuidOriginal = $originalLink['original_uuid_factura'];
            if ($uuidRectification === $uuidOriginal) {
                throw SifException::conflict('Historical R cannot rectify itself');
            }
            $stmt = $db->prepare(
                'SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_SERIE, EMISSOR_NIF, ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
                 FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
            );
            if (!$stmt instanceof \PDOStatement || $stmt->execute([$uuidOriginal]) !== true) {
                throw SifException::unavailable('Historical R original lookup failed');
            }
            $original = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!is_array($original)
                || $original['NUM_VISIBLE'] !== $originalLink['original_num_visible']
                || !in_array($original['TIPUS_SERIE'], ['A', 'D'], true)
                || $original['ESTAT_FACTURA'] !== 'HISTORICAL'
                || ($original['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
                || $original['SOURCE_CHANNEL'] !== 'MIGRACIO'
                || $issuer !== strtoupper(trim((string) $original['EMISSOR_NIF']))) {
                throw SifException::conflict('Historical R original invoice is absent or different from reviewed evidence');
            }
            if ($original['TIPUS_SERIE'] === 'D') {
                $decision = 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';
                if (($originalLink['original_archive_decision'] ?? null) !== $decision) {
                    throw SifException::conflict('Historical D parent has no approved archival decision');
                }
                $audit = $db->prepare(
                    "SELECT COUNT(*) FROM sif_audit_event
                     WHERE RESOURCE_TYPE = 'FACTURA' AND RESOURCE_ID = ?
                       AND ACTION = 'IMPORT_HISTORICAL_ALIAS' AND RESULT = 'SUCCEEDED'
                       AND REASON_CODE = 'APPROVED_LEGACY_ALIAS'
                       AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.decision')) = ?
                       AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.uuid_factura')) = ?
                       AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.num_visible')) = ?"
                );
                if (!$audit instanceof \PDOStatement
                    || $audit->execute([$uuidOriginal, $decision, $uuidOriginal, $originalLink['original_num_visible']]) !== true) {
                    throw SifException::unavailable('Historical D archive audit lookup failed');
                }
                if ((int) $audit->fetchColumn() !== 1) {
                    throw SifException::conflict('Historical D parent has no unique immutable approval event');
                }
            }
            $source = $db->prepare(
                "SELECT SOURCE_ID FROM fact_rels
                 WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
                   AND RELATION_TYPE = 'HISTORIC_LINK' FOR UPDATE"
            );
            if (!$source instanceof \PDOStatement || $source->execute([$uuidOriginal]) !== true) {
                throw SifException::unavailable('Historical R origin lookup failed');
            }
            $origins = $source->fetchAll(\PDO::FETCH_COLUMN);
            if (!is_array($origins) || count($origins) !== 1
                || (string) $origins[0] !== (string) $originalLink['original_legacy_id']) {
                throw SifException::conflict('Historical R original SOURCE_ID/UUID provenance is inconsistent');
            }
            $expected[$uuidOriginal] = [
                'UUID_FACTURA_RECTIFICADA' => $uuidOriginal,
                'MODE_RECTIFICACIO' => $originalLink['mode'],
                'MOTIU' => $originalLink['reason'],
                'DETAILS' => json_encode([
                    'historical_only' => true,
                    'legacy_rectification_id' => $payload['legacy_id'],
                    'legacy_original_id' => $originalLink['original_legacy_id'],
                    'review_reference_sha256' => $originalLink['review_reference_sha256'],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ];
        }
        $existing = $db->prepare(
            'SELECT UUID_FACTURA_RECTIFICADA, MODE_RECTIFICACIO, MOTIU, DETAILS
             FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA = ? FOR UPDATE'
        );
        if (!$existing instanceof \PDOStatement || $existing->execute([$uuidRectification]) !== true) {
            throw SifException::unavailable('Historical R prior lineage lookup failed');
        }
        $rows = $existing->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows)) {
            throw SifException::unavailable('Historical R prior lineage result is invalid');
        }
        if ($rows !== []) {
            if (count($rows) !== count($expected)) {
                throw SifException::conflict('Historical R linkage cardinality differs from reviewed parents');
            }
            foreach ($rows as $row) {
                $uuidOriginal = (string) ($row['UUID_FACTURA_RECTIFICADA'] ?? '');
                $want = $expected[$uuidOriginal] ?? null;
                if (!is_array($want)
                    || $row['MODE_RECTIFICACIO'] !== $want['MODE_RECTIFICACIO']
                    || $row['MOTIU'] !== $want['MOTIU']
                    || !$this->sameDetails($row['DETAILS'], $want['DETAILS'])) {
                    throw SifException::conflict('Historical R linkage exists with different evidence');
                }
                unset($expected[$uuidOriginal]);
            }
            if ($expected !== []) {
                throw SifException::conflict('Historical R linkage has an incomplete parent set');
            }
            return;
        }
        if (($result['idempotency_reused'] ?? false) === true) {
            throw SifException::conflict('Historical R was reused without an existing rectification link');
        }
        try {
            $insert = $db->prepare(
                'INSERT INTO factura_rectificacio
                 (UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA, MOTIU, MODE_RECTIFICACIO, DETAILS)
                 VALUES (?, ?, ?, ?, ?)'
            );
            if (!$insert instanceof \PDOStatement) {
                throw SifException::unavailable('Historical R lineage INSERT preparation failed');
            }
            // In HistoricalInvoiceMigrationService the surrounding DB
            // transaction atomically protects ALL parent links and invoice.
            foreach ($expected as $row) {
                if ($insert->execute([
                    $uuidRectification, $row['UUID_FACTURA_RECTIFICADA'],
                    $row['MOTIU'], $row['MODE_RECTIFICACIO'], $row['DETAILS'],
                ]) !== true) {
                    throw SifException::unavailable('Historical R lineage insert failed');
                }
            }
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw SifException::conflict('Historical R lineage collides with existing data');
            }
            throw $exception;
        }
    }

    /** MySQL JSON reserializes object keys and whitespace on storage. */
    private function sameDetails(mixed $stored, string $expected): bool
    {
        if (!is_string($stored)) {
            return false;
        }
        try {
            $actual = json_decode($stored, true, 32, JSON_THROW_ON_ERROR);
            $wanted = json_decode($expected, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }
        if (!is_array($actual) || array_is_list($actual)
            || !is_array($wanted) || array_is_list($wanted)) {
            return false;
        }
        // DETAILS has a closed, flat evidence shape. Preserve exact key sets
        // and scalar types; only serialization order/spacing may differ.
        ksort($actual, SORT_STRING);
        ksort($wanted, SORT_STRING);
        return $actual === $wanted;
    }
}
