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
        HistoricalRectificationEvidence::assertPrepared(
            $link, (int) ($payload['legacy_id'] ?? 0)
        );
        $uuidRectification = (string) ($result['uuid_factura'] ?? '');
        $uuidOriginal = (string) $link['original_uuid_factura'];
        if ($uuidRectification === $uuidOriginal) {
            throw SifException::conflict('Historical R cannot rectify itself');
        }
        $parent = $db->prepare('SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_SERIE, EMISSOR_NIF, ESTAT_FACTURA, ESTAT_AEAT, SOURCE_CHANNEL
            FROM factura WHERE UUID_FACTURA = ? FOR UPDATE');
        if (!$parent instanceof \PDOStatement || $parent->execute([$uuidOriginal]) !== true) {
            throw SifException::unavailable('Historical R original lookup failed');
        }
        $original = $parent->fetch(\PDO::FETCH_ASSOC);
        $issuer = strtoupper(trim((string) ($payload['issuer']['nif'] ?? '')));
        if (!is_array($original)
            || $original['NUM_VISIBLE'] !== $link['original_num_visible']
            || !in_array($original['TIPUS_SERIE'], ['A', 'D'], true)
            || $original['ESTAT_FACTURA'] !== 'HISTORICAL'
            || ($original['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
            || $original['SOURCE_CHANNEL'] !== 'MIGRACIO'
            || $issuer === '' || $issuer !== strtoupper(trim((string) $original['EMISSOR_NIF']))
        ) {
            throw SifException::conflict('Historical R original invoice is absent or different from reviewed evidence');
        }
        if ($original['TIPUS_SERIE'] === 'D') {
            // Approved archive renumbering must be independently evidenced
            // by the immutable SIF audit action, not merely an operator flag.
            $decision = 'DEC-DATA-HISTORICAL-D-ARCHIVE-2026-10-14-01';
            if (($link['original_archive_decision'] ?? null) !== $decision) {
                throw SifException::conflict('Historical D parent has no approved archival decision');
            }
            $audit = $db->prepare("SELECT COUNT(*) FROM sif_audit_event
                WHERE RESOURCE_TYPE = 'FACTURA' AND RESOURCE_ID = ?
                  AND ACTION = 'IMPORT_HISTORICAL_ALIAS' AND RESULT = 'SUCCEEDED'
                  AND REASON_CODE = 'APPROVED_LEGACY_ALIAS'
                  AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.decision')) = ?
                  AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.uuid_factura')) = ?
                  AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON, '$.num_visible')) = ?");
            if (!$audit instanceof \PDOStatement
                || $audit->execute([$uuidOriginal, $decision, $uuidOriginal, $link['original_num_visible']]) !== true) {
                throw SifException::unavailable('Historical D archive audit lookup failed');
            }
            if ((int) $audit->fetchColumn() !== 1) {
                throw SifException::conflict('Historical D parent has no unique immutable approval event');
            }
        }
        $source = $db->prepare("SELECT SOURCE_ID FROM fact_rels
            WHERE UUID_FACTURA = ? AND SOURCE_TYPE = 'HISTORIC_WEB_FACTURES'
              AND RELATION_TYPE = 'HISTORIC_LINK' FOR UPDATE");
        if (!$source instanceof \PDOStatement || $source->execute([$uuidOriginal]) !== true) {
            throw SifException::unavailable('Historical R origin lookup failed');
        }
        $origins = $source->fetchAll(\PDO::FETCH_COLUMN);
        if (count($origins) !== 1 || (string) $origins[0] !== (string) $link['original_legacy_id']) {
            throw SifException::conflict('Historical R original SOURCE_ID/UUID provenance is inconsistent');
        }
        $existing = $db->prepare('SELECT UUID_FACTURA_RECTIFICADA, MODE_RECTIFICACIO, MOTIU, DETAILS
            FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA = ? FOR UPDATE');
        if (!$existing instanceof \PDOStatement || $existing->execute([$uuidRectification]) !== true) {
            throw SifException::unavailable('Historical R prior lineage lookup failed');
        }
        $rows = $existing->fetchAll(\PDO::FETCH_ASSOC);
        $details = json_encode([
            'historical_only' => true,
            'legacy_rectification_id' => $payload['legacy_id'],
            'legacy_original_id' => $link['original_legacy_id'],
            'review_reference_sha256' => $link['review_reference_sha256'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if ($rows !== []) {
            if (count($rows) !== 1
                || $rows[0]['UUID_FACTURA_RECTIFICADA'] !== $uuidOriginal
                || $rows[0]['MODE_RECTIFICACIO'] !== $link['mode']
                || $rows[0]['MOTIU'] !== $link['reason']
                || $rows[0]['DETAILS'] !== $details) {
                throw SifException::conflict('Historical R linkage exists with different evidence');
            }
            return;
        }
        if (($result['idempotency_reused'] ?? false) === true) {
            throw SifException::conflict('Historical R was reused without an existing rectification link');
        }
        try {
            $statement = $db->prepare('INSERT INTO factura_rectificacio
                (UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA, MOTIU, MODE_RECTIFICACIO, DETAILS)
                VALUES (?, ?, ?, ?, ?)');
            if (!$statement instanceof \PDOStatement
                || $statement->execute([$uuidRectification, $uuidOriginal, $link['reason'], $link['mode'], $details]) !== true) {
                throw SifException::unavailable('Historical R lineage insert failed');
            }
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                throw SifException::conflict('Historical R lineage collides with existing data');
            }
            throw $exception;
        }
    }
}
